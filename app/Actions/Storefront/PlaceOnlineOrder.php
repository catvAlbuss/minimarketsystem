<?php

namespace App\Actions\Storefront;

use App\Inventory\StockLedger;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Products;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Models\StockMovement;
use App\Models\User;
use App\Notifications\StorefrontSalePending;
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
        $paymentCapturePath = $paymentCapture?->store('payments', $captureDisk);

        try {
            $sale = DB::transaction(fn () => $this->placeOrder($validated, $quantities, $paymentCapturePath, $clientIp));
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
     * @param  Collection<int|string, int>  $quantities  product_id => cantidad total
     */
    private function placeOrder(array $validated, Collection $quantities, ?string $paymentCapturePath, ?string $clientIp): Sale
    {
        // Unidades apartadas por esta IP en pedidos pendientes (M1).
        $ipPending = (int) SaleDetail::query()
            ->whereIn('id_sales', Sale::query()->where('status', 'pending_activation')->where('client_ip', $clientIp)->select('id'))
            ->sum('quantity');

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
        // Parte de los pedidos pendientes (índice parcial sales_pending_idx), no del historial completo
        // de cada producto: un producto popular tiene cientos de miles de líneas vendidas.
        $pendingReserved = SaleDetail::query()
            ->whereIn('sale_details.id_sales', Sale::query()->where('status', 'pending_activation')->select('id'))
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

            $this->ledger->move($line['product'], -$line['quantity'], StockMovement::ONLINE_ORDER, $sale);
        }

        return $sale->load('saleDetails.product:id,name');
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
