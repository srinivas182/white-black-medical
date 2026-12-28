<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Inbox\OrderSet;
use App\Inbox\OrderSets;
use App\Inbox\ResultStandIn;
use App\Inbox\StandIns;
use App\Lab\LabBench;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\Patients\Patient;
use App\Updates\Update;
use App\Updates\Updates;

/** One list of results, with a colleague who is away, and sets of tests. Goes on top of DemoFollow. Every value is made up. */
final readonly class DemoInbox
{
    public function __construct(private Updates $updates, private DemoBench $bench, private LabBench $lab) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        foreach ([OrderSets::UPDATE, StandIns::UPDATE] as $key) {
            $row = Update::query()->firstOrNew(['key' => $key], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
            $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        }

        $this->updates->forget();
        $tests = LabTest::query()->get()->keyBy('name');
        $people = Patient::query()->get()->keyBy('first_name');
        $second = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->name === 'Dr Sizwe Ndlovu');
        $tech = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => in_array('lab-technologist', $m->roles, true));
        // Made up for the demo. Which tests belong together is for the doctors of a centre.
        $set = fn (string $name, array $names, string $reason, ?string $who): OrderSet => OrderSet::create(['name' => $name, 'tests' => array_map(fn (string $n): string => $tests[$n]->id, $names), 'reason' => $reason, 'staff_id' => $who, 'made_by' => $owner->id]);
        $set('First visit', ['Blood count', 'Kidney and salts', 'Sugar'], 'First visit, to know where we start', null);
        $set('Pressure tablets', ['Kidney and salts', 'Sugar'], 'Takes tablets for blood pressure', $owner->id);

        // Out since some hours, and nobody has read them.
        foreach ([['Imraan', '5.1', $owner, 300], ['Karabo', '8.3', $second, 200], ['Lindiwe', '5.6', $second, 90], ['Zanele', '5.0', $owner, 45]] as [$name, $value, $by, $minutes]) {
            $work = $this->bench->tube($people[$name], $tests['Sugar'], $minutes + 60, false, $centre, $by);
            $this->lab->type($work, [($tests['Sugar']->parts ?? [])[0]['key'] => $value], '', '', false, $work->version, $tech);
            $this->lab->release($work->refresh(), [], 1, $centre, $owner);
            $work->refresh()->update(['released_at' => now()->subMinutes($minutes)]);
        }

        // Read in the weeks before, some of them late.
        LabWork::query()->where('ordered_by', $owner->id)->whereNotNull('seen_at')->whereNotNull('released_at')->get()->each(fn (LabWork $w, int $i) => $w->update(['seen_at' => $w->released_at?->copy()->addHours($i % 5 === 0 ? 90 : 3 + $i)]));
        $today = $country->today();
        ResultStandIn::create(['staff_id' => $second->id, 'cover_id' => $owner->id, 'first_day' => $today->toDateString(), 'last_day' => $today->copy()->addDays(4)->toDateString(), 'made_by' => $second->id]);
    }
}
