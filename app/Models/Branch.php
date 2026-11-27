<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use App\Tenancy\FlushesTenantCache;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Branch extends Model
{
    // Pertenece a un minimarket: scope por tenant + tenant_id desde el contexto (RLS en la base).
    use BelongsToTenant;

    // Lo cacheado con TenantCache de estas áreas se invalida al cambiar un registro (Fase 2.4).
    use FlushesTenantCache;

    /** @var list<string> */
    public const TENANT_CACHE_AREAS = ['branches', 'catalog', 'dashboard'];

    use HasFactory;

    protected $fillable = [
        'id_users',
        'name',
        'address',
        'opening_time',
        'closing_time',
        'state',
        'lat',
        'lng',
    ];

    protected function casts(): array
    {
        return ['lat' => 'float', 'lng' => 'float'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_users');
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class, 'id_branches');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'branch_id');
    }
}
