<?php

declare(strict_types=1);

namespace App\Demo;

use App\Bills\BillSettings;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Identity\Phone;
use App\Lab\LabBook;
use App\Lab\LabOrder;
use App\Lab\LabPlace;
use App\Lab\LabSample;
use App\Lab\LabSetup;
use App\Lab\LabTest;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** Made-up laboratories, tests and tubes. The times and tubes are invented: they are no handbook. */
final readonly class DemoLab
{
    public function __construct(private Updates $updates, private Team $team, private PatientBook $patients, private LabSetup $setup, private LabBook $book) {}

    /** @param  string  $phone  Of a person who takes samples. Empty: nobody */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $phone): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => LabBook::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        BillSettings::current()->fill(['address' => "12 Main Road\nVanderbijlpark"])->save();
        // Only this package has the roles of a laboratory.
        $phone === '' || $centre->update(['package' => 'hospital']);
        $phone === '' || $this->team->invite(Phone::from($phone), 'Kabelo Mokoena', ['sample-collector'], $owner)->update(['status' => 'active']);
        $away = LabPlace::query()->where('name', 'Vaal Laboratory')->first() ?? $this->setup->place(null, 'Vaal Laboratory', false, '016 555 0140', true, $owner);
        $own = LabPlace::query()->where('name', 'Our own laboratory')->first() ?? $this->setup->place(null, 'Our own laboratory', true, '', true, $owner);
        $tests = [];

        foreach ([['Full blood count', $away, 'purple', 'room', 24, '', false], ['Sugar, fasting', $away, 'grey', 'room', 24, 'Eat nothing for 8 hours. Water is fine', false], ['Kidney test', $away, 'gold', 'cold', 48, '', false], ['Cholesterol', $away, 'gold', 'cold', 48, 'Eat nothing for 8 hours. Water is fine', false], ['Urine culture', $away, 'urine', 'cold', 24, 'Bring the first urine of the day', true], ['Urine strip', $own, 'urine', 'room', 2, '', false]] as [$name, $lab, $tube, $keep, $hours, $prepare, $alone]) {
            $tests[$name] = $this->test($lab, $name, $tube, $keep, $hours, $prepare, $alone, $country, $owner)->id;
        }

        $people = [];

        foreach ([['Karabo', 'Mahlangu', 'female', '1984-02-11'], ['Themba', 'Ngcobo', 'male', '1959-09-30'], ['Zodwa', 'Sibiya', 'female', '1971-12-05'], ['Andries', 'Fourie', 'male', '1966-07-19'], ['Imraan', 'Osman', 'male', '1990-10-22']] as [$first, $last, $sex, $born]) {
            // Another part of the demo may have brought this person.
            $people[] = Patient::query()->get()->first(fn (Patient $p): bool => $p->first_name === $first && $p->last_name === $last) ?? $this->patients->register(new PatientDetails($first, $last, $born, $sex, 'none', null, null, 'cash', null), [], 41, $owner);
        }

        $this->past($away, $people[4], $owner);
        $order = function (Patient $p, array $names, bool $urgent = false) use ($tests, $centre, $owner): array {
            $made = $this->book->order($p, ['tests' => array_values(array_intersect_key($tests, array_flip($names))), 'reason' => 'Tired for some weeks', 'urgent' => $urgent, 'in_app' => false, 'by' => 'patient', 'who' => '', 'sure' => true, 'key' => (string) str()->uuid()], $centre, $owner);

            return $made instanceof LabOrder ? array_values(LabSample::query()->where('order_id', $made->id)->get()->all()) : [];
        };
        $take = function (array $samples) use ($owner): void {
            foreach ($samples as $s) {
                $patient = Patient::query()->whereKey($s->patient_id)->sole();
                $this->book->check($patient, $patient->birth_date, [$s->id], $owner);
                $this->book->take($s, (string) $s->refresh()->code, false, $owner);
            }
        };
        $send = fn (array $samples, string $carrier) => $this->book->pack(array_values(array_map(fn (LabSample $s): string => $s->id, $samples)), $carrier, now()->addHours(3), (string) str()->uuid(), $owner);

        // To take: one of them is urgent.
        $order($people[0], ['Full blood count', 'Kidney test', 'Cholesterol'], true);
        $order($people[1], ['Sugar, fasting']);
        // Taken, waits for a bag.
        $take($ready = $order($people[2], ['Kidney test', 'Cholesterol']));
        // On the way, and late.
        $take($late = $order($people[3], ['Full blood count']));
        $bag = $send($late, 'Sipho of the courier');
        $bag->update(['sent_at' => now()->subHours(7), 'expected_at' => now()->subHours(3)]);
        $late[0]->update(['taken_at' => now()->subHours(8), 'due_at' => now()->addHours(16)]);
        // Refused by the laboratory.
        $take($bad = $order($people[4], ['Full blood count']));
        $send($bad, 'Sipho of the courier');
        $this->book->answer($bad[0], 'refused', 'clot', '', 'Vaal Laboratory: Nomsa Dube');
    }

    private function test(LabPlace $lab, string $name, string $tube, string $keep, int $hours, string $prepare, bool $alone, Country $country, StaffMember $me): LabTest
    {
        return $this->setup->test(null, ['lab_id' => $lab->id, 'name' => $name, 'tube' => $tube, 'keep' => $keep, 'hours' => $hours, 'prepare' => $prepare, 'alone' => $alone, 'active' => true], $country, $me);
    }

    /** Six months of tubes, written straight to the table: nobody can take a sample in the past. */
    private function past(LabPlace $lab, Patient $patient, StaffMember $owner): void
    {
        $order = LabOrder::create(['number' => (int) LabOrder::query()->max('number') + 1, 'patient_id' => $patient->id, 'about' => ['reason' => 'Yearly check', 'prepare' => [], 'by' => 'patient', 'who' => ''], 'urgent' => false, 'in_app' => false, 'ordered_by' => $owner->id, 'key' => (string) str()->uuid()]);

        for ($i = 1; $i <= 46; $i++) {
            $at = now()->subDays($i * 3 + 14);
            $why = [7 => 'clot', 13 => 'label', 19 => 'clot', 28 => 'little', 34 => 'late', 41 => 'clot'][$i] ?? null;
            LabSample::create(['order_id' => $order->id, 'patient_id' => $patient->id, 'lab_id' => $lab->id, 'tests' => ['Kidney test'], 'tube' => 'gold', 'keep' => 'cold', 'hours' => 48, 'state' => $why === null ? 'here' : 'refused', 'code' => 'OLD'.str_pad((string) $i, 7, '0', STR_PAD_LEFT), 'taken_by' => $owner->id, 'taken_at' => $at, 'due_at' => $at->copy()->addHours(48), 'here_at' => $at->copy()->addHours(5), 'refusal' => $why, 'ended_at' => $why === null ? null : $at->copy()->addHours(6), 'settled' => $why !== null]);
        }
    }
}
