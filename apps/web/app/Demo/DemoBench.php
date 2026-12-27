<?php

declare(strict_types=1);

namespace App\Demo;

use App\Bills\BillSettings;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Identity\Phone;
use App\Lab\LabBench;
use App\Lab\LabBook;
use App\Lab\LabMachine;
use App\Lab\LabMachineCheck;
use App\Lab\LabOrder;
use App\Lab\LabPlace;
use App\Lab\LabResult;
use App\Lab\LabSample;
use App\Lab\LabSetup;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\Lab\MachineDesk;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** An own laboratory in the middle of a morning. Every range, limit and value is invented and fits no real laboratory. */
final readonly class DemoBench
{
    public function __construct(private Updates $updates, private Team $team, private PatientBook $patients, private LabSetup $setup, private LabBook $book, private LabBench $bench, private MachineDesk $machines) {}

    /** @param  string  $phone  Of a technologist. Empty: somebody made up */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $phone): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");

        foreach ([LabBook::UPDATE, LabBench::UPDATE] as $key) {
            $row = Update::query()->firstOrNew(['key' => $key], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
            $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        }

        $this->updates->forget();
        BillSettings::current()->fill(['address' => "12 Main Road\nVanderbijlpark"])->save();
        // Only this package has the roles of a laboratory.
        $centre->update(['package' => 'hospital']);
        $tech = $this->team->invite(Phone::from($phone === '' ? '06'.random_int(10_000_000, 99_999_999) : $phone), 'Refilwe Tau', ['lab-technologist'], $owner);
        $tech->update(['status' => 'active']);
        $lab = $this->setup->place(null, 'Our own laboratory', true, '', true, $owner);
        $levels = [['key' => null, 'name' => 'Low control', 'unit' => 'mmol/l', 'low' => '2.8', 'high' => '3.2'], ['key' => null, 'name' => 'High control', 'unit' => 'mmol/l', 'low' => '5.8', 'high' => '6.2']];
        $chemistry = $this->machines->save(null, ['name' => 'Chemistry analyser', 'hours' => 24, 'levels' => $levels, 'active' => true], $owner);
        $blood = $this->machines->save(null, ['name' => 'Blood cell counter', 'hours' => 24, 'levels' => [['key' => null, 'name' => 'Haemoglobin control', 'unit' => 'g/dl', 'low' => '11.6', 'high' => '12.4']], 'active' => true], $owner);
        $number = fn (string $name, string $unit, string $low, string $high, string $callLow = '', string $callHigh = '', string $most = ''): array => ['name' => $name, 'unit' => $unit, 'kind' => 'number', 'least' => '0', 'most' => $most, 'ranges' => [['sex' => 'any', 'from' => 0, 'to' => null, 'low' => $low, 'high' => $high, 'callLow' => $callLow, 'callHigh' => $callHigh]]];
        $tests = [
            'Kidney and salts' => $this->test($lab, 'Kidney and salts', 'gold', [$number('Potassium', 'mmol/l', '3.5', '5.1', '2.5', '6.5', '12'), $number('Sodium', 'mmol/l', '136', '145', '120', '160', '200'), $number('Creatinine', 'umol/l', '49', '90', '', '', '2000')], $chemistry, 60, false, $country, $owner),
            'Sugar' => $this->test($lab, 'Sugar', 'grey', [$number('Sugar', 'mmol/l', '3.9', '6.0', '2.5', '20', '60')], $chemistry, 45, false, $country, $owner),
            'Blood count' => $this->test($lab, 'Blood count', 'purple', [$number('Haemoglobin', 'g/dl', '12.0', '15.0', '7', '20', '25'), $number('White cells', 'x10^9/l', '4.0', '10.0', '1', '50', '300'), $number('Platelets', 'x10^9/l', '150', '400', '20', '1000', '3000')], $blood, 60, false, $country, $owner),
            'HIV test' => $this->test($lab, 'HIV test', 'red', [['name' => 'Answer', 'unit' => '', 'kind' => 'pick', 'words' => [['word' => 'Not found', 'flag' => ''], ['word' => 'Found', 'flag' => 'odd'], ['word' => 'Not clear', 'flag' => 'odd']]]], null, 90, true, $country, $owner),
        ];
        $people = [];

        foreach ([['Karabo', 'Mahlangu', 'female', '1984-02-11'], ['Themba', 'Ngcobo', 'male', '1959-09-30'], ['Zodwa', 'Sibiya', 'female', '1971-12-05'], ['Andries', 'Fourie', 'male', '1966-07-19'], ['Imraan', 'Osman', 'male', '1990-10-22'], ['Lindiwe', 'Mthembu', 'female', '1995-05-14']] as [$first, $last, $sex, $born]) {
            $people[] = $this->patients->register(new PatientDetails($first, $last, $born, $sex, 'none', null, null, 'cash', null), [], 41, $owner);
        }

        $this->checks($chemistry, $tech, 0.0);
        $this->checks($blood, $tech, 9.0);
        // The counter was checked yesterday morning only, so today it needs one.
        $this->past($tests['Sugar'], $chemistry, $people[5], $owner, $tech);
        $in = fn (Patient $p, string $test, int $minutes, bool $urgent = false): LabWork => $this->tube($p, $tests[$test], $minutes, $urgent, $centre, $owner);
        $type = function (LabWork $w, array $values, string $words = '') use ($tests, $tech): void {
            $keys = array_column($tests[$w->test]->parts ?? [], 'key');
            $this->bench->type($w, array_combine($keys, $values), $words, '', false, $w->version, $tech);
        };
        // Released, and it cannot wait.
        $type($call = $in($people[1], 'Kidney and salts', 70), ['6.9', '138', '212']);
        $this->bench->release($call->refresh(), [], 1, $centre, $owner);
        // Typed, waits for the second person.
        $type($in($people[0], 'Sugar', 40), ['9.4']);
        // To test: one of them urgent, and two wait for the counter.
        $in($people[3], 'Kidney and salts', 12, true);
        $in($people[2], 'Sugar', 55);
        $in($people[4], 'Blood count', 30);
        $in($people[0], 'Blood count', 18);
    }

    /** Ordered, taken and brought in, some minutes ago. */
    public function tube(Patient $p, LabTest $test, int $minutes, bool $urgent, Centre $centre, StaffMember $owner): LabWork
    {
        $made = $this->book->order($p, ['tests' => [$test->id], 'reason' => 'Tired and thirsty for some days', 'urgent' => $urgent, 'in_app' => false, 'by' => 'patient', 'who' => '', 'sure' => true, 'talked' => true, 'key' => (string) str()->uuid()], $centre, $owner);
        $s = LabSample::query()->where('order_id', $made instanceof LabOrder ? $made->id : '')->sole();
        $this->book->check(Patient::query()->whereKey($p->id)->sole(), $p->birth_date, [$s->id], $owner, 'said');
        $this->book->take($s, (string) $s->refresh()->code, false, $owner);
        $this->book->answer($s, 'here', '', '', $owner->name);
        $w = LabWork::query()->where('sample_id', $s->id)->sole();
        $came = now()->subMinutes($minutes);
        $s->refresh()->update(['taken_at' => $came->copy()->subMinutes(20), 'here_at' => $came]);
        $w->update(['came_at' => $came, 'due_at' => $came->copy()->addMinutes((int) $test->ready_minutes)]);

        return $w;
    }

    /** @param  list<array<string, mixed>>  $parts */
    private function test(LabPlace $lab, string $name, string $tube, array $parts, ?LabMachine $machine, int $minutes, bool $careful, Country $country, StaffMember $me): LabTest
    {
        $test = $this->setup->test(null, ['lab_id' => $lab->id, 'name' => $name, 'tube' => $tube, 'keep' => 'room', 'hours' => 4, 'prepare' => '', 'alone' => false, 'active' => true, 'careful' => $careful], $country, $me);
        $this->setup->parts($test, $parts, $minutes, $machine?->id, $country, $me);

        return $test->refresh();
    }

    /** Two weeks of checks, the last one some hours ago. */
    private function checks(LabMachine $machine, StaffMember $tech, float $late): void
    {
        for ($d = 14; $d >= 0; $d--) {
            $values = array_map(function (array $l) use ($d): array {
                $value = ((float) $l['low'] + (float) $l['high']) / 2 + sin($d * 1.7) * ((float) $l['high'] - (float) $l['low']) * 0.32;

                return [...$l, 'value' => number_format($value, 2, '.', ''), 'ok' => true];
            }, $machine->levels);
            $check = new LabMachineCheck(['machine_id' => $machine->id, 'kind' => 'check', 'ok' => true, 'values' => $values, 'done_by' => $tech->id]);
            $check->setAttribute('created_at', now()->subDays($d)->subMinutes(120 + (int) ($late * 180)));
            $check->save();
        }
    }

    /** What went out in the last days, written straight to the tables: nobody can release something in the past. */
    private function past(LabTest $test, LabMachine $machine, Patient $patient, StaffMember $owner, StaffMember $tech): void
    {
        $order = LabOrder::create(['number' => 1, 'patient_id' => $patient->id, 'about' => ['reason' => 'Yearly check', 'prepare' => [], 'by' => 'patient', 'who' => ''], 'urgent' => false, 'in_app' => false, 'ordered_by' => $owner->id, 'key' => (string) str()->uuid()]);
        $part = ($test->parts ?? [])[0];

        for ($i = 1; $i <= 34; $i++) {
            $came = Carbon::now()->subDays(1 + intdiv($i * 7, 19))->subMinutes(($i * 37) % 240);
            $out = $came->copy()->addMinutes(28 + ($i * 13) % 40);
            $sample = LabSample::create(['order_id' => $order->id, 'patient_id' => $patient->id, 'lab_id' => $test->lab_id, 'tests' => [$test->name], 'test_ids' => [$test->id], 'tube' => 'grey', 'keep' => 'room', 'state' => 'here', 'code' => 'PAST'.str_pad((string) $i, 6, '0', STR_PAD_LEFT), 'taken_by' => $owner->id, 'taken_at' => $came->copy()->subMinutes(20), 'here_at' => $came]);
            $work = LabWork::create(['sample_id' => $sample->id, 'patient_id' => $patient->id, 'test_id' => $test->id, 'test' => $test->name, 'machine_id' => $machine->id, 'ordered_by' => $owner->id, 'urgent' => false, 'careful' => false, 'came_at' => $came]);
            $result = new LabResult(['work_id' => $work->id, 'version' => 1, 'values' => [['key' => $part['key'], 'name' => $part['name'], 'unit' => $part['unit'], 'kind' => 'number', 'value' => number_format(4.6 + ($i % 7) / 10, 1, '.', ''), 'low' => '3.9', 'high' => '6.0', 'flag' => '']], 'machine_id' => $machine->id, 'typed_by' => $tech->id]);
            $result->setAttribute('created_at', $out);
            $result->save();
            $work->update(['state' => 'out', 'version' => 1, 'result_id' => $result->id, 'typed_by' => $tech->id, 'typed_at' => $out, 'released_id' => $result->id, 'released_at' => $out, 'first_out_at' => $out, 'told_at' => $out->copy()->addHour(), 'seen_at' => $out->copy()->addHour(), 'seen_by' => $owner->id, ...($i % 11 === 0 ? ['called_at' => $out->copy()->addMinutes(6 + $i % 5), 'call' => 'done'] : [])]);
        }
    }
}
