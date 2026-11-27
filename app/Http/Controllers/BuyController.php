<?php

namespace App\Http\Controllers;

use App\Concerns\HasBranchScope;
use App\Inventory\StockLedger;
use App\Models\Buy;
use App\Models\Products;
use App\Models\Provider;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class BuyController extends Controller
{
    use HasBranchScope;

    public function index()
    {
        $buys = Buy::with(['provider', 'user:id,name,lastname'])
            ->withCount('buyDetails')
            // Antes se filtraba por la sucursal de quien registró la compra, y las de usuarios globales
            // se veían en todas las sucursales (S-M3).
            ->when(! $this->isGlobalUser(), fn ($query) => $query->where('branch_id', $this->currentBranchId()))
            ->latest()
            ->get();

        $providers = Provider::all();
        $users = $this->isGlobalUser()
            ? User::all(['id', 'name', 'lastname'])
            : User::where('branch_id', $this->currentBranchId())->get(['id', 'name', 'lastname']);

        // Products with low stock (<=5) to suggest reorders. Status: 0 -> 'red', 1-5 -> 'yellow'
        $lowStockProducts = Products::where('stock', '<=', 5)
            ->when(! $this->isGlobalUser(), fn ($q) => $this->scopeByBranchOnProducts($q))
            ->orderBy('stock', 'asc')
            ->get()
            ->map(function ($p) {
                $p->reorder_level = $p->stock === 0 ? 'red' : 'yellow';

                return $p;
            });

        return Inertia::render('buys/index', [
            'buys' => $buys,
            'providers' => $providers,
            'users' => $users,
            'branches' => $this->availableBranches(),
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
            'total' => $validateData['total'],
            'payment_method' => $validateData['payment_method'],
            'payment_status' => $validateData['payment_status'],
        ]);

        return to_route('buys.index');
    }

    public function update(Request $request, string $buyid)
    {
        $buys = Buy::query()->findOrFail($buyid);
        $this->authorize('update', $buys);

        $validateData = $request->validate([
            'id_provider' => 'required|exists:providers,id',
            'voucher_number' => 'nullable|string|max:255|unique:buys,voucher_number,'.$buys->id,
            'total' => 'required|numeric|min:0',
            'payment_method' => 'required|in:cash,card,yape,plin',
            'payment_status' => 'required|in:cancelled,pending,delivered',
            'date_time' => 'nullable|date',
        ]);

        // Una compra recibida ya sumó su stock: no vuelve a "pendiente" ni se cancela (se corrige con un ajuste).
        if ($buys->received_at !== null && $validateData['payment_status'] !== 'delivered') {
            throw ValidationException::withMessages([
                'payment_status' => 'Esta compra ya se recibió y su mercadería entró al stock. Para corregirla, registra un ajuste de inventario.',
            ]);
        }

        DB::transaction(function () use ($buys, $validateData): void {
            $buys->update([
                'id_provider' => $validateData['id_provider'],
                'total' => $validateData['total'],
                'payment_method' => $validateData['payment_method'],
                'payment_status' => $validateData['payment_status'],
            ]);

            if ($validateData['payment_status'] === 'delivered') {
                $this->receive($buys);
            }
        });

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
            'items.*.id_products' => 'required|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1',
            'payment_method' => 'nullable|in:cash,card,yape,plin',
        ]);

        // La orden es de la sucursal de sus productos: una sola, accesible para el usuario.
        $branchIds = Products::query()
            ->whereIn('products.id', collect($data['items'])->pluck('id_products'))
            ->join('categories', 'categories.id', '=', 'products.id_categories')
            ->distinct()
            ->pluck('categories.id_branches');

        if ($branchIds->count() !== 1) {
            throw ValidationException::withMessages([
                'items' => 'Todos los productos de una orden deben ser de la misma sucursal.',
            ]);
        }

        $branchId = (int) $branchIds->first();
        abort_unless($request->user()->canAccessBranch($branchId), 403, 'No puedes pedir productos de otra sucursal.');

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
                $subTotal = ($product->unit_price ?? 0) * $item['quantity'];
                $total += $subTotal;

                $buy->buyDetails()->create([
                    'id_products' => $item['id_products'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $product->unit_price ?? 0,
                    'sub_total' => $subTotal,
                ]);
            }

            $buy->update(['total' => $total]);

        });

        return to_route('buys.index')->with('success', 'Pedido creado correctamente.');
    }

    /**
     * Recibe la mercadería de una compra: suma el stock de cada línea al kardex una sola vez
     * (antes marcar una compra como entregada no sumaba nada al inventario).
     */
    private function receive(Buy $buy): void
    {
        $locked = Buy::query()->whereKey($buy->id)->lockForUpdate()->firstOrFail();
        if ($locked->received_at !== null) {
            return;
        }

        $ledger = app(StockLedger::class);
        foreach ($locked->buyDetails()->with('product')->orderBy('id_products')->get() as $detail) {
            $ledger->move($detail->product, (int) $detail->quantity, StockMovement::PURCHASE, $locked, 'Compra '.$locked->voucher_number);
        }

        $locked->forceFill(['received_at' => now()])->save();
    }
}
