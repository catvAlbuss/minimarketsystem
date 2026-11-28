<?php

namespace App\Documents;

/**
 * RUC peruano: 11 dígitos, prefijo de tipo de contribuyente (10 persona, 15/17 no domiciliado o
 * especial, 20 empresa) y dígito verificador módulo 11. Se valida antes de consultar: un número mal
 * escrito no gasta una consulta ni llega a SUNAT en una factura.
 */
final class Ruc
{
    private const WEIGHTS = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];

    public static function isValid(string $ruc): bool
    {
        if (preg_match('/^(10|15|17|20)\d{9}$/', $ruc) !== 1) {
            return false;
        }

        $sum = 0;
        foreach (self::WEIGHTS as $position => $weight) {
            $sum += (int) $ruc[$position] * $weight;
        }

        $digit = 11 - ($sum % 11);

        return match ($digit) {
            10 => 0,
            11 => 1,
            default => $digit,
        } === (int) $ruc[10];
    }
}
