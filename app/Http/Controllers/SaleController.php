<?php

namespace App\Http\Controllers;

use App\Concerns\HasBranchScope;
use App\Inventory\StockLedger;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Products;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Pricing;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class SaleController extends Controller
{
    use HasBranchScope;

    public function index(Request $request)
    {
        $search = $request->string('search')->trim();
        $branchId = $request->integer('branch_id') ?: ($this->isGlobalUser() ? null : $this->currentBranchId());
        $categoryId = $request->integer('category_id') ?: null;
        $state = $request->query('state');

        // Only allow selecting all branches if global user. Non global users are forced into their branch.
        $actualBranchId = $this->isGlobalUser() ? $branchId : $this->currentBranchId();

        $products = Products::with('category.branch')
            ->when(! $this->isGlobalUser(), fn ($q) => $this->scopeByBranchOnProducts($q))
            ->when($search, fn ($q) => $q->where(
                fn ($s) => $s->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
            ))
            ->when($actualBranchId, fn ($q) => $q->whereHas('category', fn ($c) => $c->where('id_branches', $actualBranchId)))
            ->when($categoryId, fn ($q) => $q->where('id_categories', $categoryId))
            ->when($state, fn ($q) => $q->where('state', $state))
            ->orderBy('name')
            ->get()
            // Precio final (IGV incluido, con promoción): el mismo que cobra el servidor.
            ->each->append('final_price');

        $categoriesQuery = Category::query();
        if ($actualBranchId) {
            $categoriesQuery->where('id_branches', $actualBranchId);
        }
        $categories = $categoriesQuery->get(['id', 'name', 'id_branches']);

        $customers = Customer::all(['id', 'name', 'last_name', 'dni']);
        $users = $this->isGlobalUser()
            ? User::all(['id', 'name', 'lastname'])
            : User::where('branch_id', $this->currentBranchId())->orWhereNull('branch_id')->get(['id', 'name', 'lastname']);

        return Inertia::render('sales/index', [
            'products' => $products,
            'categories' => $categories,
            'customers' => $customers,
            'users' => $users,
            'branches' => $this->isGlobalUser() ? $this->availableBranches() : collect([Branch::find($this->currentBranchId())])->filter(),
            'current_branch_id' => $actualBranchId,
        ]);
    }

    /**
     * Venta en caja (POS). La tienda física y la online venden del MISMO inventario: ambas bloquean
     * las filas de producto en el mismo orden y validan el stock dentro de la transacción.
     *
     * Precios, totales y tarifa de delivery se calculan aquí; lo que envía el navegador (price_unit,
     * total, delivery_fee) se ignora (S-H1). Precio = App\Support\Pricing: IGV incluido y la misma
     * promoción que la tienda online.
     */
    public function store(Request $request)
    {
        $validateData = $request->validate([
            'id_customers' => 'required|exists:customers,id',
            'igv' => 'nullable', // obsoleto: el IGV está incluido en el precio (se ignora)
            'payment_method' => 'required|in:cash,card,yape,plin',
            'voucher' => 'required|in:ticket,invoice',
            'document' => 'nullable|string|max:20',
            'items' => 'required|array|min:1|max:200',
            'items.*.id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1|max:10000',
            'customer_lat' => 'nullable|numeric|between:-90,90',
            'customer_lng' => 'nullable|numeric|between:-180,180',
            'customer_address' => 'nullable|string|max:255',
            'delivery_type' => 'nullable|in:store,delivery',
            'delivery_distance' => 'nullable|required_if:delivery_type,delivery|numeric|min:0|max:'.config('storefront.delivery.max_km'),
        ]);

        // Mismo producto escaneado en varias líneas: se suma antes de validar el stock.
        $quantities = collect($validateData['items'])
            ->groupBy('id')
            ->map(fn ($lines) => (int) $lines->sum('quantity'));

        $sale = DB::transaction(function () use ($validateData, $quantities, $request): Sale {
            $products = Products::query()
                ->with('category')
                ->whereIn('id', $quantities->keys())
                ->orderBy('id') // mismo orden de bloqueo que el checkout online: sin deadlocks
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($products->count() !== $quantities->count()) {
                throw ValidationException::withMessages(['items' => 'Uno de los productos ya no existe.']);
            }

            // La venta pertenece a la sucursal de sus productos: una sola, y accesible para quien vende (S-H7).
            $branchIds = $products->map(fn (Products $product) => (int) $product->category->id_branches)->unique();
            if ($branchIds->count() !== 1) {
                throw ValidationException::withMessages([
                    'items' => 'Todos los productos de una venta deben ser de la misma sucursal.',
                ]);
            }
            $branchId = $branchIds->first();
            abort_unless($request->user()->canAccessBranch($branchId), 403, 'No puedes vender productos de otra sucursal.');

            $lines = [];
            $subtotal = 0.0;
            foreach ($quantities as $productId => $quantity) {
                $product = $products->get($productId);

                if ($product->state !== 'active') {
                    throw ValidationException::withMessages(['items' => "«{$product->name}» está desactivado."]);
                }

                // Antes el stock podía quedar en negativo: dos cajas (o caja y web) vendiendo la última unidad.
                if ((int) $product->stock < $quantity) {
                    throw new ConflictHttpException("Stock insuficiente de «{$product->name}»: quedan {$product->stock}.");
                }

                $unitPrice = Pricing::finalUnitPrice($product);
                $lineTotal = round($unitPrice * $quantity, 2);
                $lines[] = [
                    'product' => $product,
                    'quantity' => $quantity,
                    'discount' => round((float) $product->unit_price - $unitPrice, 2),
                    'sub_total' => $lineTotal,
                ];
                $subtotal += $lineTotal;
            }

            $deliveryType = $validateData['delivery_type'] ?? 'store';
            $deliveryDistance = $deliveryType === 'delivery' ? (float) $validateData['delivery_distance'] : null;
            $deliveryFee = $deliveryDistance === null
                ? 0.0
                : round(config('storefront.delivery.base_fee') + $deliveryDistance * config('storefront.delivery.fee_per_km'), 2);

            $sale = Sale::create([
                'branch_id' => $branchId,
                'id_customers' => $validateData['id_customers'],
                'id_users' => $request->user()->id,
                'voucher_number' => 'VNT-'.Str::upper(Str::ulid()),
                'igv' => Pricing::IGV_RATE,
                'total' => round($subtotal + $deliveryFee, 2),
                'payment_method' => $validateData['payment_method'],
                'voucher' => $validateData['voucher'],
                'document' => $validateData['document'] ?? null,
                'date_time' => now(),
                'status' => 'completed',
                'customer_lat' => $validateData['customer_lat'] ?? null,
                'customer_lng' => $validateData['customer_lng'] ?? null,
                'customer_address' => $validateData['customer_address'] ?? null,
                'delivery_type' => $deliveryType,
                'delivery_distance' => $deliveryDistance,
                'delivery_fee' => $deliveryFee,
            ]);

            foreach ($lines as $line) {
                SaleDetail::create([
                    'id_sales' => $sale->id,
                    'id_products' => $line['product']->id,
                    'quantity' => $line['quantity'],
                    'discount' => $line['discount'],
                    'sub_total' => $line['sub_total'],
                ]);

                app(StockLedger::class)->move($line['product'], -$line['quantity'], StockMovement::SALE, $sale);
            }

            return $sale;
        });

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

    public function print(Sale $sale)
    {
        $this->authorize('manage', $sale);

        $sale->load(['customer', 'user:id,name,lastname', 'saleDetails.product']);

        $pdf = Pdf::loadView('pdf.sale_ticket', compact('sale'));

        return $pdf->stream('ticket_venta_'.$sale->voucher_number.'.pdf');
    }

    /** Historial de ventas (antes en /sales/{id}, con un id que se ignoraba). */
    public function history(Request $request)
    {
        /** @var User $user */
        $user = auth()->user();
        $isGlobal = $this->isGlobalUser();
        $branchId = $this->currentBranchId();

        // Search and pagination parameters
        $search = $request->string('search')->trim();
        // Acotado: un per_page enorme con 4 niveles de relaciones agotaba la memoria (S-M10).
        $perPage = min(max($request->integer('per_page', 20), 1), 100);
        $dateFrom = $request->date('date_from');
        $dateTo = $request->date('date_to');
        $status = $request->query('status');

        $salesQuery = Sale::with(['customer', 'user:id,name,lastname', 'saleDetails.product.category.branch']);

        // Personal no global: solo ventas de su sucursal. (Los clientes usan /my-orders.)
        if (! $isGlobal) {
            $salesQuery->where('branch_id', $branchId);
        }

        // Apply search filters
        if ($search) {
            $salesQuery->where(function ($q) use ($search) {
                $q->where('voucher_number', 'like', "%{$search}%")
                    ->orWhereHas('customer', function ($cq) use ($search) {
                        $cq->where('name', 'like', "%{$search}%")
                            ->orWhere('dni', 'like', "%{$search}%");
                    });
            });
        }

        // Date range filter
        if ($dateFrom) {
            $salesQuery->whereDate('created_at', '>=', $dateFrom);
        }
        if ($dateTo) {
            $salesQuery->whereDate('created_at', '<=', $dateTo);
        }

        // Status filter
        if ($status) {
            $salesQuery->where('status', $status);
        }

        $sales = $salesQuery->latest()->paginate($perPage)->withQueryString();

        return Inertia::render('sales/show', [
            'sales' => $sales,
            'filters' => [
                'search' => $search->toString(),
                'date_from' => $dateFrom?->toDateString(),
                'date_to' => $dateTo?->toDateString(),
                'status' => $status,
            ],
            'isClient' => $user->role === 'cliente',
            'userRole' => $user->role,
        ]);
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
            ->with(['saleDetails.product', 'user:id,name'])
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
            ->paginate(10);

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
