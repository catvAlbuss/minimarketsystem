<?php

namespace App\Http\Controllers;

use App\Actions\Purchases\UpdatePurchase;
use App\Concerns\HasBranchScope;
use App\Http\Requests\Purchases\UpdatePurchaseRequest;
use App\Models\Buy;
use App\Models\InventoryStock;
use App\Models\Products;
use App\Models\Provider;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class BuyController extends Controller
{
    use HasBranchScope;

    public const PER_PAGE = 30;

    /** Productos por reponer que se muestran a la vez en Compras. */
    public const LOW_STOCK_LIMIT = 100;

    public function index()
    {
        $buys = Buy::with(['provider', 'user:id,name,lastname'])
            ->withCount('buyDetails')
            // Antes se filtraba por la sucursal de quien registró la compra, y las de usuarios globales
            // se veían en todas las sucursales (S-M3).
            ->when(! $this->isGlobalUser(), fn ($query) => $query->where('branch_id', $this->currentBranchId()))
            ->latest('id')
            // Sin count(*) y por páginas: antes se enviaban todas las compras de la historia.
            ->simplePaginate(self::PER_PAGE)
            ->withQueryString();

        $providers = Provider::query()->orderBy('company_name')->get(['id', 'company_name', 'ruc']);
        $users = $this->isGlobalUser()
            ? User::query()->staff()->get(['id', 'name', 'lastname'])
            : User::where('branch_id', $this->currentBranchId())->get(['id', 'name', 'lastname']);

        // Productos con poco stock (hasta su mínimo, low_stock_at) para reponer: 0 → 'red', el resto → 'yellow'.
        // Lista de trabajo para reponer: los más urgentes primero y con tope (con un catálogo grande
        // eran miles de productos con todas sus columnas en cada carga, Fase 2.4).
        // Por sucursal (ADR-010): la del usuario, o la que elige un usuario global (por defecto, la primera).
        $branches = $this->availableBranches();
        $stockBranchId = $this->isGlobalUser()
            ? ($branches->firstWhere('id', request()->integer('branch_id'))?->id ?? $branches->first()?->id)
            : $this->currentBranchId();
        $lowStockProducts = InventoryStock::query()
            ->join('products', 'products.id', '=', 'inventory_stocks.product_id')
            ->whereNull('products.deleted_at')
            ->whereColumn('inventory_stocks.quantity', '<=', 'products.low_stock_at')
            ->where('inventory_stocks.branch_id', $stockBranchId)
            ->orderBy('inventory_stocks.quantity')
            ->orderBy('products.name')
            ->limit(self::LOW_STOCK_LIMIT)
            ->get(['products.id', 'products.code', 'products.name', 'products.unit_price', 'products.low_stock_at', 'inventory_stocks.quantity as stock', 'inventory_stocks.branch_id'])
            ->map(function ($p) {
                $p->reorder_level = $p->stock === 0 ? 'red' : 'yellow';

                return $p;
            });

        return Inertia::render('buys/index', [
            'buys' => $buys,
            'providers' => $providers,
            'users' => $users,
            'branches' => $branches,
            'stock_branch_id' => $stockBranchId,
            'low_stock_products' => $lowStockProducts,
        ]);
    }

    public function store(Request $request)
    {
        $validateData = $request->validate([
            'id_provider' => 'required|exists:providers,id',
            'voucher_number' => 'required|string|max:255|unique:buys,voucher_number',
            'branch_id' => 'nullable|integer|exists:branches,id',
            'total' => 'required|numeric|min:0',
            'payment_method' => 'required|in:cash,card,yape,plin',
            'payment_status' => 'required|in:cancelled,pending,delivered',
            'date_time' => 'nullable|date',
        ]);

        // Quien registra es el usuario autenticado, no un valor del formulario (S-M4).
        // Sucursal: la del usuario; un usuario global puede indicarla.
        $branchId = $this->isGlobalUser() ? ($validateData['branch_id'] ?? null) : $this->currentBranchId();

        Buy::create([
            'branch_id' => $branchId,
            'id_provider' => $validateData['id_provider'],
            'id_users' => $request->user()->id,
            'voucher_number' => $validateData['voucher_number'],
            'date_time' => $validateData['date_time'] ?? now(),
            'total' => $validateData['total'],
            'payment_method' => $validateData['payment_method'],
            'payment_status' => $validateData['payment_status'],
        ]);

        return to_route('buys.index');
    }

    /** UpdatePurchaseRequest resuelve la compra (404) y aplica BuyPolicy@update (403) antes de validar. */
    public function update(UpdatePurchaseRequest $request, UpdatePurchase $updatePurchase)
    {
        $updatePurchase->handle($request->buy(), $request->validated());

        return to_route('buys.index');
    }

    public function destroy(Buy $buy)
    {
        $this->authorize('delete', $buy);

        if ($buy->received_at !== null) {
            return back()->withErrors(['delete' => 'Una compra recibida no se elimina: su mercadería ya está en el stock.']);
        }

        $buy->delete();

        return to_route('buys.index');
    }

    /**
     * Create a buy order and corresponding buy details in a single request.
     */
    public function order(Request $request)
    {
        $data = $request->validate([
            'id_provider' => 'required|exists:providers,id',
            'items' => 'required|array|min:1',
            'items.*.id_products' => ['required', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'items.*.quantity' => 'required|integer|min:1',
            // Costo unitario de compra (sin él se usa el costo actual del producto): define la ganancia.
            'items.*.unit_cost' => 'nullable|numeric|min:0|max:1000000',
            'payment_method' => 'nullable|in:cash,card,yape,plin',
            'branch_id' => 'nullable|integer',
        ]);

        // La orden es de la sucursal que compra: la del usuario o la que elige un usuario global. El
        // catálogo es compartido (ADR-010): se puede pedir un producto que la sucursal aún no maneja.
        $branchId = $this->operatingBranchId($data['branch_id'] ?? null);

        $userId = $request->user()->id;

        // ULID: dos órdenes en el mismo segundo chocaban con la restricción única (S-L6).
        $voucher = 'ORDER-'.Str::upper(Str::ulid());

        DB::transaction(function () use ($data, $userId, $voucher, $branchId) {
            $total = 0;

            $buy = Buy::create([
                'branch_id' => $branchId,
                'id_provider' => $data['id_provider'],
                'id_users' => $userId,
                'voucher_number' => $voucher,
                'total' => 0, // temporary, will update
                'payment_method' => $data['payment_method'] ?? 'cash',
                'payment_status' => 'pending',
            ]);

            foreach ($data['items'] as $item) {
                $product = Products::findOrFail($item['id_products']);
                // Antes se usaba el precio de venta como costo de compra.
                $unitCost = isset($item['unit_cost']) ? (float) $item['unit_cost'] : (float) $product->cost_price;
                $subTotal = round($unitCost * $item['quantity'], 2);
                $total += $subTotal;

                $buy->buyDetails()->create([
                    'id_products' => $item['id_products'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $unitCost,
                    'sub_total' => $subTotal,
                ]);
            }

            $buy->update(['total' => $total]);

        });

        return to_route('buys.index')->with('success', 'Pedido creado correctamente.');
    }
}
