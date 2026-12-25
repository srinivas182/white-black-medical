<?php

declare(strict_types=1);

namespace App\Demo;

use App\Care\VitalSigns;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Patients\Patient;
use App\Prices\Service;
use App\Updates\Update;
use App\Updates\Updates;
use App\Ways\VisitWay;
use App\Ways\Way;
use App\Ways\WayMark;
use App\Ways\WayRules;
use App\Ways\WayVersion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** A centre with its own steps: two weeks behind it, two people on the way now. */
final readonly class DemoSteps
{
    public function __construct(private Updates $updates, private WayRules $rules) {}

    public function fill(StaffMember $owner, Centre $centre, Country $country): void
    {
        $this->turnOn($centre);
        $list = [['identity', 'before'], ['form', 'before', ['must' => false]], ['allergies', 'before'], ['vitals', 'before', ['minutes' => 20]], ['explain', 'with', ['sign' => true]], ['own-sick', 'with', ['title' => 'Ask if a sick note is needed', 'note' => 'Before the patient leaves the room', 'who' => 'care', 'must' => false]], ['note', 'after'], ['bill', 'after', ['minutes' => 15]], ['again', 'after', ['must' => false]]];
        $steps = $this->rules->clean(array_values(array_map(fn (array $s): array => ['id' => $s[0], 'key' => str_starts_with($s[0], 'own-') ? null : $s[0], 'part' => $s[1], ...($s[2] ?? [])], $list)));
        $way = Way::create(['name' => 'Doctor visit']);
        $version = WayVersion::create(['way_id' => $way->id, 'number' => 1, 'state' => 'live', 'services' => [], 'steps' => $steps, 'made_by' => $owner->id, 'agreed_by' => $owner->id, 'began_at' => now()->subDays(14)]);
        $people = StaffMember::query()->get();
        $nurse = $people->firstOrFail(fn (StaffMember $m): bool => in_array('nurse', $m->roles, true));
        $desk = $people->firstOrFail(fn (StaffMember $m): bool => in_array('receptionist', $m->roles, true));
        $patients = Patient::query()->orderBy('file_number')->pluck('id')->all();
        $service = Service::query()->where('name', 'Doctor visit')->sole()->id;

        for ($i = 0; $i < 24; $i++) {
            $at = $country->today()->copy()->subDays(3 + $i % 11)->setTime(9 + $i % 7, 5 + ($i * 7) % 50)->utc();
            $visit = Visit::create(['patient_id' => $patients[$i % 6], 'staff_member_id' => $owner->id, 'service_id' => $service, 'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(15), 'state' => 'done', 'arrived_at' => $at->copy()->subMinutes(12), 'inside_at' => $at->copy()->addMinutes(6), 'done_at' => $at->copy()->addMinutes(24 + $i % 9), 'key' => (string) str()->uuid(), 'booked_by' => $owner->id]);
            $this->go($visit, $version, $at->copy()->subMinutes(12), [['identity', 3 + $i % 3, $desk, 'card'], ['form', 5 + $i % 4, $desk, null, $i % 4 === 0 ? 'Filled in last week' : null], ['allergies', 4 + $i % 3, $nurse, 'none'], ['explain', 9 + $i % 5, $owner, 'agreed'], ['own-sick', 1, $owner, null], ['again', 3 + $i % 2, $desk, null, $i % 5 === 0 ? 'Comes back only if needed' : null]]);
        }

        foreach (Visit::query()->whereIn('state', [VisitState::Arrived, VisitState::Inside])->get() as $visit) {
            $from = now()->subMinutes($visit->state === VisitState::Inside ? 21 : 34);
            $visit->update(['arrived_at' => $from, 'inside_at' => $visit->state === VisitState::Inside ? now()->subMinutes(6) : null]);
            $this->go($visit, $version, $from, $visit->state === VisitState::Inside ? [['identity', 2, $desk, 'card'], ['form', 4, $desk, null], ['allergies', 4, $nurse, 'none']] : [['identity', 3, $desk, 'card'], ['form', 4, $desk, null], ['allergies', 3, $nurse, 'some', null, 'Peanuts: swollen lips']]);
            $visit->state === VisitState::Inside && VitalSigns::create(['patient_id' => $visit->patient_id, 'visit_id' => $visit->id, 'values' => ['pulse' => 78], 'taken_at' => $from->copy()->addMinutes(12), 'taken_by' => $nurse->id, 'key' => (string) str()->uuid()]);
        }
    }

    /** @param  list<array{0: string, 1: int, 2: StaffMember, 3: ?string, 4?: ?string, 5?: string}>  $marks */
    private function go(Visit $visit, WayVersion $version, Carbon $at, array $marks): void
    {
        VisitWay::create(['visit_id' => $visit->id, 'way_version_id' => $version->id])->forceFill(['created_at' => $at])->saveQuietly();

        foreach ($marks as $m) {
            $at = $at->copy()->addMinutes($m[1]);
            $why = $m[4] ?? null;
            $mark = new WayMark(['visit_id' => $visit->id, 'step' => $m[0], 'kind' => $why === null ? 'done' : 'skipped', 'answer' => $why === null ? $m[3] : null, 'words' => $why ?? $m[5] ?? null, 'took' => $m[1], 'staff_member_id' => $m[2]->id, 'key' => (string) str()->uuid()]);
            $mark->forceFill(['created_at' => $at])->save();
        }
    }

    private function turnOn(Centre $centre): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => 'own-steps'], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
    }
}
