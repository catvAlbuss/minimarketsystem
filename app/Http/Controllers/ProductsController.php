<?php

namespace App\Http\Controllers;

use App\Actions\Products\CreateProduct;
use App\Actions\Products\UpdateProduct;
use App\Catalog\BarcodeCatalog;
use App\Catalog\ProductCodeResolver;
use App\Concerns\HasBranchScope;
use App\Http\Requests\Products\StoreProductRequest;
use App\Http\Requests\Products\UpdateProductRequest;
use App\Models\Category;
use App\Models\Products;
use App\Support\Barcode;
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

        // El stock que se muestra y se edita es el de una sucursal (ADR-010): la del usuario, o la elegida
        // por un usuario global (por defecto, la primera).
        $branches = $this->availableBranches();
        $stockBranchId = $this->isGlobalUser()
            ? ($branches->firstWhere('id', $branchId)?->id ?? $branches->first()?->id)
            : $this->currentBranchId();

        $products = Products::query()
            ->with(['category:id,name', 'barcodes:id,product_id,barcode,units_per_pack'])
            // El personal de sucursal ve lo que maneja su sucursal; un usuario global, todo el catálogo.
            ->when(! $this->isGlobalUser(), fn ($q) => $q->carriedBy((int) $stockBranchId))
            ->withBranchStock((int) $stockBranchId)
            ->when($search->isNotEmpty(), fn ($q) => $q->search($search->toString()))
            ->when($categoryId, fn ($q) => $q->where('id_categories', $categoryId))
            ->when($state, fn ($q) => $q->where('state', $state))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        $categories = Category::query()->orderBy('name')->get(['id', 'name']);

        return Inertia::render('products/index', [
            'products' => $products,
            'categories' => $categories,
            'branches' => $branches,
            'stock_branch_id' => $stockBranchId,
            // Crear una categoría desde la ficha del producto (mismo criterio que la pantalla de categorías).
            'canCreateCategories' => $request->user()->can('create categories') && $this->managesSharedCatalog(),
            'filters' => [
                'search' => $search->toString(),
                'branch_id' => $stockBranchId,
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
            ->select(['id', 'code', 'name', 'description', 'unit_price', 'promotion_discount'])
            // Personal de sucursal: lo que maneja su sucursal y su saldo ahí; global: todo, con el total.
            ->when(! $this->isGlobalUser(), fn ($q) => $q->inBranch((int) $this->currentBranchId()), fn ($q) => $q->withTotalStock())
            ->when(isset($validated['ids']), fn ($q) => $q->whereKey($validated['ids']))
            ->when(! isset($validated['ids']) && filled($validated['search'] ?? null), fn ($q) => $q->search($validated['search'], includeDescription: false))
            ->orderBy('name')
            ->limit(self::LOOKUP_RESULTS)
            ->get();

        return response()->json(['data' => $products]);
    }

    /**
     * Un código escaneado en Productos (docs/04 §4): si ya es de un producto, cuál; si es nuevo, el
     * nombre sugerido por el catálogo por EAN (Open Food Facts y lo que registran otros minimarkets).
     */
    public function barcode(Request $request, ProductCodeResolver $resolver, BarcodeCatalog $catalog): JsonResponse
    {
        $code = Barcode::normalize((string) $request->validate(['code' => ['required', 'string', 'max:64']])['code']);
        $match = $resolver->resolve($code);
        $product = $match === null ? null : Products::query()->find($match['product_id'], ['id', 'code', 'name']);

        return response()->json([
            'code' => $code,
            'valid' => Barcode::isValid($code),
            'product' => $product?->only(['id', 'code', 'name']),
            'suggestion' => $product === null ? $catalog->suggest($code) : null,
        ]);
    }

    public function store(StoreProductRequest $request, CreateProduct $createProduct)
    {
        $createProduct->handle($request->validated(), $request->hasFile('image') ? $request->file('image') : null, $request->stockBranchId());

        return to_route('products.index');
    }

    /** UpdateProductRequest resuelve el producto (404) y aplica ProductsPolicy@update (403) antes de validar. */
    public function update(UpdateProductRequest $request, UpdateProduct $updateProduct)
    {
        $updateProduct->handle($request->product(), $request->validated(), $request->hasFile('image') ? $request->file('image') : null, $request->stockBranchId());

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
