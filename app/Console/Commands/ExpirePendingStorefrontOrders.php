<?php

namespace App\Console\Commands;

use App\Models\Sale;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

/**
 * Pedidos online que nadie confirmó a tiempo: expiran y su stock vuelve al catálogo (S-H12).
 *
 * - Sin pago subido: expiran a los pending_order_ttl_minutes (por defecto 2 h).
 * - Con pago informado (captura y número de operación): expiran a los pending_with_payment_ttl_minutes
 *   (por defecto 24 h), para no anular un pedido pagado solo porque la tienda no lo revisó a tiempo (B5).
 * - Las capturas de pedidos expirados se borran pasados expired_capture_retention_days (B4).
 */
#[Signature('storefront:expire-pending')]
#[Description('Expira los pedidos online pendientes, devuelve su stock y purga capturas antiguas')]
class ExpirePendingStorefrontOrders extends Command
{
    public function handle(TenantContext $context): int
    {
        // Con RLS, sin tenant fijado no se ve ningún pedido: se recorre cada minimarket en su contexto.
        $expired = 0;
        $purged = 0;

        Tenant::query()->orderBy('id')->each(function (Tenant $tenant) use ($context, &$expired, &$purged) {
            [$tenantExpired, $tenantPurged] = $context->run($tenant, fn () => [$this->expireOrders(), $this->purgeOldCaptures()]);
            $expired += $tenantExpired;
            $purged += $tenantPurged;
        });

        $this->info("Pedidos expirados: {$expired}. Capturas purgadas: {$purged}.");

        return self::SUCCESS;
    }

    private function expireOrders(): int
    {
        $unpaidCutoff = now()->subMinutes(config('storefront.pending_order_ttl_minutes'));
        $paidCutoff = now()->subMinutes(config('storefront.pending_with_payment_ttl_minutes'));
        $expired = 0;

        Sale::query()
            ->where('status', 'pending_activation')
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $unpaid) => $unpaid->whereNull('payment_capture')->where('created_at', '<', $unpaidCutoff))
                ->orWhere(fn (Builder $paid) => $paid->whereNotNull('payment_capture')->whereNotNull('operation_number')->where('created_at', '<', $paidCutoff))
                // Captura sin número de operación: plazo normal (una imagen sola no prueba el pago, M1).
                ->orWhere(fn (Builder $partial) => $partial->whereNotNull('payment_capture')->whereNull('operation_number')->where('created_at', '<', $unpaidCutoff)))
            ->orderBy('id')
            ->pluck('id')
            ->each(function (int $saleId) use (&$expired) {
                // Misma transición atómica que "Rechazar": si el personal la aprobó o rechazó mientras
                // tanto, no se toca y el stock no se devuelve dos veces.
                $expired += (int) Sale::query()->find($saleId)?->transitionTo(
                    'expired', ['pending_activation'], ['expired_at' => now()], releaseStock: true,
                );
            });

        return $expired;
    }

    private function purgeOldCaptures(): int
    {
        // Disco privado actual y el público, donde quedaron las capturas antiguas (B7).
        $disks = array_unique([config('storefront.payment_capture_disk'), 'public']);
        $purged = 0;

        // lazyById: se modifica la columna del filtro mientras se recorre; con each() (offset) se saltaban filas.
        Sale::query()
            ->where('status', 'expired')
            ->whereNotNull('payment_capture')
            ->where('expired_at', '<', now()->subDays(config('storefront.expired_capture_retention_days')))
            ->lazyById()
            ->each(function (Sale $sale) use ($disks, &$purged) {
                foreach ($disks as $disk) {
                    Storage::disk($disk)->delete($sale->payment_capture);
                }
                $sale->update(['payment_capture' => null]);
                $purged++;
            });

        return $purged;
    }
}
