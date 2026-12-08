<?php

namespace App\Http\Controllers;

use App\Actions\Products\CreateProduct;
use App\Actions\Products\UpdateProduct;
use App\Catalog\BarcodeCatalog;
use App\Catalog\ProductCodeResolver;
use App\Catalog\SimilarProducts;
use App\Concerns\HasBranchScope;
use App\Http\Requests\Products\AttachProductBarcodeRequest;
use App\Http\Requests\Products\StoreProductRequest;
use App\Http\Requests\Products\UpdateProductRequest;
use App\Models\BuyDetail;
use App\Models\Category;
use App\Models\Products;
use App\Support\Barcode;
use App\Support\Pricing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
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
        // Productos sin costo: sin él la ganancia sale incompleta (aviso del tablero, docs/04 §15).
        $withoutCost = $request->boolean('without_cost');

        // El stock que se muestra y se edita es el de una sucursal (ADR-010): la del usuario, o la elegida
        // por un usuario global (por defecto, la primera).
        $branches = $this->availableBranches();
        $stockBranchId = $this->isGlobalUser()
            ? ($branches->firstWhere('id', $branchId)?->id ?? $branches->first()?->id)
            : $this->currentBranchId();

        $products = Products::query()
            ->with(['category:id,name', 'barcodes:id,product_id,barcode,units_per_pack,label,price'])
            // El personal de sucursal ve lo que maneja su sucursal; un usuario global, todo el catálogo.
            ->when(! $this->isGlobalUser(), fn ($q) => $q->carriedBy((int) $stockBranchId))
            ->withBranchStock((int) $stockBranchId)
            ->when($search->isNotEmpty(), fn ($q) => $q->search($search->toString()))
            ->when($categoryId, fn ($q) => $q->where('id_categories', $categoryId))
            ->when($state, fn ($q) => $q->where('state', $state))
            ->when($withoutCost, fn ($q) => $q->where('products.cost_price', '<=', 0)->where('products.state', 'active'))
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
                'without_cost' => $withoutCost,
            ],
        ]);
    }

    /** Resultados del buscador de productos (promociones, proveedores): pocos y livianos. */
    public const LOOKUP_RESULTS = 20;

    /** Lotes recientes en el historial de compras de un producto. */
    public const PURCHASE_HISTORY = 10;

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
    public function barcode(Request $request, ProductCodeResolver $resolver, BarcodeCatalog $catalog, SimilarProducts $similar): JsonResponse
    {
        $code = Barcode::normalize((string) $request->validate(['code' => ['required', 'string', 'max:64']])['code']);
        $match = $resolver->resolve($code);
        $product = $match === null ? null : Products::query()->find($match['product_id'], ['id', 'code', 'name']);

        return response()->json([
            'code' => $code,
            'valid' => Barcode::isValid($code),
            'product' => $product?->only(['id', 'code', 'name']),
            'suggestion' => $suggestion = ($product === null ? $catalog->suggest($code) : null),
            // «¿Es otro sabor de…?»: los parecidos, para responder con un toque (docs/04 §10).
            'similar' => $product === null && Barcode::isValid($code) ? $similar->for($suggestion['name'] ?? null) : [],
        ]);
    }

    /**
     * «Es otro sabor de este» (docs/04 §10): el código nuevo se cobra como este producto, con su mismo
     * precio y su mismo stock. Queda en «Sabores y empaques» de la ficha, con su nombre corto.
     */
    public function attachBarcode(AttachProductBarcodeRequest $request): JsonResponse
    {
        $product = $request->product();
        $code = Barcode::normalize($request->validated('code'));

        if ($code === Barcode::normalize((string) $product->code)) {
            throw ValidationException::withMessages(['code' => 'Ese ya es el código principal de este producto.']);
        }
        if ($product->barcodes()->where('barcode', '!=', $code)->count() >= AttachProductBarcodeRequest::MAX_EXTRA_BARCODES) {
            throw ValidationException::withMessages(['code' => 'Este producto ya tiene '.AttachProductBarcodeRequest::MAX_EXTRA_BARCODES.' sabores o empaques.']);
        }

        $label = trim((string) $request->validated('label'));
        $product->barcodes()->updateOrCreate(['barcode' => $code], [
            'units_per_pack' => (int) ($request->validated('units_per_pack') ?? 1),
            'label' => $label === '' ? null : $label,
        ]);

        return response()->json([
            'product' => $product->only(['id', 'code', 'name']),
            'code' => $code,
            'label' => $label === '' ? null : $label,
        ], 201);
    }

    /**
     * Solo el precio de venta (docs/04 §14): desde el aviso de «Llegó mercadería» cuando un lote salió más
     * caro. Misma regla que editar la ficha: Policy de la sucursal.
     */
    public function updatePrice(Request $request, Products $product): JsonResponse
    {
        $this->authorize('update', $product);
        $data = $request->validate(['unit_price' => ['required', 'numeric', 'min:0.01', 'max:1000000']], [
            'unit_price.min' => 'El precio debe ser mayor que 0.',
        ]);

        $product->update(['unit_price' => round((float) $data['unit_price'], 2)]);

        return response()->json([
            'message' => "Nuevo precio de «{$product->name}»: S/ ".number_format((float) $product->unit_price, 2),
            'data' => ['id' => $product->id, 'unit_price' => (float) $product->unit_price, 'final_price' => Pricing::finalUnitPrice($product)],
        ]);
    }

    /**
     * Lo que costó cada lote recibido de un producto, del más reciente al más antiguo (docs/04 §14). El
     * personal de sucursal ve los de su sucursal.
     */
    public function purchases(Products $product): JsonResponse
    {
        $lines = BuyDetail::query()
            ->join('buys', 'buys.id', '=', 'buy_details.id_buys')
            ->leftJoin('providers', 'providers.id', '=', 'buys.id_provider')
            ->where('buy_details.id_products', $product->id)
            ->whereNotNull('buys.received_at')
            ->when(! $this->isGlobalUser(), fn ($query) => $query->where('buys.branch_id', $this->currentBranchId()))
            ->orderByDesc('buys.received_at')
            ->limit(self::PURCHASE_HISTORY)
            ->get([
                'buys.received_at', 'providers.company_name AS provider', 'buy_details.quantity',
                'buy_details.presentation_name', 'buy_details.presentation_units', 'buy_details.sub_total',
            ]);

        return response()->json(['data' => $lines->map(fn ($line): array => [
            'date' => $line->received_at,
            'provider' => $line->provider,
            'units' => (int) $line->quantity,
            'presentation' => $line->presentation_units > 1
                ? intdiv((int) $line->quantity, (int) $line->presentation_units).' × '.$line->presentation_name
                : null,
            'unit_cost' => $line->quantity > 0 ? round((float) $line->sub_total / (int) $line->quantity, 4) : 0,
            'total' => (float) $line->sub_total,
        ])->values()]);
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
