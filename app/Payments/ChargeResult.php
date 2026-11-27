<?php

namespace App\Payments;

final readonly class ChargeResult
{
    public function __construct(public string $reference, public int $amountCents) {}
}
