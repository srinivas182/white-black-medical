<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Centres\Centre;
use App\Country\Country;
use App\Diary\Diary;
use App\Diary\Visit;
use App\Refusal;
use App\Tenancy\CentreContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/** Runs every hour of the day. Each visit is reminded once, also when it was booked late. */
#[Signature('visits:remind')]
#[Description('Remind patients of their visit tomorrow')]
final class RemindVisits extends Command
{
    public function handle(CentreContext $context): int
    {
        $sent = 0;

        foreach (Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->lazyById(200) as $centre) {
            try {
                $sent += $context->run($centre->id, fn (): int => $this->centre($centre));
            } catch (Throwable $e) {
                // One centre with a problem must not stop the others.
                report($e);
            }
        }

        $this->components->info("{$sent} reminders.");

        return self::SUCCESS;
    }

    private function centre(Centre $centre): int
    {
        $diary = app(Diary::class);
        $tomorrow = Country::of($centre->country)->today()->addDay();
        $visits = Visit::query()->with('patient')->where('state', 'booked')->whereNull('reminded_at')
            ->where('starts_at', '>=', $tomorrow)->where('starts_at', '<', $tomorrow->copy()->addDay())->lockForUpdate()->get();
        $sent = 0;

        foreach ($visits as $visit) {
            try {
                $diary->tell('visit_reminder', $visit, $visit->patient, $centre) && $sent++;
            } catch (Refusal) {
            }

            $visit->update(['reminded_at' => now()]);
        }

        return $sent;
    }
}
