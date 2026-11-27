<?php

namespace App\Http\Controllers;

use App\Actions\Products\CreateProduct;
use App\Actions\Products\UpdateProduct;
use App\Concerns\HasBranchScope;
use App\Http\Requests\Products\StoreProductRequest;
use App\Http\Requests\Products\UpdateProductRequest;
use App\Models\Category;
use App\Models\Products;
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
