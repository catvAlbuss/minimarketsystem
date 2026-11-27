<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Cache;

/**
 * Un minimarket que alquila Hyper. Tabla de plataforma: sin tenant_id ni RLS.
 */
class Tenant extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = ['slug', 'name', 'status'];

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

        return $id === false ? null : self::query()->find($id);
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
        static::saved(function (self $tenant): void {
            self::forgetHost($tenant->slug.'.'.config('tenancy.base_domain'));
            if ($tenant->wasChanged('slug')) {
                self::forgetHost($tenant->getOriginal('slug').'.'.config('tenancy.base_domain'));
            }
            $tenant->domains->each(fn (TenantDomain $domain) => self::forgetHost($domain->domain));
        });
    }
}
