<?php

/*
 * APP_LOCALE=es: si una regla de validación no tiene traducción, el usuario ve la clave cruda
 * ("validation.max.numeric"), como ocurrió al cambiar el idioma sin archivos lang/es.
 */

function translationKeys(array $lines, string $prefix = ''): array
{
    $keys = [];
    foreach ($lines as $key => $value) {
        if (in_array($key, ['custom', 'attributes'], true) && $prefix === '') {
            continue;
        }
        $keys = [...$keys, ...(is_array($value) ? translationKeys($value, "{$prefix}{$key}.") : ["{$prefix}{$key}"])];
    }

    return $keys;
}

test('cada archivo de traducción en inglés tiene su equivalente completo en español', function (string $file) {
    $english = translationKeys(require dirname(__DIR__, 2)."/lang/en/{$file}.php");
    $spanish = translationKeys(require dirname(__DIR__, 2)."/lang/es/{$file}.php");

    expect(array_values(array_diff($english, $spanish)))->toBe([]);
})->with(['validation', 'auth', 'passwords', 'pagination']);
