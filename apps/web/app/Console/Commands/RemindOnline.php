<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Calls\Call;
use App\Calls\CareRoom;
use App\Centres\Centre;
use App\Diary\AvailableNow;
use App\Diary\Visit;
use App\Packages\Modules;
use App\Refusal;
use App\Tenancy\CentreContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('online:remind')]
#[Description('Send the link to patients whose online visit begins within half an hour')]
final class RemindOnline extends Command
{
    public function handle(CentreContext $context, CareRoom $care, Modules $modules): int
    {
        $sent = 0;

        foreach (Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->lazyById(200) as $centre) {
            try {
                $sent += $context->run($centre->id, function () use ($modules, $centre, $care): int {
                    app(AvailableNow::class)->clear($centre);

                    return $modules->open('video') ? $this->centre($centre, $care) : 0;
                });
            } catch (Throwable $e) {
                // One centre with a problem must not stop the others.
                report($e);
            }
        }

        $this->components->info("{$sent} links.");

        return self::SUCCESS;
    }

    private function centre(Centre $centre, CareRoom $care): int
    {
        $soon = Visit::query()->with(['service', 'patient'])->where('state', 'booked')->whereHas('service', fn ($q) => $q->where('kind', 'video'))->where('starts_at', '>', now())->where('starts_at', '<=', now()->addMinutes(30))->get();
        $told = Call::query()->whereIn('visit_id', $soon->modelKeys())->whereNotNull('invited_at')->pluck('visit_id')->all();
        $sent = 0;

        foreach ($soon->except($told) as $visit) {
            try {
                $care->invite($visit, $centre, null);
                $sent++;
            } catch (Refusal) {
                // No app, no phone or no messages wished. The desk sees "not connected" on the page.
            }
        }

        return $sent;
    }
}
