<?php

declare(strict_types=1);

namespace App\Connections;

final readonly class PaymentAnswer
{
    /** @param  string  $state  open, paid or failed */
    public function __construct(public string $state, public int $cents = 0, public string $currency = '') {}
}
