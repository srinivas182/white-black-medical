<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Centres\Centre;
use App\Country\Country;
use App\Tenancy\CentreContext;
use App\Wards\PlanDesk;
use App\Wards\PlanReport;
use App\Wards\StayPlan;
use App\Wards\WardRules;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/** Runs every hour of the day. One reminder for each planned stay, and only when something is still open. */
#[Signature('stays:remind')]
#[Description('Remind patients who are not ready for their stay')]
final class RemindStays extends Command
{
    public function handle(CentreContext $context): int
    {
        $sent = 0;

        foreach (Centre::query()->where(['status' => 'active', 'package' => 'hospital', 'cell' => config()->string('platform.cell')])->whereNull('practice_of')->lazyById(200) as $centre) {
            try {
                $sent += $context->run($centre->id, fn (): int => $this->centre($centre));
            } catch (Throwable $e) {
                // One hospital with a problem must not stop the others.
                report($e);
            }
        }

        $this->components->info("{$sent} reminders.");

        return self::SUCCESS;
    }

    private function centre(Centre $centre): int
    {
        $desk = app(PlanDesk::class);

        if (! $desk->on($centre)) {
            return 0;
        }

        $today = Country::of($centre->country)->today();
        $plans = StayPlan::query()->where('state', 'planned')->whereNull('reminded_at')->where('day', '>', $today->toDateString())->where('day', '<=', $today->copy()->addDays(app(WardRules::class)->remindDays)->toDateString())
            // Whoever heard of it today is not reminded on the same day.
            ->where('created_at', '<', now()->subDay())->orderBy('day')->orderBy('id')->limit(500)->get();
        $states = app(PlanReport::class)->states($plans->modelKeys());

        return $plans->filter(fn (StayPlan $p): bool => ! $states[$p->id]['ready'] && $desk->tell($p, 'stay_reminder', $centre) === '')->count();
    }
}
