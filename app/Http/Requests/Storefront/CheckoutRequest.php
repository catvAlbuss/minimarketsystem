<?php

namespace App\Http\Requests\Storefront;

use App\Billing\Entitlements;
use App\Documents\DocumentLookup;
use App\Documents\Ruc;
use App\Rules\Turnstile;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Checkout público de la tienda online (API anónima).
 *
 * Antes de validar: decodifica los campos JSON del multipart y comprueba las funciones del plan
 * (sin tienda online → 404; delivery sin la función → 422), en ese orden, como hacía el controlador.
 */
final class CheckoutRequest extends FormRequest
{
    /** El storefront envía multipart/form-data (por la captura de pago) con estos campos como JSON. */
    private const JSON_FIELDS = ['items', 'customer'];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->decodeJsonFields(self::JSON_FIELDS);

        // Funciones del plan: tienda online y delivery.
        $entitlements = app(Entitlements::class);
        abort_unless($entitlements->hasFeature('storefront'), 404, 'Esta tienda aún no vende online.');
        if ($this->input('delivery_type') === 'delivery' && ! $entitlements->hasFeature('delivery')) {
            throw ValidationException::withMessages(['delivery_type' => ['Esta tienda no ofrece delivery. Elige recojo en tienda.']]);
        }
    }

    /**
     * customer.id ya no se acepta: un anónimo cargaba pedidos en el historial de otro cliente (S-M1).
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $limits = config('storefront');
        $delivery = $limits['delivery'];

        return [
            'items' => ['required', 'array', 'min:1', 'max:'.$limits['max_lines_per_order']],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.$limits['max_quantity_per_product']],
            // Por paquete (six pack, paquete x20): quantity son paquetes; precio y unidades los pone el servidor.
            'items.*.presentation_id' => ['nullable', 'integer'],
            // Bebidas alcohólicas en el carrito: el cliente confirma que es mayor de edad (docs/04 §12).
            'adult_confirmed' => ['nullable', 'boolean'],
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
                Rule::requiredIf(fn () => $this->input('delivery_type') === 'delivery' && ! $this->filled('customer_lat')),
                'numeric',
                'min:'.$delivery['min_km'],
                'max:'.$delivery['max_km'],
            ],
            'operation_number' => ['nullable', 'string', 'max:50'],
            // Pago en línea (docs/14): token de Culqi Checkout (tarjeta o Yape); nunca datos de tarjeta.
            'payment_token' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9_]+$/'],
            'payer_email' => ['required_with:payment_token', 'nullable', 'email', 'max:120'],
            'payment_capture' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.$limits['payment_capture_max_kb']],
            // CAPTCHA (S-H12): frena scripts que cambian de IP para esquivar el límite.
            'captcha_token' => [Rule::requiredIf(Turnstile::enabled()), new Turnstile],
            // Datos de contacto obligatorios (como las grandes cadenas): sin ellos la tienda no sabe a quién
            // entregar ni cómo avisar. El DNI es opcional salvo factura (RUC); el correo, recomendado.
            'customer' => ['required', 'array'],
            'customer.name' => ['required', 'string', 'max:100'],
            'customer.last_name' => ['required', 'string', 'max:100'],
            'customer.phone' => ['required', 'regex:/^9\d{8}$/'],
            'customer.dni' => ['nullable', Rule::requiredIf(fn () => $this->input('voucher') === 'invoice'), $this->input('voucher') === 'invoice' ? 'regex:/^(10|15|17|20)\d{9}$/' : 'regex:/^\d{8}$/', $this->invoiceRuc(...)],
            'customer.email' => ['nullable', 'email', 'max:255'],
            'customer.address' => ['nullable', 'required_if:delivery_type,delivery', 'string', 'max:255'],
        ];
    }

    /**
     * Factura: el RUC debe ser válido (dígito verificador) y, si el padrón de SUNAT está cargado, existir y
     * no estar de baja. Así la tienda no recibe un pedido cuya factura SUNAT va a rechazar.
     */
    private function invoiceRuc(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->input('voucher') !== 'invoice' || ! is_string($value) || preg_match('/^\d{11}$/', $value) !== 1) {
            return;
        }

        if (! Ruc::isValid($value)) {
            $fail('Ese RUC no es válido: revisa los 11 dígitos.');

            return;
        }

        $lookup = app(DocumentLookup::class);
        if (! $lookup->padronLoaded()) {
            return;
        }

        $company = $lookup->fromPadron($value);
        if ($company === null) {
            $fail('No encontramos ese RUC en SUNAT. Revisa el número.');
        } elseif ($company->status !== 'ACTIVO') {
            $fail("Ese RUC figura en SUNAT como «{$company->status}»: no se le puede emitir factura. Elige boleta.");
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'delivery_distance.required' => 'Comparte tu ubicación o indica la distancia aproximada para el delivery.',
            'delivery_distance.min' => 'La distancia mínima para delivery es de :min km.',
            'delivery_distance.max' => 'Solo hacemos delivery hasta :max km.',
            'customer.address.required_if' => 'Indica la dirección de entrega.',
            'customer.required' => 'Déjanos tu nombre y tu celular para avisarte de tu pedido.',
            'customer.name.required' => 'Escribe tu nombre.',
            'customer.last_name.required' => 'Escribe tu apellido.',
            'customer.phone.required' => 'Escribe tu celular: ahí te avisamos de tu pedido.',
            'customer.phone.regex' => 'El celular tiene 9 dígitos y empieza con 9.',
            'customer.dni.required' => 'Para factura escribe el RUC de la empresa.',
            'customer.dni.regex' => $this->input('voucher') === 'invoice' ? 'El RUC tiene 11 dígitos (empieza con 10, 15, 17 o 20).' : 'El DNI tiene 8 dígitos.',
        ];
    }

    /**
     * @param  list<string>  $fields
     */
    private function decodeJsonFields(array $fields): void
    {
        foreach ($fields as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $decoded = json_decode($value, true);
                $this->merge([$field => is_array($decoded) ? $decoded : null]);
            }
        }
    }
}
