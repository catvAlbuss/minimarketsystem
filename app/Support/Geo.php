<?php

namespace App\Support;

/**
 * Cálculos geográficos simples, sin dependencias (suficiente para distancias urbanas de delivery).
 */
final class Geo
{
    private const EARTH_RADIUS_KM = 6371.0;

    /** Distancia en línea recta (fórmula de Haversine), en km. */
    public static function straightLineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return self::EARTH_RADIUS_KM * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * Distancia estimada por calles: la línea recta subestima el recorrido real, así que se multiplica
     * por un factor (config storefront.delivery.road_factor, ~1.3 en zonas urbanas).
     */
    public static function deliveryKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        return round(self::straightLineKm($lat1, $lng1, $lat2, $lng2) * config('storefront.delivery.road_factor'), 2);
    }
}
