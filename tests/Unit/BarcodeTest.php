<?php

use App\Support\Barcode;

test('valida el dígito verificador GS1 de los códigos comerciales', function (string $code, bool $valid) {
    expect(Barcode::isValid($code))->toBe($valid);
})->with([
    'EAN-13 válido' => ['4006381333931', true],
    'EAN-13 con un dígito cambiado' => ['4006381333932', false],
    'EAN-8 válido' => ['73513537', true],
    'UPC-A válido' => ['036000291452', true],
    'código interno alfanumérico' => ['PAN-FRANCES', true],
    'muy corto' => ['AB', false],
    'con espacios internos' => ['ABC 123', false],
]);
