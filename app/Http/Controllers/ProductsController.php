<?php

namespace App\Http\Controllers;

use App\Concerns\HasBranchScope;
use App\Inventory\StockLedger;
use App\Models\Category;
use App\Models\Products;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Inertia\Inertia;

class ProductsController extends Controller
{
    use HasBranchScope;

    public function index(Request $request)
    {
        $search = $request->string('search')->trim();
        $branchId = $request->integer('branch_id') ?: null;
        $categoryId = $request->integer('category_id') ?: null;
        $state = $request->query('state');   // 'active' | 'inactive' | null

        $products = Products::with('category.branch')
            ->when(! $this->isGlobalUser(), fn ($q) => $this->scopeByBranchOnProducts($q))
            ->when($search, fn ($q) => $q->where(
                fn ($s) => $s->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
            ))
            ->when($branchId, fn ($q) => $q->whereHas('category', fn ($c) => $c->where('id_branches', $branchId)))
            ->when($categoryId, fn ($q) => $q->where('id_categories', $categoryId))
            ->when($state, fn ($q) => $q->where('state', $state))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        $categories = Category::with('branch')
            ->when(! $this->isGlobalUser(), fn ($q) => $this->scopeByBranchOnCategories($q))
            ->orderBy('name')
            ->get(['id', 'name', 'id_branches']);

        return Inertia::render('products/index', [
            'products' => $products,
            'categories' => $categories,
            'branches' => $this->availableBranches(),
            'filters' => [
                'search' => $search->toString(),
                'branch_id' => $branchId,
                'category_id' => $categoryId,
                'state' => $state,
            ],
        ]);
    }

    public function store(Request $request)
    {
        $validatedData = $request->validate([
            'id_categories' => ['required', $this->categoryInScopeRule()],
            'code' => ['required', 'string', 'max:100', 'unique:products,code'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'image' => ['nullable', 'image', 'max:2048'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'higher_price' => ['required', 'numeric', 'min:0'],
            'stock' => ['required', 'integer', 'min:0'],
            'expiration_date' => ['required', 'date'],
            'promotion_discount' => ['required', 'integer', 'min:0', 'max:100'],
            'state' => ['required', 'in:active,inactive'],
        ]);

        $imagePath = null;
        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->store('products', 'public');
        }

        // El stock inicial entra por el kardex (movimiento "Saldo inicial"), no como un número suelto.
        DB::transaction(function () use ($validatedData, $imagePath): void {
            $product = Products::create([
                ...$validatedData,
                'stock' => 0,
                'image' => $imagePath,
            ]);

            if ((int) $validatedData['stock'] > 0) {
                app(StockLedger::class)->move($product, (int) $validatedData['stock'], StockMovement::INITIAL, null, 'Alta del producto');
            }
        });

        return to_route('products.index');
    }

    public function update(Request $request, string $productsid)
    {
        $products = Products::query()->findOrFail($productsid);

        $this->authorize('update', $products);

        $validatedData = $request->validate([
            // La categoría nueva también debe ser de la sucursal del usuario (S-M2).
            'id_categories' => ['required', $this->categoryInScopeRule()],
            'code' => ['nullable', 'string', 'max:100', Rule::unique('products', 'code')->ignore($products->id)],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'image' => ['nullable', 'image', 'max:2048'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'higher_price' => ['required', 'numeric', 'min:0'],
            'stock' => ['required', 'integer', 'min:0'],
            'expiration_date' => ['required', 'date'],
            'promotion_discount' => ['required', 'integer', 'min:0', 'max:100'],
            'state' => ['required', 'in:active,inactive'],
        ]);

        $imagePath = $products->getRawOriginal('image'); // keep existing stored path
        if ($request->hasFile('image')) {
            $oldPath = $products->imagePathForDeletion();
            if ($oldPath) {
                Storage::disk('public')->delete($oldPath);
            }
            $imagePath = $request->file('image')->store('products', 'public');
        }

        DB::transaction(function () use ($products, $validatedData, $imagePath): void {
            $products->update([
                'id_categories' => $validatedData['id_categories'],
                'code' => $validatedData['code'] ?? $products->code,
                'name' => $validatedData['name'],
                'description' => $validatedData['description'],
                'image' => $imagePath,
                'unit_price' => $validatedData['unit_price'],
                'higher_price' => $validatedData['higher_price'],
                'expiration_date' => $validatedData['expiration_date'],
                'promotion_discount' => $validatedData['promotion_discount'],
                'state' => $validatedData['state'],
            ]);

            // Cambiar el stock desde la ficha es un ajuste de inventario: queda en el kardex con quién lo
            // hizo (antes se sobrescribía sin rastro). Se calcula contra el saldo actual, bajo bloqueo.
            $current = (int) Products::query()->whereKey($products->id)->lockForUpdate()->value('stock');
            $delta = (int) $validatedData['stock'] - $current;
            if ($delta !== 0) {
                app(StockLedger::class)->move($products, $delta, StockMovement::ADJUSTMENT, null, 'Ajuste desde la ficha del producto');
            }
        });

        return to_route('products.index');
    }

    public function destroy(string $productsid)
    {
        $products = Products::query()->findOrFail($productsid);
        $this->authorize('delete', $products);

        // Soft delete: desaparece del catálogo y del POS, pero las ventas y compras antiguas siguen
        // mostrándolo (con su imagen, por eso no se borra el archivo).
        $products->delete();

        return to_route('products.index');
    }

    /** Categoría existente y, para usuarios no globales, de su propia sucursal. */
    private function categoryInScopeRule(): Exists
    {
        return Rule::exists('categories', 'id')
            ->when(! $this->isGlobalUser(), fn (Exists $rule) => $rule->where('id_branches', $this->currentBranchId()));
    }
}
