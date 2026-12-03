<?php

namespace App\Catalog;

use App\Support\Barcode;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Catálogo colaborativo por EAN (docs/04 §8). Cada minimarket aporta el nombre con el que registró un
 * código comercial; un nombre se sugiere a otros solo cuando lo usan al menos MIN_STORES minimarkets
 * (un error de tipeo o un nombre raro de una sola tienda nunca se propaga).
 */
final class CatalogContributions
{
    public const MIN_STORES = 2;

    public function __construct(private readonly TenantContext $tenants) {}

    public function record(string $code, string $name): void
    {
        $ean = Barcode::normalize($code);
        $tenantId = $this->tenants->id();
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        if ($tenantId === null || $name === '' || ! self::isGtin($ean)) {
            return;
        }

        DB::statement(<<<'SQL'
            INSERT INTO global_product_contributions (ean, tenant_id, name, name_key, created_at, updated_at)
            VALUES (?, ?, ?, ?, now(), now())
            ON CONFLICT (ean, tenant_id) DO UPDATE SET name = EXCLUDED.name, name_key = EXCLUDED.name_key, updated_at = now()
            SQL, [$ean, $tenantId, mb_substr($name, 0, 255), mb_substr(mb_strtoupper($name), 0, 255)]);
    }

    /** El nombre en el que más minimarkets coinciden (mínimo MIN_STORES), o null. */
    public function consensus(string $ean): ?string
    {
        $row = DB::table('global_product_contributions')
            ->where('ean', $ean)
            ->groupBy('name_key')
            ->havingRaw('count(*) >= ?', [self::MIN_STORES])
            ->orderByRaw('count(*) DESC, max(updated_at) DESC')
            ->selectRaw('min(name) AS name')
            ->first();

        return $row?->name;
    }

    public static function isGtin(string $code): bool
    {
        return ctype_digit($code) && in_array(strlen($code), Barcode::GTIN_LENGTHS, true) && Barcode::hasValidCheckDigit($code);
    }
}
