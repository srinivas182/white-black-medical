<?php

declare(strict_types=1);

namespace App\Online;

use App\Centres\Centre;
use App\Country\Country;
use App\Tenancy\CentreContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Carries only IDs. If it is lost, the watch does the same a few minutes later. */
final class SendRefund implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public readonly string $centreId, public readonly string $refundId) {}

    public function handle(CentreContext $context): void
    {
        $country = Country::of(Centre::query()->findOrFail($this->centreId)->country);
        $context->run($this->centreId, fn () => app(Refunds::class)->push(Refund::query()->findOrFail($this->refundId), $country));
    }
}
