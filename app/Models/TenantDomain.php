<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Dominio propio (o alias) de un minimarket. Tabla de plataforma: sin RLS. */
class TenantDomain extends Model
{
    protected $fillable = ['tenant_id', 'domain', 'is_primary'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    protected static function booted(): void
    {
        static::saving(fn (self $domain) => $domain->domain = strtolower($domain->domain));
        static::saved(fn (self $domain) => Tenant::forgetHost($domain->domain));
        static::deleted(fn (self $domain) => Tenant::forgetHost($domain->domain));
    }
}
