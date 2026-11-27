<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Pedidos online sin confirmar: liberan su stock (config/storefront.php → pending_order_ttl_minutes).
Schedule::command('storefront:expire-pending')->everyFiveMinutes()->withoutOverlapping();
