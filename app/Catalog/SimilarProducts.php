<?php

namespace App\Catalog;

use App\Models\Products;
use Illuminate\Support\Collection;

/**
 * Productos parecidos a un código nuevo (docs/04 §10), para preguntar «¿Es otro sabor de…?» con la
 * respuesta probable ya puesta. Se compara el nombre sugerido (Open Food Facts o catálogo de Hyper) con
 * los nombres del catálogo, palabra por palabra y sin tildes; sin nombre sugerido, se ofrece el último
 * producto registrado (lo normal es escanear los sabores uno tras otro).
 */
final class SimilarProducts
{
    public const LIMIT = 3;

    /** Palabras que no distinguen un producto de otro. */
    private const IGNORED = ['de', 'del', 'la', 'el', 'los', 'las', 'con', 'sin', 'y', 'en', 'x', 'para', 'sabor', 'pack', 'unid', 'und'];

    /**
     * @return Collection<int, array{id: int, code: string, name: string, unit_price: float, id_categories: int|null, cost_price: float|null, tax_affectation: string|null, unit_code: string|null, extra_codes: int}>
     */
    public function for(?string $suggestedName): Collection
    {
        $words = $this->keywords((string) $suggestedName);
        $columns = ['id', 'code', 'name', 'unit_price', 'id_categories', 'cost_price', 'tax_affectation', 'unit_code'];

        if ($words === []) {
            $recent = Products::query()->where('state', 'active')->latest('id')->withCount('barcodes')->limit(1)->get($columns);

            return $recent->map(fn (Products $product): array => $this->present($product));
        }

        $candidates = Products::query()
            ->where(function ($query) use ($words) {
                foreach ($words as $word) {
                    $query->orWhereRaw('app_unaccent(name) ILIKE app_unaccent(?)', ['%'.addcslashes($word, '\\%_').'%']);
                }
            })
            ->withCount('barcodes')
            ->limit(50)
            ->get($columns);

        // Con 1 o 2 palabras útiles basta una coincidencia; con más, al menos dos (marca + tipo).
        $needed = count($words) <= 2 ? 1 : 2;

        return $candidates
            ->map(fn (Products $product): array => ['product' => $product, 'score' => $this->score($words, $product->name)])
            ->filter(fn (array $match): bool => $match['score'] >= $needed)
            ->sortByDesc('score')
            ->take(self::LIMIT)
            ->map(fn (array $match): array => $this->present($match['product']))
            ->values();
    }

    /** @return list<string> */
    private function keywords(string $name): array
    {
        $plain = mb_strtolower($this->unaccent($name));
        $words = preg_split('/[^a-z0-9ñ]+/u', $plain, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_filter(
            $words,
            fn (string $word): bool => mb_strlen($word) >= 3 && ! ctype_digit($word) && ! in_array($word, self::IGNORED, true)
                && ! preg_match('/^\d+(g|gr|kg|ml|l|lt|cc|oz)$/', $word),
        )));
    }

    /** @param list<string> $words */
    private function score(array $words, string $name): int
    {
        $plain = mb_strtolower($this->unaccent($name));

        return count(array_filter($words, fn (string $word): bool => str_contains($plain, $word)));
    }

    private function unaccent(string $text): string
    {
        return strtr($text, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U']);
    }

    /** @return array{id: int, code: string, name: string, unit_price: float, id_categories: int|null, cost_price: float|null, tax_affectation: string|null, unit_code: string|null, extra_codes: int} */
    private function present(Products $product): array
    {
        return [
            'id' => $product->id,
            'code' => (string) $product->code,
            'name' => (string) $product->name,
            'unit_price' => (float) $product->unit_price,
            'id_categories' => $product->id_categories,
            // Para «Otro tamaño»: se copian categoría, costo y datos de facturación.
            'cost_price' => $product->cost_price === null ? null : (float) $product->cost_price,
            'tax_affectation' => $product->tax_affectation,
            'unit_code' => $product->unit_code,
            'extra_codes' => (int) $product->barcodes_count,
        ];
    }
}
