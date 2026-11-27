<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Auditoría inmutable de acciones sensibles del panel de plataforma. */
class PlatformAuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['platform_user_id', 'action', 'tenant_id', 'target_user_id', 'ip', 'context'];

    protected function casts(): array
    {
        return ['context' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('La auditoría no se modifica.'));
        static::deleting(fn () => throw new LogicException('La auditoría no se elimina.'));
    }

    public static function record(PlatformUser $admin, string $action, ?Tenant $tenant = null, ?int $targetUserId = null, array $context = []): self
    {
        return self::query()->create([
            'platform_user_id' => $admin->id,
            'action' => $action,
            'tenant_id' => $tenant?->id,
            'target_user_id' => $targetUserId,
            'ip' => request()->ip(),
            'context' => $context ?: null,
        ]);
    }

    /** @return BelongsTo<PlatformUser, $this> */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(PlatformUser::class, 'platform_user_id');
    }
}
