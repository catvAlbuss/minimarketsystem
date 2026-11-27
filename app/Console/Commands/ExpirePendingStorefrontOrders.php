<?php

namespace App\Console\Commands;

use App\Models\Sale;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Pedidos online que nadie confirmó a tiempo: expiran y su stock vuelve al catálogo (S-H12).
 * Sin esto, cualquiera podía dejar el catálogo sin stock con pedidos que nunca paga.
 */
#[Signature('storefront:expire-pending')]
#[Description('Expira los pedidos online pendientes de confirmación y devuelve su stock')]
class ExpirePendingStorefrontOrders extends Command
{
    public function handle(): int
    {
        $cutoff = now()->subMinutes(config('storefront.pending_order_ttl_minutes'));
        $expired = 0;

        Sale::query()
            ->where('status', 'pending_activation')
            ->where('created_at', '<', $cutoff)
            ->orderBy('id')
            ->pluck('id')
            ->each(function (int $saleId) use (&$expired) {
                // Misma transición atómica que "Rechazar": si el personal la aprobó o rechazó mientras
                // tanto, no se toca y el stock no se devuelve dos veces.
                $expired += (int) Sale::query()->find($saleId)?->transitionTo(
                    'expired', ['pending_activation'], ['expired_at' => now()], releaseStock: true,
                );
            });

        $this->info("Pedidos expirados: {$expired}");

        return self::SUCCESS;
    }
}
