<?php

namespace App\Support;

use App\Models\Products;

/**
 * Política de precios única para la tienda física (POS) y la online (decisión del 2026-11-27):
 *
 * - El precio al público INCLUYE IGV (como exige la norma peruana para precios al consumidor).
 * - La promoción del producto (promotion_discount, %) se aplica igual en caja y online.
 * - El IGV no se suma encima: se desglosa del total (base imponible = total / 1.18).
 */
final class Pricing
{
    public const IGV_RATE = 0.18;

    /** Precio final por unidad, IGV incluido y con la promoción aplicada. */
    public static function finalUnitPrice(Products $product): float
    {
        $discount = min(max((int) $product->promotion_discount, 0), 100);

        return round((float) $product->unit_price * (1 - $discount / 100), 2);
    }

    /**
     * Desglose de un total con IGV incluido.
     *
     * @return array{base: float, igv: float}
     */
    public static function breakdown(float $totalWithIgv): array
    {
        $base = round($totalWithIgv / (1 + self::IGV_RATE), 2);

        return ['base' => $base, 'igv' => round($totalWithIgv - $base, 2)];
    }
}
