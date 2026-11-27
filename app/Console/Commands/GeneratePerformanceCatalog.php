<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Catálogo sintético para medir rendimiento (Fase 2.4, docs/08-rendimiento.md): la caja, el inventario
 * y la tienda deben responder igual con 5 000, 50 000 o 200 000 productos que con 10.
 *
 * Inserta por lotes, sin Eloquent: el producto en el catálogo, su stock en la sucursal y el saldo
 * inicial en el kardex, para que inventory_stocks siga cuadrando con stock_movements. Solo en local y testing.
 */
#[Signature('catalog:generate {tenant : Subdominio (slug) del minimarket} {--products=5000 : Cantidad de productos} {--branch= : Id de la sucursal (por defecto, la primera)}')]
#[Description('Genera un catálogo grande de prueba para medir el rendimiento (solo local/testing)')]
class GeneratePerformanceCatalog extends Command
{
    public const CODE_PREFIX = 'PERF-';

    private const CHUNK = 1000;

    private const CATEGORIES = ['Abarrotes', 'Bebidas', 'Lácteos', 'Limpieza', 'Cuidado personal', 'Snacks', 'Conservas', 'Panadería', 'Congelados', 'Mascotas'];

    private const ITEMS = ['Arroz', 'Azúcar', 'Aceite', 'Fideos', 'Leche', 'Yogur', 'Gaseosa', 'Agua', 'Galletas', 'Detergente', 'Jabón', 'Champú', 'Atún', 'Café', 'Té', 'Harina', 'Mantequilla', 'Queso', 'Papel higiénico', 'Lejía'];

    private const BRANDS = ['Andina', 'del Valle', 'Costeña', 'Amazónica', 'Norteña', 'Selecta', 'Económica', 'Premium', 'Familiar', 'Clásica'];

    private const SIZES = ['250 g', '500 g', '1 kg', '5 kg', '500 ml', '1 L', '1.5 L', '3 L', 'x6', 'x12'];

    public function handle(TenantContext $context): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('catalog:generate solo se ejecuta en local o testing.');

            return self::FAILURE;
        }

        $tenant = Tenant::query()->where('slug', $this->argument('tenant'))->first();
        if ($tenant === null) {
            $this->error("No existe el minimarket «{$this->argument('tenant')}».");

            return self::FAILURE;
        }

        $total = max(1, (int) $this->option('products'));

        return $context->run($tenant, function () use ($total): int {
            $branch = $this->option('branch')
                ? Branch::query()->find($this->option('branch'))
                : Branch::query()->orderBy('id')->first();

            if ($branch === null) {
                $this->error('El minimarket no tiene sucursales.');

                return self::FAILURE;
            }

            $categoryIds = collect(self::CATEGORIES)->map(fn (string $name) => Category::query()->firstOrCreate(
                ['name' => "{$name} (rendimiento)"],
                ['description' => 'Catálogo sintético de rendimiento'],
            )->id)->all();

            $start = (int) DB::table('products')->where('code', 'like', self::CODE_PREFIX.'%')->count();
            $bar = $this->output->createProgressBar($total);

            for ($offset = 0; $offset < $total; $offset += self::CHUNK) {
                DB::transaction(function () use ($start, $offset, $total, $categoryIds, $branch) {
                    $numbers = range($start + $offset + 1, $start + min($offset + self::CHUNK, $total));
                    DB::table('products')->insert(array_map(fn (int $n) => $this->productRow($n, $categoryIds), $numbers));

                    // Stock de la sucursal y su saldo inicial en el kardex (ADR-010).
                    $codes = array_map(fn (int $n) => self::CODE_PREFIX.str_pad((string) $n, 7, '0', STR_PAD_LEFT), $numbers);
                    $stockOf = 'CASE WHEN substring(code from 6)::int % 7 = 0 THEN 0 ELSE 10 + substring(code from 6)::int % 90 END';
                    DB::table('inventory_stocks')->insertUsing(
                        ['branch_id', 'product_id', 'quantity', 'created_at', 'updated_at'],
                        DB::table('products')->whereIn('code', $codes)->selectRaw("?, id, {$stockOf}, now(), now()", [$branch->id]),
                    );
                    DB::table('stock_movements')->insertUsing(
                        ['branch_id', 'product_id', 'type', 'quantity', 'balance_after', 'reason'],
                        DB::table('inventory_stocks')->where('branch_id', $branch->id)
                            ->whereIn('product_id', DB::table('products')->whereIn('code', $codes)->select('id'))
                            ->selectRaw("branch_id, product_id, 'initial', quantity, quantity, 'Catálogo de rendimiento'"),
                    );
                });
                $bar->advance(min(self::CHUNK, $total - $offset));
            }

            $bar->finish();
            $this->newLine();
            DB::statement('ANALYZE products');
            $this->info("Productos generados: {$total}.");

            return self::SUCCESS;
        });
    }

    /**
     * @param  list<int>  $categoryIds
     * @return array<string, mixed>
     */
    private function productRow(int $number, array $categoryIds): array
    {
        $item = self::ITEMS[$number % count(self::ITEMS)];
        $brand = self::BRANDS[intdiv($number, count(self::ITEMS)) % count(self::BRANDS)];
        $size = self::SIZES[intdiv($number, count(self::ITEMS) * count(self::BRANDS)) % count(self::SIZES)];
        $price = round(1 + ($number * 37 % 9900) / 100, 2);

        return [
            'id_categories' => $categoryIds[$number % count($categoryIds)],
            'code' => self::CODE_PREFIX.str_pad((string) $number, 7, '0', STR_PAD_LEFT),
            'name' => "{$item} {$brand} {$size} #{$number}",
            'description' => "{$item} marca {$brand}, presentación de {$size}",
            'unit_price' => $price,
            'higher_price' => round($price * 0.9, 2),
            'expiration_date' => now()->addDays(30 + $number % 700)->toDateString(),
            'promotion_discount' => $number % 11 === 0 ? 10 : 0,
            'state' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}
