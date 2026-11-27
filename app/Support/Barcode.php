<?php

namespace App\Support;

/**
 * Validación de códigos de barras (docs/04 §4). Los códigos comerciales numéricos (EAN-8, UPC-A,
 * EAN-13, GTIN-14) deben tener su dígito verificador correcto: un error de tipeo no puede terminar
 * asociado a otro producto. Los códigos internos (Code 128) son alfanuméricos y no llevan verificador.
 */
final class Barcode
{
    public const GTIN_LENGTHS = [8, 12, 13, 14];

    public static function normalize(string $code): string
    {
        return strtoupper(trim($code));
    }

    public static function isValid(string $code): bool
    {
        $code = self::normalize($code);

        if (ctype_digit($code) && in_array(strlen($code), self::GTIN_LENGTHS, true)) {
            return self::hasValidCheckDigit($code);
        }

        // Código interno: letras, números y guiones (Code 128), de 3 a 32 caracteres.
        return preg_match('/^[A-Z0-9][A-Z0-9-]{2,31}$/', $code) === 1;
    }

    /** Dígito verificador GS1 (módulo 10, pesos 3 y 1 desde la derecha). */
    public static function hasValidCheckDigit(string $digits): bool
    {
        $body = substr($digits, 0, -1);
        $sum = 0;
        foreach (array_reverse(str_split($body)) as $position => $digit) {
            $sum += (int) $digit * ($position % 2 === 0 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10 === (int) substr($digits, -1);
    }
}
