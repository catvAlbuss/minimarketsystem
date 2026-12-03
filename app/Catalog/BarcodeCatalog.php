<?php

namespace App\Catalog;

use App\Models\GlobalProduct;
use App\Support\Barcode;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sugerencia de nombre, marca e imagen para un código de barras nuevo (docs/04 §4): primero el catálogo
 * global ya consultado, luego Open Food Facts (gratuito, sin clave, muchos productos peruanos). Cada EAN se
 * consulta una sola vez para todos los minimarkets; un "no lo tiene" se reintenta a los 30 días.
 *
 * Nunca bloquea el registro: si Open Food Facts no responde en 3 s, el producto se escribe a mano.
 */
final class BarcodeCatalog
{
    private const RETRY_MISSING_DAYS = 30;

    public function __construct(private readonly CatalogContributions $contributions) {}

    /**
     * Primero Open Food Facts (con marca y foto); si no lo tiene, el nombre en el que coinciden los
     * minimarkets de Hyper (catálogo colaborativo).
     *
     * @return array{name: string, brand: ?string, quantity: ?string, image_url: ?string, source: string}|null
     */
    public function suggest(string $code): ?array
    {
        $ean = Barcode::normalize($code);
        if (! CatalogContributions::isGtin($ean)) {
            return null;
        }

        $fromOpenFoodFacts = $this->openFoodFacts($ean);
        if ($fromOpenFoodFacts !== null) {
            return $fromOpenFoodFacts;
        }

        $shared = $this->contributions->consensus($ean);

        return $shared === null ? null : ['name' => $shared, 'brand' => null, 'quantity' => null, 'image_url' => null, 'source' => 'hyper'];
    }

    /** @return array{name: string, brand: ?string, quantity: ?string, image_url: ?string, source: string}|null */
    private function openFoodFacts(string $ean): ?array
    {
        $known = GlobalProduct::query()->find($ean);
        if ($known !== null && ($known->name !== null || $known->fetched_at->gt(now()->subDays(self::RETRY_MISSING_DAYS)))) {
            return $this->toSuggestion($known);
        }

        $fetched = $this->fetch($ean);
        if ($fetched === false) {
            return $known !== null ? $this->toSuggestion($known) : null;
        }

        $product = GlobalProduct::query()->updateOrCreate(['ean' => $ean], [...$fetched, 'source' => 'openfoodfacts', 'fetched_at' => now()]);

        return $this->toSuggestion($product);
    }

    /** @return array{name: ?string, brand: ?string, quantity: ?string, image_url: ?string}|false false = no respondió */
    private function fetch(string $ean): array|false
    {
        try {
            $response = Http::timeout(3)->connectTimeout(2)
                ->withUserAgent('HyperMiniMarket/1.0 (inventario de minimarkets)')
                ->get(rtrim((string) config('services.openfoodfacts.base_url'), '/')."/api/v2/product/{$ean}.json", [
                    'fields' => 'product_name_es,product_name,generic_name_es,brands,quantity,image_front_small_url',
                ]);
        } catch (Throwable $exception) {
            Log::warning('Open Food Facts no respondió', ['ean' => $ean, 'error' => $exception->getMessage()]);

            return false;
        }

        if ($response->status() === 404 || ($response->ok() && (int) $response->json('status') === 0)) {
            return ['name' => null, 'brand' => null, 'quantity' => null, 'image_url' => null];
        }
        if (! $response->ok()) {
            return false;
        }

        $data = (array) $response->json('product', []);
        $name = $this->clean($data['product_name_es'] ?? null) ?? $this->clean($data['product_name'] ?? null) ?? $this->clean($data['generic_name_es'] ?? null);
        $brand = $this->clean(explode(',', (string) ($data['brands'] ?? ''))[0]);
        $image = $this->clean($data['image_front_small_url'] ?? null);

        return [
            'name' => $name !== null ? mb_substr($name, 0, 255) : null,
            'brand' => $brand !== null ? mb_substr($brand, 0, 255) : null,
            'quantity' => ($quantity = $this->clean($data['quantity'] ?? null)) !== null ? mb_substr($quantity, 0, 60) : null,
            'image_url' => $image !== null && str_starts_with($image, 'https://') ? mb_substr($image, 0, 500) : null,
        ];
    }

    /** @return array{name: string, brand: ?string, quantity: ?string, image_url: ?string, source: string}|null */
    private function toSuggestion(GlobalProduct $product): ?array
    {
        if ($product->name === null) {
            return null;
        }

        // «Inca Kola 500 ml»: la presentación ayuda a distinguir tamaños del mismo producto.
        $name = $product->name;
        if ($product->quantity !== null && ! str_contains(mb_strtolower($name), mb_strtolower($product->quantity))) {
            $name .= ' '.$product->quantity;
        }

        return ['name' => mb_substr($name, 0, 255), 'brand' => $product->brand, 'quantity' => $product->quantity, 'image_url' => $product->image_url, 'source' => 'openfoodfacts'];
    }

    private function clean(mixed $value): ?string
    {
        $value = is_string($value) ? trim(preg_replace('/\s+/u', ' ', $value) ?? '') : '';

        return $value === '' ? null : $value;
    }
}
