<?php

namespace App\Http\Controllers;

use App\Actions\Products\CreateProduct;
use App\Actions\Products\UpdateProduct;
use App\Concerns\HasBranchScope;
use App\Http\Requests\Products\StoreProductRequest;
use App\Http\Requests\Products\UpdateProductRequest;
use App\Models\Category;
use App\Models\Products;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
            ->when($search->isNotEmpty(), fn ($q) => $q->search($search->toString()))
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

    /** Resultados del buscador de productos (promociones, proveedores): pocos y livianos. */
    public const LOOKUP_RESULTS = 20;

    /**
     * Buscador de productos para formularios (componente ProductPicker). Reemplaza a las props que
     * enviaban el catálogo completo a promociones y proveedores (Fase 2.4). Con ids[] resuelve los ya
     * elegidos, p. ej. al editar. Siempre dentro de la sucursal del usuario.
     */
    public function lookup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'ids' => ['nullable', 'array', 'max:'.self::LOOKUP_RESULTS],
            'ids.*' => ['integer'],
        ]);

        $products = Products::query()
            ->select(['id', 'code', 'name', 'description', 'unit_price', 'promotion_discount', 'stock'])
            ->when(! $this->isGlobalUser(), fn ($q) => $this->scopeByBranchOnProducts($q))
            ->when(isset($validated['ids']), fn ($q) => $q->whereKey($validated['ids']))
            ->when(! isset($validated['ids']) && filled($validated['search'] ?? null), fn ($q) => $q->search($validated['search'], includeDescription: false))
            ->orderBy('name')
            ->limit(self::LOOKUP_RESULTS)
            ->get();

        return response()->json(['data' => $products]);
    }

    public function store(StoreProductRequest $request, CreateProduct $createProduct)
    {
        $createProduct->handle($request->validated(), $request->hasFile('image') ? $request->file('image') : null);

        return to_route('products.index');
    }

    /** UpdateProductRequest resuelve el producto (404) y aplica ProductsPolicy@update (403) antes de validar. */
    public function update(UpdateProductRequest $request, UpdateProduct $updateProduct)
    {
        $updateProduct->handle($request->product(), $request->validated(), $request->hasFile('image') ? $request->file('image') : null);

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
}
