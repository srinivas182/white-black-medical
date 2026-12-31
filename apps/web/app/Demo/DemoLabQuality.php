<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Identity\Phone;
use App\Lab\LabMachine;
use App\Lab\LabMachineCheck;
use App\Lab\LabOrder;
use App\Lab\LabResult;
use App\Lab\LabSample;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\LabQuality\FixDesk;
use App\LabQuality\LabFix;
use App\LabQuality\LabMethodVersion;
use App\LabQuality\MethodDesk;
use App\Patients\Patient;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Two months of a laboratory that gets better. Goes on top of DemoBench. Every value, method and mistake is made up. */
final readonly class DemoLabQuality
{
    public function __construct(private Updates $updates, private Team $team, private FixDesk $fixes, private MethodDesk $methods) {}

    /** @param  string  $phone  Of the quality lead. Empty: somebody made up */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $phone): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => FixDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $lead = $this->team->invite(($phone === '' ? Phone::madeUp() : Phone::from($phone)), 'Thandi Maseko', ['laboratory-quality-lead'], $owner);
        $second = $this->team->invite(Phone::madeUp(), 'Pule Radebe', ['lab-technologist'], $owner);
        array_map(fn (StaffMember $m): bool => $m->update(['status' => 'active']), [$lead, $second]);
        $tech = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => in_array('lab-technologist', $m->roles, true) && $m->id !== $second->id);
        $tests = LabTest::query()->with('lab')->get()->keyBy('name');
        $patient = Patient::query()->orderBy('file_number')->firstOrFail();
        $zone = $country->timezone;
        $order = LabOrder::create(['number' => (int) LabOrder::query()->max('number') + 1, 'patient_id' => $patient->id, 'about' => ['reason' => 'Control', 'prepare' => [], 'by' => 'patient', 'who' => ''], 'urgent' => false, 'in_app' => false, 'ordered_by' => $owner->id, 'key' => (string) str()->uuid()]);
        $codes = 0;
        $wrong = [];

        // Eight weeks: slow in the middle of the morning, and better from the fifth week on.
        for ($d = 55; $d >= 1; $d--) {
            $day = Carbon::now($zone)->subDays($d)->startOfDay();

            // Refused tubes belong to the story too, also when one falls on a Sunday.
            if (in_array($d, [24, 11, 5], true)) {
                LabSample::create(['order_id' => $order->id, 'patient_id' => $patient->id, 'lab_id' => $tests['Blood count']->lab_id, 'tests' => ['Blood count'], 'test_ids' => [$tests['Blood count']->id], 'tube' => 'purple', 'keep' => 'room', 'state' => 'refused', 'refusal' => $d === 11 ? 'label' : 'clot', 'settled' => true, 'code' => "DQR{$d}", 'taken_by' => $owner->id, 'taken_at' => $day->copy()->setTime(9, 0)->utc(), 'ended_at' => $day->copy()->setTime(9, 40)->utc()]);
            }

            // The days with a story are always there, also when one falls on a weekend.
            $story = in_array($d, [22, 16, 9, 3], true);

            if ($day->isSunday() && ! $story) {
                continue;
            }

            foreach (range(1, $day->isWeekend() && ! $story ? 2 : 5) as $i) {
                $name = ['Sugar', 'Kidney and salts', 'Blood count', 'Sugar', 'Kidney and salts'][($d + $i) % 5];
                $test = $tests[$name];
                $hour = [8, 9, 10, 11, 14][$i - 1];
                $came = $day->copy()->setTime($hour, ($d * 7 + $i * 11) % 60)->utc();
                $busy = in_array($hour, [9, 10], true) ? 1.25 : 0.72;
                $took = (int) round((int) $test->ready_minutes * $busy * (0.72 + (($d * 13 + $i * 5) % 10) / 20) * ($d > 28 ? 1.15 : 0.86));
                $out = $came->copy()->addMinutes($took);
                $sample = LabSample::create(['order_id' => $order->id, 'patient_id' => $patient->id, 'lab_id' => $test->lab_id, 'tests' => [$name], 'test_ids' => [$test->id], 'tube' => $test->tube, 'keep' => 'room', 'state' => 'here', 'code' => 'DQ'.str_pad((string) (++$codes), 5, '0', STR_PAD_LEFT), 'taken_by' => $owner->id, 'taken_at' => $came->copy()->subMinutes(20), 'here_at' => $came]);
                $work = LabWork::create(['sample_id' => $sample->id, 'patient_id' => $patient->id, 'test_id' => $test->id, 'test' => $name, 'machine_id' => $test->machine_id, 'ordered_by' => $owner->id, 'urgent' => false, 'careful' => false, 'came_at' => $came, 'due_at' => $came->copy()->addMinutes((int) $test->ready_minutes)]);
                $result = $this->result($work, $test, 1, null, $tech, $out);
                $work->update(['state' => 'out', 'version' => 1, 'result_id' => $result->id, 'typed_by' => $tech->id, 'typed_at' => $out, 'released_id' => $result->id, 'released_at' => $out, 'first_out_at' => $out, 'flag' => '', 'seen_at' => $out->copy()->addHour(), 'seen_by' => $owner->id]);

                if (in_array([$d, $i], [[22, 2], [16, 3], [9, 2], [3, 1]], true)) {
                    $wrong[] = $new = $this->result($work, $test, 2, [22 => 'Typed 41 for 4.1', 16 => 'The tube of the neighbour was read', 9 => 'Typed in the wrong line', 3 => 'Comma in the wrong place'][$d], $tech, $out->copy()->addHours(2));
                    $work->update(['version' => 2, 'result_id' => $new->id, 'released_id' => $new->id, 'released_at' => $out->copy()->addHours(2), 'seen_at' => $d === 3 ? null : $out->copy()->addHours(3), 'seen_by' => $d === 3 ? null : $owner->id]);
                }
            }
        }

        $machine = LabMachine::query()->where('name', 'Chemistry analyser')->sole();
        $check = new LabMachineCheck(['machine_id' => $machine->id, 'kind' => 'check', 'ok' => false, 'values' => array_map(fn (array $l, int $i): array => [...$l, 'value' => $i === 0 ? '3.6' : '6.0', 'ok' => $i !== 0], $machine->levels, array_keys($machine->levels)), 'words' => 'New liquid put in, then checked again', 'done_by' => $tech->id]);
        $check->setAttribute('created_at', now()->subDays(12)->subMinutes(200));
        $check->save();
        $this->repairs($wrong, $check, $tests, $centre, $country, $lead, $tech, $owner);
        $this->books($tests, $centre, $country, $lead, $tech, $second, $owner);
    }

    /**
     * @param  list<LabResult>  $wrong
     * @param  Collection<array-key, LabTest>  $tests
     */
    private function repairs(array $wrong, LabMachineCheck $check, Collection $tests, Centre $centre, Country $country, StaffMember $lead, StaffMember $tech, StaffMember $owner): void
    {
        $day = fn (int $in): string => $country->today()->addDays($in)->toDateString();
        $key = fn (): string => (string) str()->uuid();
        $closed = $this->fixes->open('machine', (string) $check->id, 'The analyser has to be right from the first check', $tech->id, $day(2), $key(), $centre, $lead);
        $this->fixes->plan($closed->id, 'tool', 'The liquid was open for too long', 'Write the day on the bottle, and change it each Monday', $tech);
        $this->fixes->done($closed->id, 'Eleven checks in a row were good. Every bottle has its day', $tech);
        $this->fixes->judge($closed->id, true, 'I looked at the bottles', $lead);
        $this->old($closed, 11, 9, 1);
        $proof = $this->fixes->open('late', $tests['Sugar']->id, 'Sugar has to be in time in the morning', $tech->id, $day(3), $key(), $centre, $lead);
        $this->fixes->plan($proof->id, 'rush', 'All tubes came at 9, and one person typed', 'Two people from 9 to 11, sugar first', $tech);
        $this->fixes->done($proof->id, 'Since two people work from 9 to 11, nearly every sugar is in time', $tech);
        $this->old($proof, 29, 26, null);
        $doing = $this->fixes->open('correction', $wrong[2]->id, 'No value in the wrong line again', $tech->id, $day(5), $key(), $centre, $lead);
        $this->fixes->plan($doing->id, 'paper', 'Two values look the same on the screen of the machine', 'Read both names aloud before typing', $tech);
        $this->fixes->open('correction', $wrong[1]->id, 'Every tube is compared with the list', $lead->id, $day(7), $key(), $centre, $lead);
    }

    /** @param  Collection<array-key, LabTest>  $tests */
    private function books(Collection $tests, Centre $centre, Country $country, StaffMember $lead, StaffMember $tech, StaffMember $second, StaffMember $owner): void
    {
        $write = fn (?string $id, string $name, array $for, string $words, string $changed): LabMethodVersion => $this->methods->save($id, $name, array_values(array_map(fn (string $t): string => $tests[$t]->id, $for)), $words, $changed, null, false, $lead);
        $in = fn (int $months): string => $country->today()->addMonths($months)->toDateString();
        $sugar = $write(null, 'Sugar in blood', ['Sugar'], "Demo text, not for real work.\n1. Compare name and birth date on the tube with the list.\n2. Look if the machine has a good check of today.\n3. Put the tube into the machine.", '');
        $this->methods->approve($sugar->id, $sugar->print(), $in(12), $centre, $owner);
        array_map(fn (StaffMember $m) => $this->methods->read($sugar->id, $m), [$lead, $tech, $second]);
        $next = $write($sugar->method_id, 'Sugar in blood', ['Sugar'], "Demo text, not for real work.\n1. Compare name and birth date on the tube with the list.\n2. Look if the machine has a good check of today.\n3. Put the tube into the machine.\n4. Read name and value aloud before you type.", 'Step 4 is new: read name and value aloud');
        $this->methods->approve($next->id, $next->print(), $in(12), $centre, $owner);
        $this->methods->read($next->id, $second);
        $salts = $write(null, 'Kidney and salts', ['Kidney and salts'], "Demo text, not for real work.\n1. Look if the tube is clear.\n2. Start with urgent tubes.", '');
        $this->methods->approve($salts->id, $salts->print(), $in(1), $centre, $owner);
        array_map(fn (StaffMember $m) => $this->methods->read($salts->id, $m), [$lead, $tech, $second]);
        $salts->update(['valid_until' => $country->today()->addDays(12)->toDateString()]);
        $write(null, 'When a tube has no label', [], "Demo text, not for real work.\n1. Do not test it.\n2. Refuse it, and call the ward.", '');
    }

    private function result(LabWork $work, LabTest $test, int $version, ?string $reason, StaffMember $tech, Carbon $at): LabResult
    {
        $values = array_map(fn (array $p): array => ['key' => $p['key'], 'name' => $p['name'], 'unit' => $p['unit'], 'kind' => 'number', 'value' => $p['ranges'][0]['low'], 'low' => $p['ranges'][0]['low'], 'high' => $p['ranges'][0]['high'], 'flag' => ''], $test->parts ?? []);
        $result = new LabResult(['work_id' => $work->id, 'version' => $version, 'values' => $values, 'reason' => $reason, 'machine_id' => $test->machine_id, 'typed_by' => $tech->id]);
        $result->setAttribute('created_at', $at);
        $result->save();

        return $result;
    }

    /** As if it began some days ago. */
    private function old(LabFix $fix, int $made, int $done, ?int $closed): void
    {
        $fix->refresh()->forceFill(['created_at' => now()->subDays($made), 'done_at' => now()->subDays($done), 'closed_at' => $closed === null ? null : now()->subDays($closed)])->save();
    }
}
