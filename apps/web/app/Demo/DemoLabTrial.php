<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Identity\Phone;
use App\Lab\LabOrder;
use App\Lab\LabResult;
use App\Lab\LabSample;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\LabTrial\LabTrial;
use App\LabTrial\LabTrialDesk;
use App\LabTrial\LabTrialRow;
use App\LabTrial\LabTrialTest;
use App\LabTrial\TrialState;
use App\Patients\Patient;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Two weeks of a laboratory in two systems. Goes on top of DemoBench. Every value, limit and difference is made up. */
final readonly class DemoLabTrial
{
    public function __construct(private Updates $updates, private Team $team, private LabTrialDesk $desk, private TrialState $state) {}

    /** @param  string  $phone  Of the quality lead. Empty: somebody made up */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $phone): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => LabTrialDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $team = StaffMember::query()->oldest()->get();
        $tech = $team->firstOrFail(fn (StaffMember $m): bool => in_array('lab-technologist', $m->roles, true));
        $lead = $phone === '' ? $team->first(fn (StaffMember $m): bool => in_array('laboratory-quality-lead', $m->roles, true)) : null;

        if ($lead === null) {
            $lead = $this->team->invite(($phone === '' ? Phone::madeUp() : Phone::from($phone)), 'Thandi Maseko', ['laboratory-quality-lead'], $owner);
            $lead->update(['status' => 'active']);
        }

        $tests = LabTest::query()->whereIn('name', ['Sugar', 'Kidney and salts', 'Blood count'])->get()->keyBy('name');
        $today = $country->today();
        $trial = LabTrial::create(['system' => 'Old Lab System', 'from_on' => $today->copy()->subDays(15)->toDateString(), 'to_on' => $today->copy()->subDays(2)->toDateString(), 'least' => 20, 'made_by' => $owner->id]);
        $tests->each(fn (LabTest $t) => LabTrialTest::create(['trial_id' => $trial->id, 'test_id' => $t->id]));

        foreach (['Sugar' => ['plain', '0.2'], 'Kidney and salts' => ['share', '3'], 'Blood count' => ['share', '4']] as $name => [$kind, $amount]) {
            $this->desk->limits($tests[$name]->id, array_map(fn (array $p): array => ['part' => $p['key'], 'kind' => $kind, 'amount' => $amount], $tests[$name]->parts ?? []), 'DEMO: folder of the laboratory, page 12', $centre, $owner);
        }

        $patient = Patient::query()->orderBy('file_number')->firstOrFail();
        $order = LabOrder::create(['number' => (int) LabOrder::query()->max('number') + 1, 'patient_id' => $patient->id, 'about' => ['reason' => 'Control', 'prepare' => [], 'by' => 'patient', 'who' => ''], 'urgent' => false, 'in_app' => false, 'ordered_by' => $owner->id, 'key' => (string) str()->uuid()]);
        $nr = 0;

        for ($d = 15; $d >= 2; $d--) {
            foreach (['Sugar', 'Kidney and salts', 'Blood count', 'Sugar', 'Kidney and salts', 'Blood count'] as $i => $name) {
                $this->pair($trial, $tests[$name], $order, $patient, ++$nr, $d, $i, $tech, $lead, $country);
            }
        }

        // What waited for a second person since this morning is only compared too. The other system has not said anything yet.
        LabWork::query()->whereIn('test_id', $tests->pluck('id')->all())->where('state', 'typed')->get()->each(function (LabWork $w): void {
            $w->update(['state' => 'pilot']);
            $this->desk->ours($w);
        });
        // Only in the other system.
        $this->desk->put($trial, $tests['Kidney and salts'], 'OLD70412', array_map(fn (array $p): array => ['key' => $p['key'], 'value' => $p['ranges'][0]['low'], 'unit' => $p['unit']], $tests['Kidney and salts']->parts ?? []), 'file', $tech);
        $this->desk->sign($tests['Blood count']->id, $this->state->print($tests['Blood count'], true), 'DEMO: I looked at all of them', $centre, $lead);
    }

    private function pair(LabTrial $trial, LabTest $test, LabOrder $order, Patient $patient, int $nr, int $ago, int $slot, StaffMember $tech, StaffMember $lead, Country $country): void
    {
        $came = Carbon::now($country->timezone)->subDays($ago)->startOfDay()->setTime(8 + $slot, ($nr * 7) % 60)->utc();
        $code = 'DT'.str_pad((string) $nr, 5, '0', STR_PAD_LEFT);
        $sample = LabSample::create(['order_id' => $order->id, 'patient_id' => $patient->id, 'lab_id' => $test->lab_id, 'tests' => [$test->name], 'test_ids' => [$test->id], 'tube' => $test->tube, 'keep' => 'room', 'state' => 'here', 'code' => $code, 'taken_by' => $tech->id, 'taken_at' => $came->copy()->subMinutes(20), 'here_at' => $came]);
        $work = LabWork::create(['sample_id' => $sample->id, 'patient_id' => $patient->id, 'test_id' => $test->id, 'test' => $test->name, 'machine_id' => $test->machine_id, 'ordered_by' => $order->ordered_by, 'urgent' => false, 'careful' => false, 'came_at' => $came]);
        $ours = $theirs = [];

        foreach ($test->parts ?? [] as $i => $p) {
            $r = $p['ranges'][0];
            $digits = strlen(explode('.', $r['low'])[1] ?? '');
            // In the middle of the range, and each time a little different.
            $value = (float) $r['low'] + ((float) $r['high'] - (float) $r['low']) * (0.35 + (($nr * 3 + $i) % 7) / 20);
            $say = number_format($value, $digits, '.', '');
            $other = match (true) {
                // Hardly apart: high in one, usual in the other.
                $nr === 38 && $i === 0 => $r['high'],
                $nr === 53 && $i === 1 => number_format($value * 1.06, $digits, '.', ''),
                $nr % 9 === 4 && $i === 0 => number_format($value + 0.1, $digits, '.', ''),
                default => $say,
            };
            $nr === 38 && $i === 0 && $say = number_format((float) $r['high'] + 0.1, $digits, '.', '');
            $flag = (float) $say > (float) $r['high'] ? 'high' : '';
            $ours[] = ['key' => $p['key'], 'name' => $p['name'], 'unit' => $p['unit'], 'kind' => 'number', 'value' => $say, 'low' => $r['low'], 'high' => $r['high'], 'flag' => $flag];
            $theirs[] = ['key' => $p['key'], 'value' => $other, 'unit' => $p['unit']];
        }

        $result = new LabResult(['work_id' => $work->id, 'version' => 1, 'values' => $ours, 'machine_id' => $test->machine_id, 'typed_by' => $tech->id]);
        $result->setAttribute('created_at', $came->copy()->addMinutes(40));
        $result->save();
        $work->update(['state' => 'pilot', 'version' => 1, 'result_id' => $result->id, 'typed_by' => $tech->id, 'typed_at' => $came->copy()->addMinutes(40)]);
        $this->desk->ours($work);
        $row = $this->desk->put($trial, $test, $code, $theirs, 'file', $tech);
        $row === null || LabTrialRow::query()->whereKey($row->id)->update(['day' => $came->copy()->setTimezone($country->timezone)->toDateString()]);

        if ($nr === 53 && $row !== null) {
            $this->desk->answer($row->id, 'time', 'DEMO: tested again two hours later', false, LabTrialDesk::seen($row), $lead);
        }
    }
}
