<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Phone;
use App\Lab\LabBench;
use App\Lab\LabPhrase;
use App\Lab\LabSign;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\Lab\Signatures;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Safety\WorkPaper;
use App\Updates\Update;
use App\Updates\Updates;

/** The desk of a pathologist, on top of the made-up laboratory. Every value is invented. */
final readonly class DemoSigning
{
    public function __construct(private Updates $updates, private Team $team, private PatientBook $patients, private DemoBench $demo, private LabBench $bench) {}

    public function fill(Centre $centre, StaffMember $owner, string $phone): void
    {
        $row = Update::query()->firstOrNew(['key' => Signatures::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $doctor = $this->team->invite(Phone::from($phone === '' ? '06'.random_int(10_000_000, 99_999_999) : $phone), 'Anika van Wyk', ['pathologist'], $owner);
        $doctor->update(['status' => 'active']);
        WorkPaper::create(['staff_member_id' => $doctor->id, 'kind' => 'hpcsa', 'number' => 'MP 0000001', 'ends_on' => now()->addMonths(9)->toDateString()]);
        $tech = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => in_array('lab-technologist', $m->roles, true));

        foreach ([['Repeat', 'Please repeat this test in two weeks.'], ['Clotted', 'The blood was a little clotted. If it does not fit, please send a new tube.'], ['Fits', 'This fits the results from before.']] as [$title, $words]) {
            LabPhrase::create(['title' => $title, 'words' => $words, 'made_by' => $doctor->id]);
        }

        $test = function (string $name, string $signer): LabTest {
            $test = LabTest::query()->where('name', $name)->sole();
            $test->update(['signer' => $signer, 'grouped' => true, 'parts' => array_map(fn (array $p): array => [...$p, 'jump' => '40'], $test->parts ?? [])]);

            return $test;
        };
        [$sugar, $salts] = [$test('Sugar', 'any'), $test('Kidney and salts', 'pathologist')];
        $minutes = 62;

        foreach ([['Nomsa', 'Dlamini', '1979-03-14', $sugar, ['5.1'], ''], ['Pieter', 'Botha', '1962-11-02', $sugar, ['4.8'], ''], ['Ayanda', 'Zulu', '1988-06-21', $sugar, ['5.6'], ''], ['Fatima', 'Patel', '1993-01-30', $sugar, ['4.4'], ''], ['Johan', 'Smit', '1955-08-08', $sugar, ['5.9'], ''], ['Palesa', 'Mokoena', '2001-04-17', $sugar, ['5.0'], ''],
            ['Bongani', 'Nkosi', '1970-09-09', $salts, ['4.3', '140', '82'], ''], ['Sarah', 'Jacobs', '1984-12-24', $salts, ['4.6', '138', '71'], ''], ['Thabo', 'Molefe', '1949-05-05', $salts, ['5.6', '133', '148'], ''], ['Grace', 'Naidoo', '1967-07-27', $sugar, ['5.3'], 'The tube was half full'], ['Vusi', 'Mabaso', '1958-10-13', $salts, ['7.1', '131', '402'], '']] as [$first, $last, $born, $of, $values, $words]) {
            $person = $this->patients->register(new PatientDetails($first, $last, $born, 'female', 'none', null, null, 'cash', null), [], 41, $owner);
            $work = $this->demo->tube($person, $of, $minutes, false, $centre, $owner);
            $this->bench->type($work, array_combine(array_column($of->parts ?? [], 'key'), $values), $words, '', false, 0, $tech);
            $work->refresh()->update(['typed_at' => now()->subMinutes(max(3, $minutes - 24))]);
            $minutes -= 4;

            // It could not wait for the pathologist. Somebody was reached.
            if ($last === 'Mabaso') {
                $this->bench->release($work, [], 1, $centre, $owner);
                $this->bench->told($work, $owner->name, 'phone', true, true, $owner);
            }
        }

        // The last two weeks, so that the chart says something.
        foreach (LabWork::query()->where('state', 'out')->where('released_at', '<', now()->subHours(12))->get() as $i => $work) {
            $work->update(['typed_at' => $work->released_at?->copy()->subMinutes(9 + $i % 14)]);
            $sign = new LabSign(['work_id' => $work->id, 'result_id' => (string) $work->released_id, 'kind' => 'sign', 'group_id' => $i % 3 === 0 ? null : $work->id, 'signed_by' => $doctor->id, 'name' => $doctor->name, 'paper' => 'MP 0000001', 'pathologist' => true]);
            $sign->setAttribute('created_at', $work->released_at);
            $sign->save();
        }
    }
}
