<?php

declare(strict_types=1);

namespace App\Claims;

use App\Centres\Centre;
use App\Tenancy\CentreContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Asks what is paid of one claim. Carries only IDs. If it is lost, the watch does the same later. */
final class CollectAnswerJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public readonly string $centreId, public readonly string $jobId) {}

    public function handle(CentreContext $context): void
    {
        $centre = Centre::query()->findOrFail($this->centreId);
        $context->run($this->centreId, fn (): bool => app(ClaimLink::class)->outcome($this->jobId, $centre));
    }
}
