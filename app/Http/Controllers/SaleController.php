<?php

namespace App\Http\Controllers;

use App\Actions\Sales\CreatePosSale;
use App\Branding\Branding;
use App\Catalog\ProductCodeResolver;
use App\Concerns\HasBranchScope;
use App\Http\Requests\Sales\StorePosSaleRequest;
use App\Mail\SaleReceipt;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Products;
use App\Models\Sale;
use App\Models\User;
use App\Reports\ReportPeriod;
use App\Tenancy\TenantContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SaleController extends Controller
{
    use HasBranchScope;

    /** Ventas por página del historial. */
    public const HISTORY_PER_PAGE = 25;

    /** Productos que la caja muestra a la vez: el resto se alcanza buscando o escaneando. */
    public const POS_RESULTS = 48;

    /**
     * Caja (POS). La búsqueda, la sucursal y la categoría se filtran en el servidor y la grilla trae a
     * lo sumo POS_RESULTS productos: antes se enviaba el catálogo completo (con 5 000 productos, varios
     * MB por carga) y se filtraba en el navegador.
     */
    public function index(Request $request)
    {
        $search = $request->string('search')->trim()->limit(100, '')->toString();
        $categoryId = $request->integer('category_id') ?: null;
        $branches = $this->isGlobalUser() ? $this->availableBranches() : Branch::query()->whereKey($this->currentBranchId())->get(['id', 'name']);

        // El personal de una sucursal vende solo en la suya; un usuario global elige entre las disponibles.
        $branchId = $this->isGlobalUser()
            ? ($branches->firstWhere('id', $request->integer('branch_id'))?->id ?? $branches->first()?->id)
            : $this->currentBranchId();

        $catalog = fn () => Products::query()
            ->select(['id', 'id_categories', 'code', 'name', 'description', 'unit_price', 'promotion_discount', 'image', 'state', 'low_stock_at'])
            ->with(['category:id,name', 'presentations:id,product_id,label,units_per_pack,price'])
            // Catálogo compartido, stock de la sucursal (ADR-010).
            ->inBranch((int) $branchId)
            ->when($categoryId, fn ($q) => $q->where('id_categories', $categoryId));

        // Un escaneo trae el código exacto: se resuelve por el índice único (tenant_id, code), sin
        // recorrer el catálogo. Si no es un código, se busca por nombre y código (ADR-009).
        $products = $search !== '' ? $catalog()->where('code', $search)->get() : collect();
        if ($products->isEmpty()) {
            $products = $catalog()
                ->when($search !== '', fn ($q) => $q->search($search, includeDescription: false))
                ->orderBy('name')
                ->limit(self::POS_RESULTS + 1)
                ->get();
        }

        $hasMore = $products->count() > self::POS_RESULTS;

        return Inertia::render('sales/index', [
            // Precio final (IGV incluido, con promoción): el mismo que cobra el servidor.
            // Con sus paquetes (six pack, caja) y el precio de cada uno (docs/04 §11).
            'products' => $products->take(self::POS_RESULTS)->each(fn (Products $product) => $product->append(['final_price', 'sale_presentations'])->makeHidden('presentations'))->values(),
            'products_has_more' => $hasMore,
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            // Solo el cliente genérico: los demás se buscan por DNI/RUC (CustomerController@lookup).
            'customers' => Customer::query()->where('email', Customer::GUEST_EMAIL)->get(['id', 'name', 'last_name', 'dni']),
            'branches' => $branches->values(),
            'current_branch_id' => $branchId,
            'filters' => ['search' => $search, 'category_id' => $categoryId],
            'show_igv' => (bool) config('tickets.show_igv'),
        ]);
    }

    /**
     * Escaneo en caja (docs/04): resuelve el código (EAN de unidad o pack, o código del producto) a un
     * producto que maneja la sucursal, con su precio final y su stock ahí. Respuesta liviana y por índice:
     * la caja no recarga la página por cada lectura del lector.
     */
    public function scan(Request $request, ProductCodeResolver $resolver): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64'],
            'branch_id' => ['nullable', 'integer'],
        ]);
        $branchId = $this->operatingBranchId($data['branch_id'] ?? null);

        $match = $resolver->resolve($data['code']);
        $product = $match === null ? null : Products::query()
            ->select(['id', 'id_categories', 'code', 'name', 'description', 'unit_price', 'promotion_discount', 'image', 'state', 'low_stock_at'])
            ->with(['category:id,name', 'presentations:id,product_id,label,units_per_pack,price'])
            ->inBranch($branchId)
            ->whereKey($match['product_id'])
            ->first();

        if ($product === null) {
            return response()->json(['message' => "No hay un producto con el código «{$data['code']}» en esta sucursal."], 404);
        }

        return response()->json([
            'product' => $product->append(['final_price', 'sale_presentations'])->makeHidden('presentations'),
            'units_per_pack' => $match['units_per_pack'],
            // Código de un paquete (six pack): la caja lo agrega como paquete, a su precio.
            'presentation_id' => $match['presentation_id'] ?? null,
        ]);
    }

    /**
     * Venta en caja (POS): la lógica (precios, stock, sucursal) vive en CreatePosSale.
     */
    public function store(StorePosSaleRequest $request, CreatePosSale $createPosSale)
    {
        $sale = $createPosSale->handle($request->user(), $request->validated());

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'sale_id' => $sale->id, 'total' => (float) $sale->total]);
        }

        return to_route('sales.index');
    }

    /**
     * Captura de pago (Yape/Plin) de un pedido online: solo personal de la sucursal (S-L1).
     * Antes estaba en el disco público y cualquiera con la URL veía datos bancarios del cliente.
     */
    public function paymentCapture(Sale $sale): StreamedResponse
    {
        $this->authorize('view', $sale);
        abort_if($sale->payment_capture === null, 404);

        // Capturas antiguas quedaron en el disco público; las nuevas van al privado.
        $disk = collect([config('storefront.payment_capture_disk'), 'public'])
            ->first(fn (string $name) => Storage::disk($name)->exists($sale->payment_capture));
        abort_if($disk === null, 404);

        return Storage::disk($disk)->response($sale->payment_capture, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function print(Sale $sale, TenantContext $context)
    {
        $this->authorize('manage', $sale);

        $sale->load(['customer', 'user:id,name,lastname', 'saleDetails.product', 'branch']);
        $storeName = $context->getOrFail()->name;

        $pdf = Pdf::loadView('pdf.sale_ticket', compact('sale', 'storeName'));

        return $pdf->stream('ticket_venta_'.$sale->voucher_number.'.pdf');
    }

    /**
     * Ticket para la ticketera térmica (80 o 58 mm), en HTML: el navegador lo imprime en la impresora
     * predeterminada (?print=1 imprime al abrir; con Chrome --kiosk-printing, sin preguntar).
     */
    public function ticket(Request $request, Sale $sale, TenantContext $context)
    {
        $this->authorize('view', $sale);
        $sale->load(['saleDetails.product', 'customer', 'user:id,name,lastname', 'branch']);
        $tenant = $context->getOrFail();

        return response()->view('tickets.sale', [
            'sale' => $sale,
            'storeName' => $tenant->name,
            'logoUrl' => Branding::of($tenant)->toArray()['logo_url'],
            'autoPrint' => $request->boolean('print'),
            'paper' => $request->query('paper') === '58' ? '58' : '80',
        ])->header('Cache-Control', 'private, no-store');
    }

    /** Envía el ticket por correo al cliente (opcional, a pedido en la caja). */
    public function emailTicket(Request $request, Sale $sale, TenantContext $context): JsonResponse
    {
        $this->authorize('view', $sale);
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:120']], [
            'email.email' => 'Revisa el correo: parece incompleto.',
        ]);

        Mail::to($data['email'])->queue(new SaleReceipt($sale, $context->getOrFail()));

        return response()->json(['message' => "Ticket enviado a {$data['email']}."]);
    }

    /** Historial de ventas (antes en /sales/{id}, con un id que se ignoraba). */
    public function history(Request $request)
    {
        /** @var User $user */
        $user = auth()->user();
        $isGlobal = $this->isGlobalUser();
        $branchId = $this->currentBranchId();

        // Rango obligatorio (30 días por defecto, un año como máximo) con >= y < sobre created_at, y
        // paginación sin count(*): con millones de ventas, ordenar y contar toda la historia tardaba
        // segundos (Fase 2.4). Antes whereDate() impedía usar el índice por fecha.
        $period = ReportPeriod::fromRequest($request->merge([
            'from' => $request->query('date_from'),
            'to' => $request->query('date_to'),
        ]));
        $search = $request->string('search')->trim()->limit(100, '')->toString();
        $status = $request->query('status');

        $salesQuery = Sale::query()
            ->with([
                'customer:id,name,last_name,dni',
                'user:id,name,lastname',
                'saleDetails:id,id_sales,id_products,quantity,sub_total,discount',
                'saleDetails.product' => fn ($q) => $q->withTrashed()->select('id', 'id_categories', 'code', 'name'),
                'saleDetails.product.category:id,name',
            ])
            // Personal no global: solo ventas de su sucursal. (Los clientes usan /my-orders.)
            ->when(! $isGlobal, fn ($q) => $q->where('branch_id', $branchId))
            ->when($search !== '', fn ($q) => $this->applyHistorySearch($q, $search))
            ->when(is_string($status) && $status !== '', fn ($q) => $q->where('status', $status));
        $period->apply($salesQuery);

        $sales = $salesQuery->orderByDesc('created_at')->orderByDesc('id')
            ->simplePaginate(self::HISTORY_PER_PAGE)
            ->withQueryString();

        return Inertia::render('sales/show', [
            'sales' => $sales,
            'filters' => [
                'search' => $search,
                'date_from' => $period->from->toDateString(),
                'date_to' => $period->to->toDateString(),
                'status' => $status,
            ],
            'isClient' => $user->role === 'cliente',
            'userRole' => $user->role,
            'show_igv' => (bool) config('tickets.show_igv'),
        ]);
    }

    /**
     * Búsqueda del historial en dos pasos, cada uno por índice: un número de comprobante exacto, un
     * DNI/RUC exacto o, si es texto, los clientes cuyo nombre coincide (hasta 50) y sus ventas. Antes
     * era like '%x%' con orWhereHas, que recorría todas las ventas con una subconsulta por fila.
     *
     * @param  Builder<Sale>  $query
     */
    private function applyHistorySearch(Builder $query, string $search): void
    {
        $customerIds = Customer::query()->search($search)->limit(50)->pluck('id');

        $query->where(fn ($q) => $q->where('voucher_number', $search)->orWhereIn('id_customers', $customerIds));
    }

    /**
     * Corrige datos administrativos de una venta. El total, el IGV y la fecha no se editan: una venta
     * registrada es un hecho contable (y con facturación electrónica, un comprobante). Antes cualquier
     * admin podía reescribir el total de cualquier venta.
     */
    public function update(Request $request, string $saleid)
    {
        $sales = Sale::query()->findOrFail($saleid);
        $this->authorize('update', $sales);

        $validateData = $request->validate([
            'id_customers' => 'required|exists:customers,id',
            'payment_method' => 'required|in:cash,card,yape,plin',
            'voucher' => 'required|in:ticket,invoice',
            'document' => 'nullable|string|max:20',
        ]);

        // Si se corrige el medio de pago, la división anterior ya no vale.
        if ($validateData['payment_method'] !== $sales->payment_method) {
            $validateData['payments'] = null;
        }

        $sales->update($validateData);

        return to_route('sales.index');
    }

    public function destroy(string $saleid)
    {
        $sale = Sale::query()->findOrFail($saleid);
        $this->authorize('delete', $sale);

        DB::transaction(function () use ($sale): void {
            $locked = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();

            // Una venta rechazada o expirada ya devolvió su stock: no se devuelve otra vez (S-M5).
            if (! in_array($locked->status, Sale::STOCK_RELEASED_STATUSES, true)) {
                $locked->releaseStock('Venta eliminada');
            }

            $locked->saleDetails()->delete();
            $locked->delete();
        });

        return to_route('sales.index');
    }

    public function confirm(Request $request, Sale $sale)
    {
        $this->authorize('manage', $sale);

        if (! $sale->transitionTo('completed', ['pending_activation'])) {
            return back()->with('error', 'La venta no se encuentra en estado pendiente de activación.');
        }

        return back()->with('success', 'Pago validado y venta confirmada exitosamente.');
    }

    /** Aprobar una venta online (pasa a "procesando"). */
    public function approve(Request $request, Sale $sale)
    {
        $this->authorize('manage', $sale);

        if (! $sale->transitionTo('processing', ['pending_activation'], ['approved_at' => now()])) {
            return back()->with('error', 'La venta no se encuentra en estado pendiente.');
        }

        return back()->with('success', 'Venta aprobada exitosamente. Se está preparando el pedido.');
    }

    /** Marcar una venta como enviada. */
    public function ship(Request $request, Sale $sale)
    {
        $this->authorize('manage', $sale);

        if ($sale->delivery_type !== 'delivery') {
            return back()->with('error', 'Solo las ventas con delivery pueden ser marcadas como enviadas.');
        }

        if (! $sale->transitionTo('shipped', ['processing'], ['shipped_at' => now()])) {
            return back()->with('error', 'La venta debe estar en estado "Procesando" para ser enviada.');
        }

        return back()->with('success', 'Pedido enviado. El cliente puede seguir el envío en su dashboard.');
    }

    /** Marcar una venta como en tránsito. */
    public function inTransit(Request $request, Sale $sale)
    {
        $this->authorize('manage', $sale);

        if (! $sale->transitionTo('in_transit', ['shipped'])) {
            return back()->with('error', 'La venta debe estar en estado "Enviado".');
        }

        return back()->with('success', 'Estado actualizado: En tránsito.');
    }

    /** Marcar una venta como entregada. */
    public function deliver(Request $request, Sale $sale)
    {
        $this->authorize('manage', $sale);

        if (! $sale->transitionTo('delivered', ['shipped', 'in_transit', 'out_for_delivery'], ['delivered_at' => now()])) {
            return back()->with('error', 'La venta debe estar en proceso de entrega.');
        }

        return back()->with('success', 'Pedido entregado exitosamente.');
    }

    /** Rechazar una venta online: devuelve su stock una sola vez (S-M5). */
    public function reject(Request $request, Sale $sale)
    {
        $this->authorize('manage', $sale);

        if (! $sale->transitionTo('rejected', ['pending_activation', 'processing'], [], releaseStock: true)) {
            return back()->with('error', 'No se puede rechazar una venta en este estado.');
        }

        return back()->with('success', 'Venta rechazada. El stock ha sido restaurado.');
    }

    /**
     * Ver envíos del cliente actual.
     */
    public function myDeliveries(Request $request)
    {
        /** @var User $user */
        $user = auth()->user();

        // Obtener el customer asociado al usuario
        $customer = $user->customer;

        if (! $customer) {
            return Inertia::render('MyDeliveries', [
                'deliveries' => [],
            ]);
        }

        $deliveries = Sale::where('id_customers', $customer->id)
            ->where('delivery_type', 'delivery')
            ->with(['saleDetails:id,id_sales,id_products,quantity,sub_total', 'saleDetails.product' => fn ($q) => $q->withTrashed()->select('id', 'name', 'code', 'image'), 'user:id,name'])
            ->orderByRaw("
                CASE 
                    WHEN status = 'shipped' THEN 1
                    WHEN status = 'in_transit' THEN 2
                    WHEN status = 'out_for_delivery' THEN 3
                    WHEN status = 'processing' THEN 4
                    ELSE 5
                END
            ")
            ->latest()
            // Los envíos más recientes: un cliente frecuente acumula cientos de pedidos.
            ->limit(50)
            ->get();

        return Inertia::render('MyDeliveries', [
            'deliveries' => $deliveries,
        ]);
    }

    /**
     * Ver todas las órdenes del cliente actual.
     */
    public function myOrders(Request $request)
    {
        /** @var User $user */
        $user = auth()->user();

        // Obtener el customer asociado al usuario
        $customer = $user->customer;

        if (! $customer) {
            return Inertia::render('MyOrders', [
                'orders' => [
                    'data' => [],
                    'links' => [],
                    'meta' => ['last_page' => 1],
                ],
            ]);
        }

        $orders = Sale::where('id_customers', $customer->id)
            ->with(['saleDetails.product', 'user:id,name'])
            ->latest()
            ->paginate(10)
            ->through(fn (Sale $sale) => $sale->makeVisible('tracking_token'));

        return Inertia::render('MyOrders', [
            'orders' => $orders,
        ]);
    }

    /**
     * Ver facturas/comprobantes del cliente actual.
     */
    public function myInvoices(Request $request)
    {
        /** @var User $user */
        $user = auth()->user();

        // Obtener el customer asociado al usuario
        $customer = $user->customer;

        if (! $customer) {
            return Inertia::render('MyInvoices', [
                'invoices' => [
                    'data' => [],
                    'links' => [],
                    'meta' => ['last_page' => 1],
                ],
            ]);
        }

        $invoices = Sale::where('id_customers', $customer->id)
            ->whereNotNull('voucher_number')
            ->with(['saleDetails.product'])
            ->latest()
            ->paginate(10);

        return Inertia::render('MyInvoices', [
            'invoices' => $invoices,
        ]);
    }
}
