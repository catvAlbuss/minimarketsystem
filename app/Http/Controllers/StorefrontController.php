<?php

namespace App\Http\Controllers;

use App\Actions\Storefront\PlaceOnlineOrder;
use App\Http\Requests\Storefront\CheckoutRequest;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Products;
use App\Models\Promotion;
use App\Models\SaleDetail;
use App\Support\Pricing;
use App\Tenancy\TenantCache;
use Closure;
use Illuminate\Http\Request;

class StorefrontController extends Controller
{
    /**
     * Return all active branches for the storefront branch selector.
     */
    public function branches()
    {
        return response()->json($this->cached('branches', 'list', 3600, function (): array {
            $branches = Branch::where('state', 'active')
                ->orderBy('name')
                ->get(['id', 'name', 'address', 'opening_time', 'closing_time', 'lat', 'lng']);

            return [
                'data' => $branches->map(fn (Branch $branch) => [
                    'id' => $branch->id,
                    'name' => $branch->name,
                    'address' => $branch->address,
                    'opening_time' => $branch->opening_time,
                    'closing_time' => $branch->closing_time,
                    'lat' => $branch->lat,
                    'lng' => $branch->lng,
                ])->values(),
                // Tarifa vigente: el carrito estima el total con los mismos valores que cobra el servidor.
                'meta' => ['delivery' => config('storefront.delivery')],
            ];
        }));
    }

    public function categories(Request $request)
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
        ]);

        return response()->json($this->cached('catalog', 'categories:'.md5((string) json_encode($validated)), 60, function () use ($validated): array {
            $categories = Category::query()
                ->with(['branch:id,name'])
                ->whereHas('products', function ($query) {
                    $query->where('state', 'active')
                        ->where('stock', '>', 0);
                })
                ->when(isset($validated['branch_id']), function ($query) use ($validated) {
                    $query->where('id_branches', $validated['branch_id']);
                })
                ->orderBy('name')
                ->get(['id', 'id_branches', 'name', 'description']);

            return [
                'data' => $categories->map(fn (Category $category) => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'description' => $category->description,
                    'branch' => [
                        'id' => $category->branch?->id,
                        'name' => $category->branch?->name,
                    ],
                ])->values(),
            ];
        }));
    }

    public function products(Request $request)
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'search' => ['nullable', 'string', 'max:255'],
            'only_offers' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $perPage = $validated['per_page'] ?? 12;
        $cacheKey = 'products:'.md5((string) json_encode([$validated, $request->boolean('only_offers'), $request->integer('page', 1)]));

        return response()->json($this->cached('catalog', $cacheKey, 60, function () use ($validated, $perPage, $request): array {

            $products = Products::query()
                ->with(['category:id,id_branches,name', 'category.branch:id,name'])
                ->where('state', 'active')
                ->where('stock', '>', 0)
                ->when(isset($validated['branch_id']), function ($query) use ($validated) {
                    $query->whereHas('category', function ($categoryQuery) use ($validated) {
                        $categoryQuery->where('id_branches', $validated['branch_id']);
                    });
                })
                ->when(isset($validated['category_id']), function ($query) use ($validated) {
                    $query->where('id_categories', $validated['category_id']);
                })
                ->when(! empty($validated['search']), fn ($query) => $query->search($validated['search']))
                ->when($request->boolean('only_offers'), function ($query) {
                    $query->where('promotion_discount', '>', 0);
                })
                ->orderBy('name')
                ->paginate($perPage)
                ->withQueryString();

            return [
                'data' => $products->getCollection()->map(fn (Products $product) => $this->productPayload($product))->values(),
                'meta' => [
                    'current_page' => $products->currentPage(),
                    'last_page' => $products->lastPage(),
                    'per_page' => $products->perPage(),
                    'total' => $products->total(),
                ],
            ];
        }));
    }

    public function promotions(Request $request)
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
        ]);

        return response()->json($this->cached('catalog', 'promotions:'.md5((string) json_encode($validated)), 60, function () use ($validated): array {
            $promotions = Promotion::query()
                ->with([
                    'product:id,id_categories,name,image,state,stock',
                    'product.category:id,id_branches,name',
                ])
                ->where('state', 'active')
                ->when(isset($validated['branch_id']), function ($query) use ($validated) {
                    $query->whereHas('product.category', function ($categoryQuery) use ($validated) {
                        $categoryQuery->where('id_branches', $validated['branch_id']);
                    });
                })
                ->get();

            $grouped = $promotions
                ->groupBy('name_promotion')
                ->map(function ($group, $namePromotion) {
                    $first = $group->first();

                    $items = $group
                        ->filter(fn (Promotion $promotion) => $promotion->product && $promotion->product->state === 'active' && $promotion->product->stock > 0)
                        ->map(fn (Promotion $promotion) => [
                            'id' => $promotion->product->id,
                            'name' => $promotion->product->name,
                            'image' => $promotion->product->image,
                        ])
                        ->values();

                    return [
                        'name_promotion' => $namePromotion,
                        'price' => (float) $first->price,
                        'image' => $group->firstWhere('image', '!=', null)?->image,
                        'items_count' => $items->count(),
                        'items' => $items,
                    ];
                })
                ->values();

            return ['data' => $grouped->all()];
        }));
    }

    /**
     * Respuestas públicas del catálogo cacheadas por minimarket (TenantCache). El catálogo se invalida al
     * editar productos, categorías o promociones; el stock cambia con cada venta sin invalidar, por eso
     * el TTL es corto: un producto agotado puede verse hasta un minuto, y el checkout lo revalida.
     *
     * @param  Closure(): array<string, mixed>  $build
     * @return array<string, mixed>
     */
    private function cached(string $area, string $key, int $seconds, Closure $build): array
    {
        return app(TenantCache::class)->remember($area, 'storefront:'.$key, $seconds, $build);
    }

    /**
     * Checkout anónimo: CheckoutRequest valida (y aplica las funciones del plan); PlaceOnlineOrder registra el pedido.
     */
    public function checkout(CheckoutRequest $request, PlaceOnlineOrder $placeOnlineOrder)
    {
        $sale = $placeOnlineOrder->handle($request->validated(), $request->file('payment_capture'), $request->ip());

        return response()->json([
            'message' => 'Pedido registrado. La tienda lo confirmará en breve.',
            'data' => [
                'sale_id' => $sale->id,
                'voucher_number' => $sale->voucher_number,
                'total' => (float) $sale->total,
                'delivery_fee' => (float) $sale->delivery_fee,
                'payment_method' => $sale->payment_method,
                'voucher' => $sale->voucher,
                'items' => $sale->saleDetails->map(fn (SaleDetail $detail) => [
                    'product_id' => $detail->id_products,
                    'name' => $detail->product?->name,
                    'quantity' => (int) $detail->quantity,
                    'discount' => (float) $detail->discount,
                    'sub_total' => (float) $detail->sub_total,
                ])->values(),
            ],
        ], 201);
    }

    private function productPayload(Products $product): array
    {
        $finalPrice = Pricing::finalUnitPrice($product);

        return [
            'id' => $product->id,
            'code' => $product->code,
            'name' => $product->name,
            'description' => $product->description,
            'unit_price' => (float) $product->unit_price,
            'promotion_discount' => (int) $product->promotion_discount,
            'final_price' => $finalPrice,
            // Sin stock exacto (B3): disponibilidad y el máximo que se puede pedir de una vez.
            'availability' => match (true) {
                (int) $product->stock <= 0 => 'out',
                (int) $product->stock <= 5 => 'low',
                default => 'in_stock',
            },
            // Tope fijo por pedido, sin relación con el stock (no revela cuántas unidades quedan).
            'max_quantity' => (int) $product->stock > 0 ? (int) config('storefront.max_quantity_per_product') : 0,
            'image' => $product->image,
            'category' => [
                'id' => $product->category?->id,
                'name' => $product->category?->name,
            ],
            'branch' => [
                'id' => $product->category?->branch?->id,
                'name' => $product->category?->branch?->name,
            ],
        ];
    }
}
