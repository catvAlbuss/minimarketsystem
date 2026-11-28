<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Pedidos online sin confirmar: liberan su stock (config/storefront.php → pending_order_ttl_minutes).
Schedule::command('storefront:expire-pending')->everyFiveMinutes()->withoutOverlapping();

// Suscripciones: vencidas → gracia → solo lectura (docs/09 §5).
Schedule::command('subscriptions:enforce')->hourly()->withoutOverlapping();

// Padrón reducido del RUC de SUNAT (docs/11 §3): de madrugada, solo si SUNAT publicó uno nuevo.
// Activo en producción con SUNAT_PADRON_SCHEDULE=true (en local se carga a mano: son ~400 MB).
if (config('services.sunat.padron_schedule')) {
    Schedule::command('sunat:padron-import')->dailyAt('04:30')->timezone('America/Lima')
        ->withoutOverlapping(180)->onOneServer()->runInBackground();
}
