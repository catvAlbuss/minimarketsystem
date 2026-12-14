<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;

/**
 * Un minimarket que alquila Hyper. Tabla de plataforma: sin tenant_id ni RLS.
 */
class Tenant extends Model
{
    // Eliminar desde el panel la archiva: sus datos se conservan y se puede recuperar.
    use SoftDeletes;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = ['slug', 'name', 'status', 'branding', 'alcohol_rules'];

    protected function casts(): array
    {
        return ['branding' => 'array', 'alcohol_rules' => 'array'];
    }

    /** @return HasMany<TenantDomain, $this> */
    public function domains(): HasMany
    {
        return $this->hasMany(TenantDomain::class);
    }

    /** @return HasOne<Subscription, $this> */
    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * Minimarket de un host: dominio registrado o {slug}.{base_domain}. null si el host no es de ninguno.
     * Cacheado; se invalida al cambiar dominios o el estado (forgetHost).
     */
    public static function forHost(string $host): ?self
    {
        $host = strtolower($host);
        $id = Cache::remember(self::hostCacheKey($host), config('tenancy.domain_cache_seconds'), function () use ($host): int|false {
            $domain = TenantDomain::query()->where('domain', $host)->value('tenant_id');
            if ($domain !== null) {
                return (int) $domain;
            }

            $suffix = '.'.config('tenancy.base_domain');
            if (! str_ends_with($host, $suffix)) {
                return false;
            }

            $slug = substr($host, 0, -strlen($suffix));
            if ($slug === '' || str_contains($slug, '.') || in_array($slug, config('tenancy.reserved_slugs'), true)) {
                return false;
            }

            return (int) (self::query()->where('slug', $slug)->value('id') ?? 0) ?: false;
        });

        return $id === false ? null : self::cachedById($id);
    }

    /**
     * El minimarket por id, desde la caché (se lee en cada petición de su dominio). Se cachean sus
     * atributos, no el modelo; se invalida al guardarlo o borrarlo.
     */
    public static function cachedById(int $id): ?self
    {
        $attributes = Cache::remember(self::modelCacheKey($id), config('tenancy.domain_cache_seconds'), fn (): ?array => self::query()->find($id)?->getAttributes());

        return $attributes === null ? null : (new self)->newFromBuilder($attributes);
    }

    /**
     * Estado de la suscripción que ven las páginas del panel (aviso de prueba, gracia o solo lectura).
     * Cacheado 5 minutos e invalidado al guardar la suscripción. Para autorizar escrituras se usa
     * Entitlements, que lee la base.
     *
     * @return array{status: string, current_period_end: mixed, grace_ends_at: mixed, features: array<string, bool>}|null
     */
    public function subscriptionSummary(): ?array
    {
        return Cache::remember(self::subscriptionCacheKey($this->id), 300, fn (): ?array => $this->subscription()->first()?->only(['status', 'current_period_end', 'grace_ends_at', 'features']));
    }

    public static function forgetSubscriptionSummary(int $tenantId): void
    {
        Cache::forget(self::subscriptionCacheKey($tenantId));
    }

    private static function modelCacheKey(int $id): string
    {
        return "tenancy:tenant:{$id}";
    }

    private static function subscriptionCacheKey(int $id): string
    {
        return "tenancy:subscription:{$id}";
    }

    public static function forgetHost(string $host): void
    {
        Cache::forget(self::hostCacheKey(strtolower($host)));
    }

    private static function hostCacheKey(string $host): string
    {
        return "tenancy:host:{$host}";
    }

    protected static function booted(): void
    {
        // Cambiar el slug o el estado invalida la resolución cacheada de sus hosts.
        static::deleted(fn (self $tenant) => Cache::forget(self::modelCacheKey($tenant->id)));
        static::saved(function (self $tenant): void {
            Cache::forget(self::modelCacheKey($tenant->id));
            self::forgetHost($tenant->slug.'.'.config('tenancy.base_domain'));
            if ($tenant->wasChanged('slug')) {
                self::forgetHost($tenant->getOriginal('slug').'.'.config('tenancy.base_domain'));
            }
            $tenant->domains->each(fn (TenantDomain $domain) => self::forgetHost($domain->domain));
        });
    }
}
