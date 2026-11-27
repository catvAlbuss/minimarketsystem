<?php

namespace App\Http\Controllers;

use App\Billing\Entitlements;
use App\Inventory\StockLedger;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Products;
use App\Models\Promotion;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Models\StockMovement;
use App\Models\User;
use App\Notifications\StorefrontSalePending;
use App\Rules\Turnstile;
use App\Support\Geo;
use App\Support\Pricing;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class StorefrontController extends Controller
{
    /**
     * Return all active branches for the storefront branch selector.
     */
    public function branches()
    {
        $branches = Branch::where('state', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'address', 'opening_time', 'closing_time', 'lat', 'lng']);

        return response()->json([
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
        ]);
    }

    public function categories(Request $request)
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
        ]);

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

        return response()->json([
            'data' => $categories->map(fn (Category $category) => [
                'id' => $category->id,
                'name' => $category->name,
                'description' => $category->description,
                'branch' => [
                    'id' => $category->branch?->id,
                    'name' => $category->branch?->name,
                ],
            ])->values(),
        ]);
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
            ->when(! empty($validated['search']), function ($query) use ($validated) {
                $query->where(function ($nestedQuery) use ($validated) {
                    $nestedQuery->where('name', 'like', '%'.$validated['search'].'%')
                        ->orWhere('description', 'like', '%'.$validated['search'].'%')
                        ->orWhere('code', 'like', '%'.$validated['search'].'%');
                });
            })
            ->when($request->boolean('only_offers'), function ($query) {
                $query->where('promotion_discount', '>', 0);
            })
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();

        return response()->json([
            'data' => $products->getCollection()->map(fn (Products $product) => $this->productPayload($product))->values(),
            'meta' => [
                'current_page' => $products->currentPage(),
                'last_page' => $products->lastPage(),
                'per_page' => $products->perPage(),
                'total' => $products->total(),
            ],
        ]);
    }

    public function promotions(Request $request)
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
        ]);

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

        return response()->json([
            'data' => $grouped,
        ]);
    }

    public function checkout(Request $request)
    {
        $this->decodeJsonFields($request, ['items', 'customer']);

        // Funciones del plan: tienda online y delivery.
        $entitlements = app(Entitlements::class);
        abort_unless($entitlements->hasFeature('storefront'), 404, 'Esta tienda aún no vende online.');
        if ($request->input('delivery_type') === 'delivery' && ! $entitlements->hasFeature('delivery')) {
            throw ValidationException::withMessages(['delivery_type' => ['Esta tienda no ofrece delivery. Elige recojo en tienda.']]);
        }

        $limits = config('storefront');
        $delivery = $limits['delivery'];

        // customer.id ya no se acepta: un anónimo cargaba pedidos en el historial de otro cliente (S-M1).
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:'.$limits['max_lines_per_order']],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.$limits['max_quantity_per_product']],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'payment_method' => ['nullable', 'in:cash,card,yape,plin'],
            'voucher' => ['nullable', 'in:ticket,invoice'],
            'document' => ['nullable', 'string', 'max:255'],
            'delivery_type' => ['nullable', 'in:store,delivery'],
            // Ubicación del cliente: con ella (y la de la sucursal) el servidor calcula la distancia.
            'customer_lat' => ['nullable', 'required_with:customer_lng', 'numeric', 'between:-90,90'],
            'customer_lng' => ['nullable', 'required_with:customer_lat', 'numeric', 'between:-180,180'],
            // Sin ubicación, la distancia indicada es obligatoria y acotada: antes 0 km era delivery gratis (S-M11).
            'delivery_distance' => [
                'nullable',
                Rule::requiredIf(fn () => $request->input('delivery_type') === 'delivery' && ! $request->filled('customer_lat')),
                'numeric',
                'min:'.$delivery['min_km'],
                'max:'.$delivery['max_km'],
            ],
            'operation_number' => ['nullable', 'string', 'max:50'],
            'payment_capture' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.$limits['payment_capture_max_kb']],
            // CAPTCHA (S-H12): frena scripts que cambian de IP para esquivar el límite.
            'captcha_token' => [Rule::requiredIf(Turnstile::enabled()), new Turnstile],
            'customer' => ['nullable', 'array'],
            'customer.dni' => ['required_with:customer', 'regex:/^\d{8}$/'],
            'customer.name' => ['required_with:customer', 'string', 'max:100'],
            'customer.last_name' => ['required_with:customer', 'string', 'max:100'],
            'customer.email' => ['nullable', 'email', 'max:255'],
            'customer.phone' => ['nullable', 'regex:/^\d{9}$/'],
            'customer.address' => ['nullable', 'required_if:delivery_type,delivery', 'string', 'max:255'],
        ], [
            'delivery_distance.required' => 'Comparte tu ubicación o indica la distancia aproximada para el delivery.',
            'delivery_distance.min' => 'La distancia mínima para delivery es de :min km.',
            'delivery_distance.max' => 'Solo hacemos delivery hasta :max km.',
            'customer.address.required_if' => 'Indica la dirección de entrega.',
        ]);

        // Mismo producto en varias líneas: se suma. Antes cada línea pasaba el control de stock por
        // separado y el total podía dejar el stock en negativo.
        $quantities = collect($validated['items'])
            ->groupBy('product_id')
            ->map(fn ($lines) => (int) $lines->sum('quantity'));

        if ($quantities->contains(fn (int $quantity) => $quantity > $limits['max_quantity_per_product'])) {
            throw ValidationException::withMessages([
                'items' => ["Máximo {$limits['max_quantity_per_product']} unidades por producto en un pedido online."],
            ]);
        }

        // Captura en disco privado (S-L1). Si el pedido falla, se borra: no quedan archivos huérfanos.
        $captureDisk = $limits['payment_capture_disk'];
        $paymentCapturePath = $request->file('payment_capture')?->store('payments', $captureDisk);

        try {
            $sale = DB::transaction(fn () => $this->placeOrder($validated, $quantities, $paymentCapturePath, $request->ip()));
        } catch (Throwable $exception) {
            if ($paymentCapturePath !== null) {
                Storage::disk($captureDisk)->delete($paymentCapturePath);
            }

            throw $exception;
        }

        $this->notifyBranchStaff($sale);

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

    /**
     * Crea el pedido dentro de la transacción: precios desde la base de datos, stock bloqueado por fila.
     *
     * @param  Collection<int|string, int>  $quantities  product_id => cantidad total
     */
    private function placeOrder(array $validated, Collection $quantities, ?string $paymentCapturePath, ?string $clientIp): Sale
    {
        // Unidades apartadas por esta IP en pedidos pendientes (M1).
        $ipPending = (int) SaleDetail::query()
            ->join('sales', 'sales.id', '=', 'sale_details.id_sales')
            ->where('sales.status', 'pending_activation')
            ->where('sales.client_ip', $clientIp)
            ->sum('sale_details.quantity');

        if ($ipPending + $quantities->sum() > config('storefront.max_pending_units_per_ip')) {
            throw new ConflictHttpException('Tienes muchos pedidos pendientes de confirmar. Espera a que la tienda los revise o acércate al local.');
        }

        $products = Products::query()
            ->with('category')
            ->whereIn('id', $quantities->keys())
            ->orderBy('id') // orden fijo de bloqueo: evita deadlocks entre pedidos simultáneos
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        // Unidades ya apartadas por otros pedidos online pendientes (las filas de producto están bloqueadas:
        // dos pedidos simultáneos ven el mismo valor en orden).
        $pendingReserved = SaleDetail::query()
            ->join('sales', 'sales.id', '=', 'sale_details.id_sales')
            ->where('sales.status', 'pending_activation')
            ->whereIn('sale_details.id_products', $quantities->keys())
            ->groupBy('sale_details.id_products')
            ->selectRaw('sale_details.id_products, SUM(sale_details.quantity) AS reserved')
            ->pluck('reserved', 'id_products');
        $maxShare = (float) config('storefront.max_pending_share');

        $lines = [];
        $total = 0.0;

        foreach ($quantities as $productId => $quantity) {
            /** @var Products|null $product */
            $product = $products->get($productId);

            if ($product === null || $product->state !== 'active') {
                throw ValidationException::withMessages([
                    'items' => ['Uno de los productos ya no está disponible. Actualiza tu carrito.'],
                ]);
            }

            if ((int) $product->stock < $quantity) {
                throw new ConflictHttpException("No hay stock suficiente de «{$product->name}».");
            }

            // Tope de reserva online: la tienda física conserva su parte del inventario (A1).
            $reserved = (int) ($pendingReserved[$productId] ?? 0);
            $reservable = max((int) floor(((int) $product->stock + $reserved) * $maxShare), 1);
            if ($reserved + $quantity > $reservable) {
                throw new ConflictHttpException("Por ahora no podemos apartar más unidades de «{$product->name}» en pedidos online. Inténtalo más tarde o acércate a la tienda.");
            }

            if (isset($validated['branch_id']) && (int) $product->category->id_branches !== (int) $validated['branch_id']) {
                throw ValidationException::withMessages([
                    'items' => ["«{$product->name}» no pertenece a la tienda elegida."],
                ]);
            }

            $unitPrice = Pricing::finalUnitPrice($product);
            $subTotal = round($unitPrice * $quantity, 2);
            $lines[] = [
                'product' => $product,
                'quantity' => $quantity,
                'discount' => round((float) $product->unit_price - $unitPrice, 2),
                'sub_total' => $subTotal,
            ];
            $total += $subTotal;
        }

        // Un pedido online es de una sola sucursal (la del catálogo elegido).
        $branchIds = collect($lines)->map(fn (array $line) => (int) $line['product']->category->id_branches)->unique();
        if ($branchIds->count() !== 1) {
            throw ValidationException::withMessages([
                'items' => ['Todos los productos del pedido deben ser de la misma tienda.'],
            ]);
        }

        $deliveryType = $validated['delivery_type'] ?? 'store';
        $deliveryDistance = $deliveryType === 'delivery'
            ? $this->deliveryDistanceKm(Branch::findOrFail($branchIds->first()), $validated)
            : null;
        $deliveryFee = $deliveryDistance === null
            ? 0.0
            : round(config('storefront.delivery.base_fee') + $deliveryDistance * config('storefront.delivery.fee_per_km'), 2);

        $contact = $validated['customer'] ?? null;

        $sale = Sale::create([
            'branch_id' => $branchIds->first(),
            'id_customers' => $this->resolveCustomer($contact)->id,
            'id_users' => $this->systemCashier()->id,
            'voucher_number' => $this->generateVoucherNumber(),
            'igv' => Pricing::IGV_RATE,
            'total' => round($total + $deliveryFee, 2),
            'payment_method' => $validated['payment_method'] ?? 'cash',
            'voucher' => $validated['voucher'] ?? 'ticket',
            'document' => $validated['document'] ?? null,
            'delivery_type' => $deliveryType,
            'delivery_distance' => $deliveryDistance,
            'delivery_fee' => $deliveryFee,
            'payment_capture' => $paymentCapturePath,
            'operation_number' => $validated['operation_number'] ?? null,
            'status' => 'pending_activation',
            // Quién recibe y dónde: se guarda en el pedido, no en la ficha del cliente (C5).
            'contact_name' => $contact ? trim($contact['name'].' '.$contact['last_name']) : null,
            'contact_document' => $contact['dni'] ?? null,
            'contact_phone' => $contact['phone'] ?? null,
            'contact_email' => $contact['email'] ?? null,
            'customer_address' => $contact['address'] ?? null,
            'client_ip' => $clientIp,
            'customer_lat' => $deliveryType === 'delivery' ? ($validated['customer_lat'] ?? null) : null,
            'customer_lng' => $deliveryType === 'delivery' ? ($validated['customer_lng'] ?? null) : null,
        ]);

        foreach ($lines as $line) {
            SaleDetail::create([
                'id_sales' => $sale->id,
                'id_products' => $line['product']->id,
                'quantity' => $line['quantity'],
                'discount' => $line['discount'],
                'sub_total' => $line['sub_total'],
            ]);

            app(StockLedger::class)->move($line['product'], -$line['quantity'], StockMovement::ONLINE_ORDER, $sale);
        }

        return $sale->load('saleDetails.product:id,name');
    }

    /**
     * Distancia de delivery en km. Con ubicación de la sucursal y del cliente la calcula el servidor
     * (la del navegador se ignora); si falta alguna, se usa la indicada, ya acotada por la validación.
     */
    private function deliveryDistanceKm(Branch $branch, array $validated): float
    {
        $limits = config('storefront.delivery');
        $hasCustomerLocation = isset($validated['customer_lat'], $validated['customer_lng']);

        if ($hasCustomerLocation && $branch->lat !== null && $branch->lng !== null) {
            $km = Geo::deliveryKm($branch->lat, $branch->lng, (float) $validated['customer_lat'], (float) $validated['customer_lng']);

            if ($km > $limits['max_km']) {
                throw ValidationException::withMessages([
                    'delivery_distance' => ["Tu ubicación está a unos {$km} km y esta tienda reparte hasta {$limits['max_km']} km. Puedes elegir recojo en tienda."],
                ]);
            }

            return max($km, (float) $limits['min_km']);
        }

        if (! isset($validated['delivery_distance'])) {
            throw ValidationException::withMessages([
                'delivery_distance' => ['Esta tienda aún no registra su ubicación: indica la distancia aproximada.'],
            ]);
        }

        return (float) $validated['delivery_distance'];
    }

    /**
     * Avisa del pedido solo al personal activo que puede confirmarlo en esa sucursal.
     * Antes, con nombres de rol inexistentes, se notificaba a todos los usuarios, clientes incluidos (C6).
     * Un fallo al notificar no anula un pedido ya registrado.
     */
    private function notifyBranchStaff(Sale $sale): void
    {
        try {
            $recipients = User::permission('confirm sales')
                ->where('state', 'active')
                ->with('roles')
                ->get()
                ->filter(fn (User $user) => $user->canAccessBranch($sale->branch_id));

            Notification::send($recipients, new StorefrontSalePending($sale));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * El storefront envía multipart/form-data (por la captura de pago) con items y customer como JSON.
     *
     * @param  list<string>  $fields
     */
    private function decodeJsonFields(Request $request, array $fields): void
    {
        foreach ($fields as $field) {
            $value = $request->input($field);

            if (is_string($value)) {
                $decoded = json_decode($value, true);
                $request->merge([$field => is_array($decoded) ? $decoded : null]);
            }
        }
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

    private function systemCashier(): User
    {
        $user = User::query()->where('email', 'systemcashier@minimarket.local')->first();
        if (! $user) {
            throw ValidationException::withMessages([
                'system' => ['System cashier user was not found. Run seeders.'],
            ]);
        }

        return $user;
    }

    /**
     * Ficha de cliente para un pedido anónimo. La API pública NUNCA modifica una ficha existente (C5).
     *
     * - Sin datos: cliente invitado.
     * - DNI nuevo: se crea la ficha.
     * - DNI ya registrado: el pedido va al cliente invitado, para no cargar pedidos anónimos en la ficha
     *   de esa persona. Sus datos de contacto quedan en el pedido.
     */
    private function resolveCustomer(?array $contact): Customer
    {
        $guest = Customer::query()->where('email', 'guest@minimarket.local')->first()
            ?? throw ValidationException::withMessages(['system' => ['Falta el cliente invitado. Ejecuta los seeders.']]);

        if ($contact === null) {
            return $guest;
        }

        // DNI ya registrado (con o sin cuenta, o eliminado): el pedido va al invitado y el contacto queda en
        // el pedido. Un anónimo no carga pedidos en la ficha de una persona real (B2, auditoría de cierre).
        if (Customer::withTrashed()->where('dni', $contact['dni'])->exists()) {
            return $guest;
        }

        $email = $contact['email'] ?? null;
        if ($email === null || Customer::withTrashed()->where('email', $email)->exists()) {
            $email = "{$contact['dni']}@cliente.local";
        }

        // createOrFirst: dos pedidos simultáneos con el mismo DNI nuevo no chocan con la restricción única.
        $customer = Customer::query()->createOrFirst(['dni' => $contact['dni']], [
            'name' => $contact['name'],
            'last_name' => $contact['last_name'],
            'birthday' => '2000-01-01',
            'email' => $email,
            'phone' => $contact['phone'] ?? '000000000',
            'address' => $contact['address'] ?? 'Sin dirección',
            'score' => 0,
            'state' => 'active',
        ]);

        return $customer->user_id === null ? $customer : $guest;
    }

    private function generateVoucherNumber(): string
    {
        do {
            $voucherNumber = 'WS-'.now()->format('YmdHis').'-'.Str::upper(Str::random(6));
        } while (Sale::query()->where('voucher_number', $voucherNumber)->exists());

        return $voucherNumber;
    }
}
