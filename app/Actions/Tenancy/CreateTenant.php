<?php

namespace App\Actions\Tenancy;

use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Database\Seeders\SystemSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Da de alta un minimarket: tenant, dominios y sus datos de sistema (sucursal por defecto, usuario técnico
 * del storefront, cliente invitado), creados dentro de su propio contexto (RLS).
 */
final class CreateTenant
{
    public function __construct(private readonly TenantContext $context)
    {
        //
    }

    /**
     * @param  list<string>  $domains  dominios propios o alias, además de {slug}.{base_domain}
     */
    public function handle(string $slug, string $name, array $domains = []): Tenant
    {
        $slug = Str::slug($slug);

        if ($slug === '' || in_array($slug, config('tenancy.reserved_slugs'), true)) {
            throw new InvalidArgumentException("El identificador «{$slug}» está reservado o no es válido.");
        }

        return DB::transaction(function () use ($slug, $name, $domains): Tenant {
            $tenant = Tenant::query()->create(['slug' => $slug, 'name' => $name, 'status' => Tenant::STATUS_ACTIVE]);

            foreach ([$slug.'.'.config('tenancy.base_domain'), ...$domains] as $index => $domain) {
                $tenant->domains()->create(['domain' => $domain, 'is_primary' => $index === 0]);
            }

            $this->context->run($tenant, fn () => app(SystemSeeder::class)->setContainer(app())->__invoke());

            return $tenant;
        });
    }
}
