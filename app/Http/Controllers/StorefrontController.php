<?php

namespace App\Http\Controllers;

use App\Actions\Storefront\PayOnlineOrder;
use App\Actions\Storefront\PlaceOnlineOrder;
use App\Documents\DocumentLookup;
use App\Documents\Ruc;
use App\Http\Requests\Storefront\CheckoutRequest;
use App\Mail\OrderPlaced;
use App\Models\Branch;
use App\Models\Category;
use App\Models\InventoryStock;
use App\Models\PaymentGatewaySetting;
use App\Models\ProductBarcode;
use App\Models\Products;
use App\Models\Promotion;
use App\Models\SaleDetail;
use App\Payments\PaymentFailed;
use App\Support\Pricing;
use App\Tenancy\TenantCache;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class StorefrontController extends Controller
{
    /**
     * Razón social y estado de un RUC para la factura del carrito, desde el padrón de SUNAT cargado en la
     * base (sin costo y sin datos personales). No consulta servicios externos.
     */
    public function ruc(string $ruc, DocumentLookup $lookup): JsonResponse
    {
        // Sin padrón cargado no se puede decir que el RUC no existe: no se muestra nada.
        if (Ruc::isValid($ruc) && ! $lookup->padronLoaded()) {
            return response()->json(['found' => null]);
        }

        $company = Ruc::isValid($ruc) ? $lookup->fromPadron($ruc) : null;
        if ($company === null) {
            return response()->json([
                'found' => false,
                'message' => Ruc::isValid($ruc) ? 'No encontramos ese RUC en SUNAT. Revisa el número.' : 'Ese RUC no es válido: revisa los 11 dígitos.',
            ], 404);
        }

        return response()->json(['found' => true, ...Arr::only($company->toArray(), ['ruc', 'name', 'address', 'status', 'can_be_invoiced', 'warning'])]);
    }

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
                'meta' => [
                    'delivery' => config('storefront.delivery'),
                    // Pago en línea con Culqi Checkout: solo la llave pública viaja al navegador.
                    'payments' => $this->onlinePayments(),
                ],
            ];
        }));
    }

    public function categories(Request $request)
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('state', 'active')],
        ]);

        return response()->json($this->cached('catalog', 'categories:'.md5((string) json_encode($validated)), 60, function () use ($validated): array {
            // Categorías del catálogo con algún producto disponible en la sucursal elegida (o en alguna).
            $categories = Category::query()
                ->whereHas('products', fn ($query) => $query->where('state', 'active')->availableIn($validated['branch_id'] ?? null))
                ->orderBy('name')
                ->get(['id', 'name', 'description']);

            return [
                'data' => $categories->map(fn (Category $category) => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'description' => $category->description,
                ])->values(),
            ];
        }));
    }

    public function products(Request $request)
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('state', 'active')],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'search' => ['nullable', 'string', 'max:255'],
            'only_offers' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $perPage = $validated['per_page'] ?? 12;
        $cacheKey = 'products:'.md5((string) json_encode([$validated, $request->boolean('only_offers'), $request->integer('page', 1)]));

        return response()->json($this->cached('catalog', $cacheKey, 60, function () use ($validated, $perPage, $request): array {

            // Stock de la sucursal elegida; sin sucursal, disponible en alguna (el checkout la resuelve).
            $branchId = $validated['branch_id'] ?? null;
            $products = Products::query()
                ->with(['category:id,name', 'presentations:id,product_id,label,units_per_pack,price'])
                ->where('state', 'active')
                ->availableIn($branchId)
                ->when($branchId !== null, fn ($query) => $query->withBranchStock($branchId), fn ($query) => $query->withTotalStock())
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
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('state', 'active')],
        ]);

        return response()->json($this->cached('catalog', 'promotions:'.md5((string) json_encode($validated)), 60, function () use ($validated): array {
            // Cada promoción es de una sucursal (ADR-010); sus productos cuentan si hay stock en ella.
            $promotions = Promotion::query()
                ->with('product:id,name,image,state')
                ->where('state', 'active')
                ->when(isset($validated['branch_id']), fn ($query) => $query->where('branch_id', $validated['branch_id']))
                ->get();

            $inStock = InventoryStock::query()
                ->where('quantity', '>', 0)
                ->whereIn('product_id', $promotions->pluck('id_products')->unique())
                ->get(['branch_id', 'product_id'])
                ->mapWithKeys(fn (InventoryStock $stock) => [$stock->branch_id.':'.$stock->product_id => true]);

            $grouped = $promotions
                ->groupBy(fn (Promotion $promotion) => $promotion->branch_id.'|'.$promotion->name_promotion)
                ->map(function ($group) use ($inStock) {
                    $first = $group->first();
                    $namePromotion = $first->name_promotion;

                    $items = $group
                        ->filter(fn (Promotion $promotion) => $promotion->product && $promotion->product->state === 'active'
                            && $inStock->has($promotion->branch_id.':'.$promotion->id_products))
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
    public function checkout(CheckoutRequest $request, PlaceOnlineOrder $placeOnlineOrder, PayOnlineOrder $payOnlineOrder)
    {
        $token = $request->validated('payment_token');
        $gateway = $token ? PaymentGatewaySetting::query()->where('provider', 'culqi')->first() : null;
        if ($token && ! $gateway?->isUsable()) {
            return response()->json(['message' => 'Esta tienda todavía no acepta pagos en línea. Paga con Yape a la tienda o al recibir.'], 422);
        }

        $sale = $placeOnlineOrder->handle($request->validated(), $request->file('payment_capture'), $request->ip());

        // Pago en línea después de apartar el stock: si la pasarela lo rechaza, el pedido se anula y el
        // stock vuelve (PayOnlineOrder).
        if ($token) {
            try {
                $payOnlineOrder->handle($sale, $gateway, $token, (string) $request->validated('payer_email'));
            } catch (PaymentFailed $failed) {
                return response()->json(['message' => $failed->getMessage(), 'errors' => ['payment' => [$failed->getMessage()]]], 402);
            }
        }

        // Seguimiento sin cuenta y confirmación por correo si el cliente dejó el suyo (cola "mail").
        $trackingUrl = route('orders.track', $sale->tracking_token);
        $email = $request->validated('customer.email') ?: $request->validated('payer_email');
        if ($email) {
            Mail::to($email)->queue(new OrderPlaced($sale, app(TenantContext::class)->getOrFail(), $trackingUrl));
        }

        return response()->json([
            'message' => 'Pedido registrado. La tienda lo confirmará en breve.',
            'data' => [
                'sale_id' => $sale->id,
                'voucher_number' => $sale->voucher_number,
                'tracking_url' => $trackingUrl,
                'emailed' => (bool) $email,
                'total' => (float) $sale->total,
                'delivery_fee' => (float) $sale->delivery_fee,
                'payment_method' => $sale->payment_method,
                'voucher' => $sale->voucher,
                'items' => $sale->saleDetails->map(fn (SaleDetail $detail) => [
                    'product_id' => $detail->id_products,
                    'name' => $detail->displayName(),
                    // Como se pidió: 2 (six packs), no 12 unidades.
                    'quantity' => $detail->soldQuantity(),
                    'discount' => (float) $detail->discount,
                    'sub_total' => (float) $detail->sub_total,
                ])->values(),
            ],
        ], 201);
    }

    /** @return array{online: bool, public_key: string|null, test_mode: bool, simulated: bool, checkout_js: string} */
    private function onlinePayments(): array
    {
        $gateway = PaymentGatewaySetting::query()->where('provider', 'culqi')->first();
        $usable = (bool) $gateway?->isUsable();

        return [
            'online' => $usable,
            'public_key' => $usable ? $gateway->public_key : null,
            'test_mode' => $usable && $gateway->isTestMode(),
            // Local sin cuenta de Culqi: el navegador simula el token (PAYMENTS_DRIVER=fake).
            'simulated' => $usable && config('services.payments_driver') === 'fake' && ! app()->isProduction(),
            'checkout_js' => (string) config('services.culqi.checkout_js'),
        ];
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
                (int) $product->stock <= (int) ($product->low_stock_at ?? 5) => 'low',
                default => 'in_stock',
            },
            // Tope fijo por pedido, sin relación con el stock (no revela cuántas unidades quedan).
            'max_quantity' => (int) $product->stock > 0 ? (int) config('storefront.max_quantity_per_product') : 0,
            'image' => $product->image,
            // Six pack, paquete x20… con su precio del servidor (docs/04 §11). Solo los que alcanza el stock.
            'presentations' => $product->relationLoaded('presentations')
                ? $product->presentations
                    ->filter(fn (ProductBarcode $presentation): bool => (int) $product->stock >= (int) $presentation->units_per_pack)
                    ->map(fn (ProductBarcode $presentation): array => [
                        'id' => $presentation->id,
                        'name' => $presentation->presentationName(),
                        'units' => (int) $presentation->units_per_pack,
                        'price' => Pricing::presentationPrice($product, $presentation),
                    ])->values()->all()
                : [],
            // Bebida alcohólica: el checkout pide confirmar la mayoría de edad (docs/04 §12).
            'is_alcoholic' => (bool) $product->is_alcoholic,
            'category' => [
                'id' => $product->category?->id,
                'name' => $product->category?->name,
            ],
        ];
    }
}
