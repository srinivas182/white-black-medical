<?php

declare(strict_types=1);

namespace App\WardPlan;

use App\Centres\Centre;
use App\Country\Country;
use App\Tenancy\CentreContext;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;
use Throwable;

/** What HQ sees of a hospital: how many wards are how far. No name of a ward, no person, no words. */
final readonly class WardPlanSums
{
    public function __construct(private WardStates $states, private Updates $updates, private CentreContext $context) {}

    /** Inside a centre, after each change. */
    public function keep(Centre $centre): void
    {
        $rows = $this->states->all(Country::of($centre->country)->today()->toDateString());
        $n = fn (string $state): int => count(array_filter($rows, fn (array $r): bool => $r['state'] === $state));
        $next = array_filter(array_column($rows, 'goes'));
        DB::table('ward_plan_sums')->upsert([[
            'for_centre_id' => $centre->id, 'wards' => count($rows), 'live' => $n('live'), 'pilot' => $n('pilot'), 'dated' => $n('date'), 'late' => count(array_filter($rows, fn (array $r): bool => $r['late'])),
            'back' => count(array_filter($rows, fn (array $r): bool => $r['back'])), 'open' => array_sum(array_column($rows, 'open')), 'next_on' => $next === [] ? null : min($next), 'counted_at' => now(),
        ]], ['for_centre_id']);
    }

    public function run(): void
    {
        $seen = [];

        foreach (Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->whereNull('practice_of')->lazyById(200) as $centre) {
            if (! $this->updates->has(WardPlanRules::UPDATE, $centre)) {
                continue;
            }

            try {
                $this->context->run($centre->id, fn () => $this->keep($centre));
            } catch (Throwable $e) {
                // One hospital with a problem must not stop the others.
                report($e);
            }

            $seen[$centre->id] = true;
        }

        // Turned off, or closed: nothing old stays on the page of HQ.
        DB::table('ward_plan_sums')->pluck('for_centre_id')->reject(fn (mixed $id): bool => isset($seen[$id]))->chunk(500)->each(fn ($ids) => DB::table('ward_plan_sums')->whereIn('for_centre_id', $ids->all())->delete());
    }
}
