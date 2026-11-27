<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    /** Cliente genérico de las ventas sin documento (caja) y de los pedidos sin cuenta (tienda). */
    public const GUEST_EMAIL = 'guest@minimarket.local';

    // Pertenece a un minimarket: scope por tenant + tenant_id desde el contexto (RLS en la base).
    use BelongsToTenant;

    // Soft delete: el historial de ventas y compras sigue apuntando a este registro (S-H10).
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'dni',
        'document_type',
        'name',
        'last_name',
        'birthday',
        'email',
        'phone',
        'address',
        'score',
        'state',
    ];

    /**
     * Búsqueda del listado: un DNI/RUC completo va por el índice único (tenant_id, dni); un texto, por
     * nombre y apellido sin tildes, con los comodines del usuario literales.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function search(Builder $query, string $term): void
    {
        if (preg_match('/^(\d{8}|\d{11})$/', $term) === 1) {
            $query->where('dni', $term);

            return;
        }

        $pattern = '%'.addcslashes($term, '\\%_').'%';
        $query->where(fn (Builder $where) => $where
            ->whereRaw("app_unaccent(name || ' ' || last_name) ILIKE app_unaccent(?)", [$pattern])
            ->orWhere('dni', 'like', $pattern));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, 'id_customers');
    }
}
