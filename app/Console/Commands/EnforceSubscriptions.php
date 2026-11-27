<?php

namespace App\Console\Commands;

use App\Billing\SubscriptionService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('subscriptions:enforce')]
#[Description('Pasa a gracia las suscripciones vencidas y suspende las que agotaron la gracia')]
class EnforceSubscriptions extends Command
{
    public function handle(SubscriptionService $subscriptions): int
    {
        $result = $subscriptions->enforceDueDates();
        $this->info("En gracia: {$result['past_due']}. Suspendidas: {$result['suspended']}.");

        return self::SUCCESS;
    }
}
