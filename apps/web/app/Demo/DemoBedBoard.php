<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Identity\Phone;
use App\Updates\Update;
use App\Updates\Updates;
use App\Wards\Bed;
use App\Wards\BedCleaning;
use App\Wards\BedDesk;
use App\Wards\BedMark;
use App\Wards\Stay;
use App\Wards\StayPlan;
use App\Wards\Ward;
use Illuminate\Support\Facades\DB;

/** What beds have, a bed that is held, and two weeks of cleaning. Every word and number is made up. After DemoWards and DemoComing. */
final readonly class DemoBedBoard
{
    public function __construct(private Updates $updates, private Team $team, private BedDesk $desk) {}

    /** @param  string  $phone  Of somebody who cleans. Empty: made up */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $phone): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => BedDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $cleaner = $this->team->invite($phone === '' ? Phone::madeUp() : Phone::from($phone), 'Patience Mokoena', ['porter-cleaning-and-kitchen'], $owner);
        $cleaner->update(['status' => 'active']);
        $wards = Ward::query()->pluck('id', 'name');
        /** @var \Closure(string, string...): list<string> $beds */
        $beds = fn (string $ward, string ...$names): array => array_values(Bed::query()->where('ward_id', $wards[$ward])->whereIn('name', $names)->pluck('id')->map(strval(...))->all());

        foreach (['Oxygen' => [...$beds('Ward A', '1', '2', '7'), ...$beds('Ward B', '1', '2', '4')], 'Single room' => [...$beds('Ward A', '7'), ...$beds('Ward B', '5', '6'), ...$beds('Mothers', '4')], 'Near the nurses' => $beds('Ward A', '1', '7', '3')] as $name => $with) {
            $this->desk->mark($name, $owner);
            $this->desk->marked(BedMark::query()->where('name', $name)->sole()->id, $with, $owner);
        }

        $marks = BedMark::query()->pluck('id', 'name');
        $this->desk->aim(60, $owner);

        // Two weeks of cleaning. A bed is busy, so the lines hang on the first bed of a ward, one after the other.
        foreach (range(13, 1) as $n) {
            foreach ([9, 14] as $i => $hour) {
                $dirty = $country->today()->subDays($n)->addHours($hour);
                $needs = 38 + ($n * 17 + $i * 23) % 47;
                BedCleaning::create(['bed_id' => $beds('Ward A', '3')[0], 'dirty_at' => $dirty, 'started_at' => $dirty->copy()->addMinutes(intdiv($needs, 3)), 'started_by' => $cleaner->id, 'done_at' => $dirty->copy()->addMinutes($needs), 'done_by' => $cleaner->id, 'clean' => true]);
            }
        }

        $dirty = Bed::query()->where('state', 'cleaning')->orderBy('ward_id')->orderBy('name')->first();
        $dirty === null || $this->desk->first($dirty->id, true, 'Made-up example: use the blue bucket', $owner);
        Bed::query()->whereKey($beds('Ward A', '6'))->update(['state_at' => now()->subMinutes(95)]);
        $asked = Stay::query()->where('state', 'asked')->first();
        $asked === null || $this->desk->wish($asked, [$marks['Oxygen'], $marks['Single room']]);

        foreach (Stay::query()->where('state', 'in')->whereNull('ready_at')->orderBy('in_at')->orderBy('id')->limit(3)->get() as $i => $stay) {
            $this->desk->likely($stay->id, $country->today()->addDays($i)->toDateString(), $centre, $owner);
        }

        $plan = StayPlan::query()->where('state', 'planned')->where('day', '>=', $country->today()->toDateString())->orderBy('day')->orderBy('id')->first();

        if ($plan !== null) {
            $this->desk->wish($plan, [$marks['Single room']]);
            $this->desk->hold($plan->id, $beds('Ward B', '5')[0], true, $owner);
        }
    }
}
