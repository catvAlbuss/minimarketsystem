<?php

namespace App\Concerns;

use App\Models\ProductBarcode;
use App\Models\Products;
use App\Support\Barcode;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Reglas comunes del alta y la edición de productos (antes duplicadas en ProductsController).
 */
trait ProductValidationRules
{
    use HasBranchScope;

    /** Sabores, packs y códigos de proveedor por producto. */
    public const MAX_EXTRA_BARCODES = 30;

    /**
     * Reglas de la ficha del producto; el código cambia entre alta y edición.
     *
     * @param  array<int, ValidationRule|object|string>  $codeRules
     * @return array<string, array<int, ValidationRule|object|string>>
     */
    protected function productRules(array $codeRules): array
    {
        return [
            // Categoría del catálogo del minimarket (compartida entre sucursales, ADR-010). Opcional: sin
            // ella el producto va a «General» (alta) o conserva la suya (edición).
            'id_categories' => ['nullable', Rule::exists('categories', 'id')],
            'code' => $codeRules,
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
            'image' => ['nullable', 'image', 'max:2048'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'higher_price' => ['required', 'numeric', 'min:0'],
            // Stock en la sucursal en la que se opera (la del usuario, o la elegida por un usuario global).
            'stock' => ['required', 'integer', 'min:0'],
            'branch_id' => ['nullable', 'integer'],
            // Saldo que el usuario vio al abrir la ficha: si cambió mientras editaba (una venta), no se
            // sobrescribe con un valor viejo (revisión de seguridad de Multisede, hallazgo medio).
            'expected_stock' => ['nullable', 'integer', 'min:0'],
            'expiration_date' => ['nullable', 'date'],
            'promotion_discount' => ['required', 'integer', 'min:0', 'max:100'],
            'state' => ['required', 'in:active,inactive'],
            // Costo (para ganancias) y datos para la facturación electrónica (catálogos 07 y 03 de SUNAT).
            'cost_price' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'tax_affectation' => ['nullable', 'in:10,20,30'],
            'unit_code' => ['nullable', 'in:NIU,KGM,LTR,ZZ'],
            'icbper' => ['nullable', 'boolean'],
            // Bebida alcohólica: mayoría de edad en la tienda online, horario y ley seca (docs/04 §12).
            'is_alcoholic' => ['nullable', 'boolean'],
            // Desde cuántas unidades se avisa que hay poco (Compras, Tablero, caja). Por defecto, 5.
            'low_stock_at' => ['nullable', 'integer', 'min:0', 'max:100000'],
            // Otros códigos: sabores que se cobran igual, el pack (x6, x12) o el del proveedor, docs/04 §10.
            'barcodes' => ['nullable', 'array', 'max:'.self::MAX_EXTRA_BARCODES],
            // Un sabor se reconoce por su código; un paquete armado en la tienda puede no tenerlo.
            'barcodes.*.barcode' => ['nullable', 'required_if:barcodes.*.units_per_pack,1', 'string', 'max:32', 'distinct', $this->barcodeRule()],
            'barcodes.*.units_per_pack' => ['required', 'integer', 'min:1', 'max:1000'],
            'barcodes.*.label' => ['nullable', 'string', 'max:40'],
            // Precio del paquete (six pack, caja). Vacío: unidades × precio unitario.
            'barcodes.*.price' => ['nullable', 'numeric', 'min:0.01', 'max:100000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'barcodes.*.barcode.required_if' => 'Escanea el código del sabor. Si es un paquete, pon en «Trae» cuántas unidades tiene.',
            'barcodes.*.price.min' => 'El precio del paquete debe ser mayor que 0.',
        ];
    }

    /** Sucursal del stock de la ficha: la del usuario, o la que eligió un usuario global. */
    public function stockBranchId(): int
    {
        return $this->operatingBranchId($this->input('branch_id'));
    }

    /**
     * Código de barras válido (dígito verificador GS1 en los numéricos) y libre en el minimarket: ni de
     * otro producto ni igual al código principal de otro producto.
     */
    protected function barcodeRule(): Closure
    {
        $productId = method_exists($this, 'product') && $this->route('product') !== null ? $this->product()->id : null;

        return function (string $attribute, mixed $value, Closure $fail) use ($productId): void {
            $code = Barcode::normalize((string) $value);
            if (! Barcode::isValid($code)) {
                $fail("El código «{$value}» no es válido: revisa los dígitos (EAN/UPC) o usa letras, números y guiones.");

                return;
            }

            $taken = ProductBarcode::query()->where('barcode', $code)->when($productId, fn ($q) => $q->where('product_id', '!=', $productId))->exists()
                || Products::withTrashed()->where('code', $code)->when($productId, fn ($q) => $q->whereKeyNot($productId))->exists();
            if ($taken) {
                $fail("El código «{$value}» ya pertenece a otro producto.");
            }
        };
    }
}
