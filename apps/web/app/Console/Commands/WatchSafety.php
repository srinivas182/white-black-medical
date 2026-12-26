<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Centres\Centre;
use App\Country\Country;
use App\Safety\LookWatch;
use App\Safety\PaperDesk;
use App\Staff\LeaveDesk;
use App\Staff\TrainingDesk;
use App\Tenancy\CentreContext;
use App\Updates\Updates;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('safety:watch {--today : Read the log of today, for a test}')]
#[Description('Find unusual looks of yesterday, and remind of papers that end')]
final class WatchSafety extends Command
{
    public function handle(CentreContext $context): int
    {
        $looks = $sent = 0;

        foreach (Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->lazyById(200) as $centre) {
            $country = Country::of($centre->country);

            try {
                $looks += $context->run($centre->id, fn (): int => app(LookWatch::class)->day(($this->option('today') ? $country->today() : $country->today()->subDay())->toDateString(), $country));
                $sent += $context->run($centre->id, fn (): int => app(PaperDesk::class)->remind($centre));
                // The day after the last day of work: no access any more, also when the pages are turned off.
                $context->run($centre->id, fn (): int => app(TrainingDesk::class)->endWork($country));
                app(Updates::class)->has(LeaveDesk::UPDATE, $centre) && $sent += $context->run($centre->id, fn (): int => app(TrainingDesk::class)->remind($centre));
            } catch (Throwable $e) {
                // One centre with a problem must not stop the others.
                report($e);
            }
        }

        $this->components->info("{$looks} looks to ask about, {$sent} reminders.");

        return self::SUCCESS;
    }
}
