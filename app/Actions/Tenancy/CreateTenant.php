<?php

namespace App\Actions\Tenancy;

use App\Billing\SubscriptionService;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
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
    public function __construct(
        private readonly TenantContext $context,
        private readonly SubscriptionService $subscriptions,
    ) {
        //
    }

    /**
     * @param  list<string>  $domains  dominios propios o alias, además de {slug}.{base_domain}
     * @param  array{name: string, email: string, password: string}|null  $owner  dueño (rol root del minimarket)
     */
    public function handle(string $slug, string $name, array $domains = [], ?array $owner = null, ?Plan $plan = null): Tenant
    {
        $slug = Str::slug($slug);

        if ($slug === '' || in_array($slug, config('tenancy.reserved_slugs'), true)) {
            throw new InvalidArgumentException("El identificador «{$slug}» está reservado o no es válido.");
        }

        return DB::transaction(function () use ($slug, $name, $domains, $owner, $plan): Tenant {
            $tenant = Tenant::query()->create(['slug' => $slug, 'name' => $name, 'status' => Tenant::STATUS_ACTIVE]);

            foreach ([$slug.'.'.config('tenancy.base_domain'), ...$domains] as $index => $domain) {
                $tenant->domains()->create(['domain' => $domain, 'is_primary' => $index === 0]);
            }

            $this->subscriptions->startTrial($tenant, $plan);

            $this->context->run($tenant, function () use ($owner): void {
                app(SystemSeeder::class)->setContainer(app())->__invoke();

                if ($owner !== null) {
                    $this->createOwner($owner);
                }
            });

            return $tenant;
        });
    }

    /**
     * Dueño del minimarket: rol root (todas sus sucursales), correo verificado por la plataforma.
     * Debe llamarse dentro de TenantContext::run() del minimarket.
     *
     * @param  array{name: string, email: string, password: string}  $owner
     */
    public function createOwner(array $owner): User
    {
        $user = User::query()->create([
            'name' => $owner['name'],
            'lastname' => '',
            'dni' => 0,
            'phone' => 0,
            'address' => '-',
            'email' => $owner['email'],
            'password' => $owner['password'],
            'children' => '0',
            'affiliate' => 'AFP',
            'insured' => 'EsSalud',
            'work_modality' => 'fullTime',
            'entry_date' => now(),
            'retention' => 'no',
            'entry_to_payroll' => 'no',
            'role' => 'root',
            'state' => 'active',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->assignRole('root');

        return $user;
    }
}
