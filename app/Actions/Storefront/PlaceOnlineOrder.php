<?php

namespace App\Actions\Storefront;

use App\Inventory\StockLedger;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\ProductBarcode;
use App\Models\Products;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Models\StockMovement;
use App\Models\User;
use App\Notifications\StorefrontSalePending;
use App\Support\AlcoholRules;
use App\Support\Geo;
use App\Support\Pricing;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

/**
 * Pedido de la tienda online (checkout anónimo): mismo inventario y misma política de precios que la caja.
 *
 * Precios, totales, stock, sucursal y tarifa de delivery se deciden aquí; queda en estado
 * pending_activation con el stock ya apartado hasta que el personal de la sucursal lo confirme.
 */
final class PlaceOnlineOrder
{
    public function __construct(private readonly StockLedger $ledger)
    {
        //
    }

    /**
     * @param  array<string, mixed>  $validated  datos validados por CheckoutRequest
     * @param  UploadedFile|null  $paymentCapture  captura del pago (Yape/Plin), si la hay
     * @param  string|null  $clientIp  IP del cliente, para el tope de unidades pendientes por IP
     *
     * @throws ValidationException
     * @throws ConflictHttpException
     */
    public function handle(array $validated, ?UploadedFile $paymentCapture, ?string $clientIp): Sale
    {
        $limits = config('storefront');

        // Mismo producto (y misma presentación) en varias líneas: se suma. Antes cada línea pasaba el control
        // de stock por separado y el total podía dejar el stock en negativo. Una línea es por unidad
        // (presentation_id vacío) o por paquete: six pack, paquete x20 (docs/04 §11).
        /** @var Collection<string, array{product_id: int, presentation_id: int|null, quantity: int}> $requested */
        $requested = collect($validated['items'])
            ->groupBy(fn (array $item): string => $item['product_id'].':'.($item['presentation_id'] ?? 0))
            ->map(fn (Collection $lines): array => [
                'product_id' => (int) $lines->first()['product_id'],
                'presentation_id' => isset($lines->first()['presentation_id']) ? (int) $lines->first()['presentation_id'] : null,
                'quantity' => (int) $lines->sum('quantity'),
            ]);

        // Tope por producto en artículos: un six pack cuenta como uno, igual que una unidad.
        $articles = $requested->groupBy('product_id')->map(fn (Collection $lines): int => (int) $lines->sum('quantity'));

        if ($articles->contains(fn (int $quantity) => $quantity > $limits['max_quantity_per_product'])) {
            throw ValidationException::withMessages([
                'items' => ["Máximo {$limits['max_quantity_per_product']} unidades por producto en un pedido online."],
            ]);
        }

        // Captura en disco privado (S-L1). Si el pedido falla, se borra: no quedan archivos huérfanos.
        $captureDisk = $limits['payment_capture_disk'];
        $paymentCapturePath = $paymentCapture?->store('payments', $captureDisk);

        try {
            $sale = DB::transaction(fn () => $this->placeOrder($validated, $requested, $articles, $paymentCapturePath, $clientIp));
        } catch (Throwable $exception) {
            if ($paymentCapturePath !== null) {
                Storage::disk($captureDisk)->delete($paymentCapturePath);
            }

            throw $exception;
        }

        $this->notifyBranchStaff($sale);

        return $sale;
    }

    /**
     * Crea el pedido dentro de la transacción: precios desde la base de datos, stock bloqueado por fila.
     *
     * @param  array<string, mixed>  $validated
     * @param  Collection<string, array{product_id: int, presentation_id: int|null, quantity: int}>  $requested
     * @param  Collection<int|string, int>  $articles  product_id => artículos pedidos (un paquete cuenta 1)
     */
    private function placeOrder(array $validated, Collection $requested, Collection $articles, ?string $paymentCapturePath, ?string $clientIp): Sale
    {
        // Artículos apartados por esta IP en pedidos pendientes (M1); un paquete cuenta como uno.
        $ipPending = (int) SaleDetail::query()
            ->whereIn('id_sales', Sale::query()->where('status', 'pending_activation')->where('client_ip', $clientIp)->select('id'))
            ->sum(DB::raw('CASE WHEN presentation_units > 1 THEN quantity / presentation_units ELSE quantity END'));

        if ($ipPending + $articles->sum() > config('storefront.max_pending_units_per_ip')) {
            throw new ConflictHttpException('Tienes muchos pedidos pendientes de confirmar. Espera a que la tienda los revise o acércate al local.');
        }

        $products = Products::query()->whereIn('id', $articles->keys())->get()->keyBy('id');

        // El paquete tiene que ser de ese producto: precio y unidades salen de aquí, no del navegador.
        $presentations = ProductBarcode::query()
            ->whereIn('id', $requested->pluck('presentation_id')->filter()->unique())
            ->where('units_per_pack', '>', 1)
            ->get()->keyBy('id');

        // Stock en unidades por producto: un six pack aparta 6.
        $quantities = [];
        foreach ($requested as $item) {
            $presentation = $item['presentation_id'] !== null ? $presentations->get($item['presentation_id']) : null;
            if ($item['presentation_id'] !== null && ($presentation === null || $presentation->product_id !== $item['product_id'])) {
                throw ValidationException::withMessages([
                    'items' => ['Uno de los paquetes del carrito ya no se vende. Actualiza tu carrito.'],
                ]);
            }
            $quantities[$item['product_id']] = ($quantities[$item['product_id']] ?? 0) + $item['quantity'] * ($presentation?->units_per_pack ?? 1);
        }
        $quantities = collect($quantities);

        // Bebidas alcohólicas: mayoría de edad confirmada, horario del distrito y ley seca (docs/04 §12).
        if ($products->contains(fn (Products $product): bool => (bool) $product->is_alcoholic)) {
            if (! ($validated['adult_confirmed'] ?? false)) {
                throw ValidationException::withMessages([
                    'adult_confirmed' => ['Tu pedido tiene bebidas alcohólicas: confirma que eres mayor de 18 años.'],
                ]);
            }
            AlcoholRules::current()->ensureCanSell($products);
        }
        $branch = $this->resolveBranch($validated, $quantities->keys()->map(fn ($id) => (int) $id)->all());

        // Saldos de la sucursal bloqueados (en orden de producto: sin deadlocks entre pedidos y cajas).
        // Dos pedidos simultáneos ven los saldos y las reservas en orden, no a la vez.
        $stock = $this->ledger->lockBalances($branch->id, $quantities->keys()->map(fn ($id) => (int) $id)->all());

        // Unidades ya apartadas por otros pedidos online pendientes de esta sucursal.
        // Parte de los pedidos pendientes (índice parcial sales_pending_idx), no del historial completo
        // de cada producto: un producto popular tiene cientos de miles de líneas vendidas.
        $pendingReserved = SaleDetail::query()
            ->whereIn('sale_details.id_sales', Sale::query()->where('status', 'pending_activation')->where('branch_id', $branch->id)->select('id'))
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

            if ($stock[$productId] < $quantity) {
                throw new ConflictHttpException("No hay stock suficiente de «{$product->name}».");
            }

            // Tope de reserva online: la tienda física conserva su parte del inventario (A1).
            $reserved = (int) ($pendingReserved[$productId] ?? 0);
            $reservable = max((int) floor(($stock[$productId] + $reserved) * $maxShare), 1);
            if ($reserved + $quantity > $reservable) {
                throw new ConflictHttpException("Por ahora no podemos apartar más unidades de «{$product->name}» en pedidos online. Inténtalo más tarde o acércate a la tienda.");
            }
        }

        // Una línea por presentación pedida; quantity en unidades (stock, anulaciones y reportes).
        foreach ($requested as $item) {
            $product = $products->get($item['product_id']);
            $presentation = $item['presentation_id'] !== null ? $presentations->get($item['presentation_id']) : null;
            if ($presentation === null) {
                $unitPrice = Pricing::finalUnitPrice($product);
                $subTotal = round($unitPrice * $item['quantity'], 2);
                $lines[] = [
                    'product' => $product,
                    'quantity' => $item['quantity'],
                    'discount' => round((float) $product->unit_price - $unitPrice, 2),
                    'sub_total' => $subTotal,
                ];
            } else {
                $units = $item['quantity'] * $presentation->units_per_pack;
                $subTotal = round(Pricing::presentationPrice($product, $presentation) * $item['quantity'], 2);
                $lines[] = [
                    'product' => $product,
                    'presentation' => $presentation,
                    'quantity' => $units,
                    // Descuento por unidad frente al precio de lista (promoción o precio del paquete).
                    'discount' => max(0.0, round((float) $product->unit_price - $subTotal / $units, 2)),
                    'sub_total' => $subTotal,
                ];
            }
            $total += $subTotal;
        }

        $deliveryType = $validated['delivery_type'] ?? 'store';
        $deliveryDistance = $deliveryType === 'delivery'
            ? $this->deliveryDistanceKm($branch, $validated)
            : null;
        $deliveryFee = $deliveryDistance === null
            ? 0.0
            : round(config('storefront.delivery.base_fee') + $deliveryDistance * config('storefront.delivery.fee_per_km'), 2);

        $contact = $validated['customer'] ?? null;

        $sale = Sale::create([
            'branch_id' => $branch->id,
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
            // Enlace de seguimiento sin cuenta (/pedido/{token}).
            'tracking_token' => Str::random(40),
            'customer_lat' => $deliveryType === 'delivery' ? ($validated['customer_lat'] ?? null) : null,
            'customer_lng' => $deliveryType === 'delivery' ? ($validated['customer_lng'] ?? null) : null,
        ]);

        SaleDetail::insertLines($sale, $lines);
        $this->ledger->moveMany(
            $branch->id,
            $quantities->map(fn (int $units): int => -$units)->all(),
            StockMovement::ONLINE_ORDER,
            $sale,
        );

        return $sale->load('saleDetails.product:id,name');
    }

    /**
     * Sucursal del pedido (ADR-010: el catálogo es compartido y el stock es de cada sucursal). La que eligió
     * el cliente, si está activa; si no eligió, la única sucursal activa que maneja todos los productos del
     * carrito. Con varias posibles, el cliente debe elegir.
     *
     * @param  array<string, mixed>  $validated
     * @param  list<int>  $productIds
     */
    private function resolveBranch(array $validated, array $productIds): Branch
    {
        $candidates = Branch::query()
            ->where('state', 'active')
            ->when(isset($validated['branch_id']), fn ($q) => $q->whereKey($validated['branch_id']))
            ->whereHas('inventoryStocks', fn ($q) => $q->whereIn('product_id', $productIds), '=', count($productIds))
            ->orderBy('id')
            ->get();

        if ($candidates->count() === 1) {
            return $candidates->first();
        }

        throw ValidationException::withMessages([
            'branch_id' => [$candidates->isEmpty()
                ? 'Algunos productos del carrito no se venden en la tienda elegida. Actualiza tu carrito.'
                : 'Elige la tienda donde quieres recibir o recoger tu pedido.'],
        ]);
    }

    /**
     * Distancia de delivery en km. Con ubicación de la sucursal y del cliente la calcula el servidor
     * (la del navegador se ignora); si falta alguna, se usa la indicada, ya acotada por la validación.
     *
     * @param  array<string, mixed>  $validated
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

    private function systemCashier(): User
    {
        $user = User::query()->where('email', 'systemcashier@minimarket.local')->first();
        if (! $user) {
            throw ValidationException::withMessages([
                'system' => ['La tienda online no está configurada (falta su usuario técnico). Comunícate con Hyper.'],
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
     *
     * @param  array<string, mixed>|null  $contact
     */
    private function resolveCustomer(?array $contact): Customer
    {
        $guest = Customer::query()->where('email', Customer::GUEST_EMAIL)->first()
            ?? throw ValidationException::withMessages(['system' => ['Falta el cliente invitado. Ejecuta los seeders.']]);

        // Sin documento: el pedido va al invitado y el contacto (nombre, celular, correo) queda en el pedido.
        // Con RUC (factura) tampoco se crea ficha: la ficha de cliente es por DNI; el RUC queda en el pedido.
        if ($contact === null || preg_match('/^\d{8}$/', (string) ($contact['dni'] ?? '')) !== 1) {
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
