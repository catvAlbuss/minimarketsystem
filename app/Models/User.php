<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * MustVerifyEmail: el middleware `verified` de las rutas ahora sí exige correo verificado, y cambiar el
 * correo desde el perfil obliga a verificarlo de nuevo (antes la verificación no hacía nada, S-L3).
 */
class User extends Authenticatable implements MustVerifyEmail
{
    // Pertenece a un minimarket: scope por tenant + tenant_id desde el contexto (RLS en la base).
    use BelongsToTenant;

    /** @use HasFactory<UserFactory> */
    // SE AGREGA HasRoles DENTRO DEL MODELO PARA ACTIVAR LA FUNCIONALIDAD
    use HasFactory, HasRoles, Notifiable, TwoFactorAuthenticatable;

    // Soft delete: el historial de ventas y compras sigue apuntando a este registro (S-H10).
    use SoftDeletes;

    // Roles that have global (cross-branch) access
    // these are the *internal* role identifiers (not the human labels)
    const GLOBAL_ROLES = ['root', 'managment', 'administrator_general'];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'name',
        'lastname',
        'dni',
        'phone',
        'address',
        'email',
        'password',
        'children',
        'affiliate',
        'insured',
        'work_modality',
        'entry_date',
        'retention',
        'entry_to_payroll',
        'role',
        'state',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * The branch this user belongs to.
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    /**
     * The sales created by this user (for cashiers/staff).
     */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, 'id_users');
    }

    /**
     * The customer record associated with this user (for clients).
     */
    public function customer(): HasOne
    {
        return $this->hasOne(Customer::class, 'user_id');
    }

    /**
     * The sales where this user is the customer (for client role).
     */
    public function purchases(): HasMany
    {
        return $this->hasMany(Sale::class, 'id_customers');
    }

    /**
     * Acceso global (todas las sucursales). Solo cuentan los roles de Spatie: la columna `role`
     * es informativa y no concede alcance (antes un usuario sin roles de Spatie con role='root'
     * en la columna obtenía alcance global).
     */
    public function isGlobalRole(): bool
    {
        return $this->hasAnyRole(self::GLOBAL_ROLES);
    }

    /**
     * Solo el personal: los clientes del storefront también son usuarios (rol cliente) y pueden ser
     * decenas de miles; los listados del panel y los selectores de responsable no deben cargarlos.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function staff(Builder $query): void
    {
        $query->where('role', '!=', 'cliente');
    }

    /**
     * Sucursal a la que se limita el usuario; null = acceso global.
     *
     * Falla cerrado: un usuario no global sin sucursal no recibe "todo", recibe un 403.
     *
     * @throws AccessDeniedHttpException
     */
    public function scopedBranchId(): ?int
    {
        if ($this->isGlobalRole()) {
            return null;
        }

        if ($this->branch_id === null) {
            throw new AccessDeniedHttpException('No tienes una sucursal asignada. Comunícate con el administrador.');
        }

        return (int) $this->branch_id;
    }

    /**
     * Regla única de acceso a un registro de una sucursal: global, o la propia sucursal.
     * Un registro sin sucursal solo lo ven los usuarios globales.
     */
    public function canAccessBranch(int|string|null $branchId): bool
    {
        if ($this->isGlobalRole()) {
            return true;
        }

        return $this->branch_id !== null && $branchId !== null && (int) $branchId === (int) $this->branch_id;
    }

    /**
     * Roles que este usuario puede asignar a otros: nadie asigna un rol de más privilegio que el suyo.
     *
     * @return list<string>
     */
    public function assignableRoles(): array
    {
        $all = ['root', 'managment', 'administrator_general', 'logistic_general', 'administrator', 'logistic', 'cashier', 'asistente', 'cliente'];

        return match (true) {
            $this->hasRole('root') => $all,
            $this->hasRole('managment') => array_values(array_diff($all, ['root'])),
            $this->hasRole('administrator_general') => array_values(array_diff($all, ['root', 'managment'])),
            default => array_values(array_diff($all, self::GLOBAL_ROLES, ['logistic_general'])),
        };
    }

    /**
     * Puede administrar a otro usuario solo si puede asignar el rol que ese usuario ya tiene.
     */
    public function canManageUser(User $other): bool
    {
        $roles = $other->getRoleNames()->all() ?: [$other->role];

        return array_diff($roles, $this->assignableRoles()) === []
            && ($this->isGlobalRole() || $this->canAccessBranch($other->branch_id));
    }
}
