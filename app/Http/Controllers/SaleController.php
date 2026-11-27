<?php

namespace App\Http\Controllers;

use App\Concerns\HasBranchScope;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Products;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
            ->get();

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

    public function create(Request $request)
    {
        // Unused now as POS is in index
    }

    public function store(Request $request)
    {
        $validateData = $request->validate([
            'id_customers' => 'required|exists:customers,id',
            'igv' => 'required|numeric|min:0|max:1',
            'total' => 'required|numeric|min:0',
            'payment_method' => 'required|in:cash,card,yape,plin',
            'voucher' => 'required|in:ticket,invoice',
            'document' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.price_unit' => 'required|numeric|min:0',
            'items.*.total' => 'required|numeric|min:0',
            // Customer location data
            'customer_lat' => 'nullable|numeric',
            'customer_lng' => 'nullable|numeric',
            'customer_address' => 'nullable|string|max:255',
            'delivery_type' => 'nullable|in:store,delivery',
            'delivery_distance' => 'nullable|numeric|min:0',
            'delivery_fee' => 'nullable|numeric|min:0',
        ]);

        // La venta pertenece a la sucursal de sus productos: una sola, y accesible para quien vende (S-H7).
        $branchIds = Products::query()
            ->whereIn('products.id', collect($validateData['items'])->pluck('id'))
            ->join('categories', 'categories.id', '=', 'products.id_categories')
            ->distinct()
            ->pluck('categories.id_branches');

        if ($branchIds->count() !== 1) {
            throw ValidationException::withMessages([
                'items' => 'Todos los productos de una venta deben ser de la misma sucursal.',
            ]);
        }

        $branchId = (int) $branchIds->first();
        abort_unless($request->user()->canAccessBranch($branchId), 403, 'No puedes vender productos de otra sucursal.');

        $sale = DB::transaction(function () use ($validateData, $branchId) {
            /** @var Sale $sale */
            $sale = Sale::create([
                'branch_id' => $branchId,
                'id_customers' => $validateData['id_customers'],
                'id_users' => auth()->id() ?? 1,
                'voucher_number' => 'VNT-'.strtoupper(uniqid()),
                'igv' => $validateData['igv'],
                'total' => $validateData['total'],
                'payment_method' => $validateData['payment_method'],
                'voucher' => $validateData['voucher'],
                'document' => $validateData['document'] ?? null,
                'date_time' => now(),
                'status' => 'completed',
                // Location data
                'customer_lat' => $validateData['customer_lat'] ?? null,
                'customer_lng' => $validateData['customer_lng'] ?? null,
                'customer_address' => $validateData['customer_address'] ?? null,
                'delivery_type' => $validateData['delivery_type'] ?? 'store',
                'delivery_distance' => $validateData['delivery_distance'] ?? null,
                'delivery_fee' => $validateData['delivery_fee'] ?? 0,
            ]);

            foreach ($validateData['items'] as $item) {
                SaleDetail::create([
                    'id_sales' => $sale->id,
                    'id_products' => $item['id'],
                    'quantity' => $item['quantity'],
                    'discount' => 0,
                    'sub_total' => $item['total'],
                ]);

                // Reduce stock
                $product = Products::find($item['id']);
                if ($product) {
                    $product->stock -= $item['quantity'];
                    $product->save();
                }
            }

            return $sale;
        });

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'sale_id' => $sale->id]);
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

    public function show(Request $request, $id = null)
    {
        /** @var User $user */
        $user = auth()->user();
        $isGlobal = $this->isGlobalUser();
        $branchId = $this->currentBranchId();

        // Search and pagination parameters
        $search = $request->string('search')->trim();
        $perPage = $request->integer('per_page', 20);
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

    public function edit(Sale $sale) {}

    public function update(Request $request, string $saleid)
    {
        $sales = Sale::query()->findOrFail($saleid);
        $this->authorize('update', $sales);

        $validateData = $request->validate([
            'id_customers' => 'required|exists:customers,id',
            'igv' => 'nullable|numeric|min:0|max:1',
            'total' => 'required|numeric|min:0',
            'payment_method' => 'required|in:cash,card,yape,plin',
            'voucher' => 'required|in:ticket,invoice',
            'document' => 'nullable|string',
            'date_time' => 'nullable|date',
        ]);

        $sales->update([
            'id_customers' => $validateData['id_customers'],
            'igv' => $validateData['igv'],
            'total' => $validateData['total'],
            'payment_method' => $validateData['payment_method'],
            'voucher' => $validateData['voucher'],
            'document' => $validateData['document'] ?? null,
        ]);

        return to_route('sales.index');
    }

    public function destroy(string $saleid)
    {
        $sales = Sale::query()->findOrFail($saleid);
        $this->authorize('delete', $sales);

        // Return stock before deleting
        foreach ($sales->saleDetails as $detail) {
            $product = Products::find($detail->id_products);
            if ($product) {
                $product->stock += $detail->quantity;
                $product->save();
            }
        }

        $sales->saleDetails()->delete();
        $sales->delete();

        return to_route('sales.index');
    }

    public function confirm(Request $request, Sale $sale)
    {
        $this->authorize('manage', $sale);

        if ($sale->status !== 'pending_activation') {
            return back()->with('error', 'La venta no se encuentra en estado pendiente de activación.');
        }

        $sale->update([
            'status' => 'completed',
        ]);

        return back()->with('success', 'Pago validado y venta confirmada exitosamente.');
    }

    /**
     * Aprobar una venta online (cambiar estado a processing).
     */
    public function approve(Request $request, Sale $sale)
    {
        $this->authorize('manage', $sale);

        if ($sale->status !== 'pending_activation') {
            return back()->with('error', 'La venta no se encuentra en estado pendiente.');
        }

        $sale->update([
            'status' => 'processing',
            'approved_at' => now(),
        ]);

        return back()->with('success', 'Venta aprobada exitosamente. Se está preparando el pedido.');
    }

    /**
     * Marcar una venta como enviada (shipped).
     */
    public function ship(Request $request, Sale $sale)
    {
        $this->authorize('manage', $sale);

        if ($sale->status !== 'processing') {
            return back()->with('error', 'La venta debe estar en estado "Procesando" para ser enviada.');
        }

        if ($sale->delivery_type !== 'delivery') {
            return back()->with('error', 'Solo las ventas con delivery pueden ser marcadas como enviadas.');
        }

        $sale->update([
            'status' => 'shipped',
            'shipped_at' => now(),
        ]);

        return back()->with('success', 'Pedido enviado. El cliente puede seguir el envío en su dashboard.');
    }

    /**
     * Marcar una venta como en tránsito.
     */
    public function inTransit(Request $request, Sale $sale)
    {
        $this->authorize('manage', $sale);

        if ($sale->status !== 'shipped') {
            return back()->with('error', 'La venta debe estar en estado "Enviado".');
        }

        $sale->update([
            'status' => 'in_transit',
        ]);

        return back()->with('success', 'Estado actualizado: En tránsito.');
    }

    /**
     * Marcar una venta como entregada.
     */
    public function deliver(Request $request, Sale $sale)
    {
        $this->authorize('manage', $sale);

        if (! in_array($sale->status, ['shipped', 'in_transit', 'out_for_delivery'])) {
            return back()->with('error', 'La venta debe estar en proceso de entrega.');
        }

        $sale->update([
            'status' => 'delivered',
            'delivered_at' => now(),
        ]);

        return back()->with('success', 'Pedido entregado exitosamente.');
    }

    /**
     * Rechazar una venta online.
     */
    public function reject(Request $request, Sale $sale)
    {
        $this->authorize('manage', $sale);

        if (! in_array($sale->status, ['pending_activation', 'processing'])) {
            return back()->with('error', 'No se puede rechazar una venta en este estado.');
        }

        // Return stock
        foreach ($sale->saleDetails as $detail) {
            $product = Products::find($detail->id_products);
            if ($product) {
                $product->stock += $detail->quantity;
                $product->save();
            }
        }

        $sale->update([
            'status' => 'rejected',
        ]);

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
