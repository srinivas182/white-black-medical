<?php

declare(strict_types=1);

namespace App\Moving;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Tenancy\CentreContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Checks or saves a list in the background, some lines in each transaction, so the desk never waits for it. */
final class WorkOnImport implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 3;

    public function __construct(private readonly string $centreId, private readonly string $importId, private readonly string $staffId) {}

    public function handle(CentreContext $context): void
    {
        $centre = Centre::query()->where('status', 'active')->find($this->centreId);

        while ($centre !== null && $context->run($centre->id, fn (): bool => app(ImportBook::class)->step(PatientImport::query()->findOrFail($this->importId), $centre, StaffMember::query()->findOrFail($this->staffId)))) {
            // The next lines.
        }
    }
}
