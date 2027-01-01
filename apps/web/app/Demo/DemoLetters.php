<?php

declare(strict_types=1);

namespace App\Demo;

use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Identity\Account;
use App\Identity\Phone;
use App\Lab\LabBench;
use App\Lab\LabOrder;
use App\Lab\LabResult;
use App\Lab\LabSample;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Plain\PlainDesk;
use App\Plain\PlainPhrase;
use App\Plain\ResultLetter;
use App\Plain\ResultTalk;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Carbon;

/** Results that patients see in plain words. Goes on top of DemoBench. Every value and every explanation is made up, and no doctor has read one. */
final readonly class DemoLetters
{
    public function __construct(private Updates $updates, private PatientBook $patients, private DemoBench $bench, private LabBench $lab, private PlainDesk $desk) {}

    /** @param  string  $phone  Of a patient */
    public function fill(Centre $centre, StaffMember $owner, string $phone): void
    {
        $row = Update::query()->firstOrNew(['key' => PlainDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $tests = LabTest::query()->get()->keyBy('name');
        $tech = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => in_array('lab-technologist', $m->roles, true));
        $about = [
            'Sugar' => ['How much sugar is in your blood at this moment. Food, drinks and stress change it.', []],
            'Kidney and salts' => ['How well your kidneys clean the blood, and if the salts are in balance.', ['Creatinine' => 'Waste that the kidneys take out. More of it can mean that they work slower.', 'Potassium' => 'A salt that muscles and the heart need.', 'Sodium' => 'A salt that keeps the water in the body in balance.']],
        ];

        foreach ($about as $name => [$words, $values]) {
            $keys = array_column($tests[$name]->parts ?? [], 'key', 'name');
            $this->desk->describe($tests[$name], $words, array_combine(array_map(fn (string $n): string => $keys[$n], array_keys($values)), $values), $owner);
        }

        foreach (['All good' => 'All values are as they should be. Go on as before.', 'Drink water' => 'Drink enough water, about 8 glasses a day.', 'Again' => 'We test it once more to be sure. This is normal, and no reason to worry.'] as $title => $words) {
            PlainPhrase::create(['title' => $title, 'words' => $words, 'made_by' => $owner->id]);
        }

        // Together with care programmes there is a Zanele Dube already.
        [$first, $last, $born] = Patient::query()->get()->contains(fn (Patient $p): bool => $p->first_name === 'Zanele') ? ['Nomsa', 'Zwane', '1987-08-03'] : ['Zanele', 'Dube', '1991-04-17'];
        $zanele = $this->patients->register(new PatientDetails($first, $last, $born, 'female', 'none', null, (string) Phone::from($phone), 'cash', null, 'yes'), [], 40, $owner);
        $person = Account::forPhone(Phone::from($phone))->people()->firstOrCreate(['relation' => 'self'], ['first_name' => $first, 'last_name' => $last, 'birth_date' => $born]);
        CareLink::create(['person_id' => $person->id, 'for_centre_id' => $centre->id, 'patient_id' => $zanele->id, 'checked_at' => now(), 'sees_all' => true]);

        // The sugar of one year, better each time.
        foreach ([[330, '7.8', 'talk', 'again'], [240, '7.1', 'talk', 'again'], [150, '6.6', 'small', 'again']] as [$days, $value, $head, $next]) {
            $letter = $this->past($tests['Sugar'], $zanele, $value, $days, $head, $next, 'Your sugar is a little high. Less sweet drinks, and walk half an hour each day.', $owner, $tech);
            $letter->update(['opened_at' => $letter->created_at->copy()->addHours(3), 'clear_at' => $letter->created_at->copy()->addHours(3)]);
        }

        $new = $this->past($tests['Sugar'], $zanele, '5.7', 0, 'well', 'again', "Very good. Your sugar is back inside the usual range. Go on with the walks and without sweet drinks.\nWe look again in 6 months.", $owner, $tech);
        $new->update(['next_on' => now()->addMonths(6)->toDateString()]);

        // For others: one asks, one has not opened it.
        $people = Patient::query()->get()->keyBy('first_name');
        $asked = $this->past($tests['Sugar'], $people['Karabo'], '6.4', 1, 'small', 'none', 'A little above the usual range. Eat as we said, and do not worry.', $owner, $tech);
        ResultTalk::create(['work_id' => $asked->work_id, 'letter_id' => $asked->id, 'side' => 'patient', 'words' => 'Can I still eat fruit in the morning?', 'name' => 'Karabo', 'key' => (string) str()->uuid()]);
        $asked->update(['opened_at' => now()->subHours(5), 'asked_at' => now()->subHours(5)]);
        $this->past($tests['Sugar'], $people['Imraan'], '9.8', 4, 'talk', 'come', 'Your sugar is high. Please come this week, so that we can look at it together.', $owner, $tech);

        // One that everybody forgot.
        LabWork::query()->whereNotNull('told_at')->where('released_at', '<', now()->subDays(8))->orderBy('released_at')->firstOrFail()->update(['told_at' => null]);

        // Released just now, and waits for the doctor.
        $work = $this->bench->tube($zanele, $tests['Kidney and salts'], 65, false, $centre, $owner);
        $this->lab->type($work, array_combine(array_column($tests['Kidney and salts']->parts ?? [], 'key'), ['4.4', '140', '97']), '', '', false, $work->version, $tech);
        $this->lab->release($work->refresh(), [], 1, $centre, $owner);
    }

    /** Written straight to the tables: nobody can show something in the past. */
    private function past(LabTest $test, Patient $p, string $value, int $days, string $head, string $next, string $advice, StaffMember $owner, StaffMember $tech): ResultLetter
    {
        $out = Carbon::now()->subDays($days)->subMinutes(95);
        $part = ($test->parts ?? [])[0];
        $order = LabOrder::create(['number' => (int) LabOrder::query()->max('number') + 1, 'patient_id' => $p->id, 'about' => ['reason' => 'Control', 'prepare' => [], 'by' => 'patient', 'who' => ''], 'urgent' => false, 'in_app' => false, 'ordered_by' => $owner->id, 'key' => (string) str()->uuid()]);
        $sample = LabSample::create(['order_id' => $order->id, 'patient_id' => $p->id, 'lab_id' => $test->lab_id, 'tests' => [$test->name], 'test_ids' => [$test->id], 'tube' => 'grey', 'keep' => 'room', 'state' => 'here', 'code' => 'PLAIN'.str_pad((string) $order->number, 5, '0', STR_PAD_LEFT), 'taken_by' => $owner->id, 'taken_at' => $out->copy()->subHour(), 'here_at' => $out->copy()->subMinutes(50)]);
        $work = LabWork::create(['sample_id' => $sample->id, 'patient_id' => $p->id, 'test_id' => $test->id, 'test' => $test->name, 'machine_id' => $test->machine_id, 'ordered_by' => $owner->id, 'urgent' => false, 'careful' => false, 'came_at' => $out->copy()->subMinutes(50)]);
        $flag = (float) $value > 6.0 ? 'high' : '';
        $result = new LabResult(['work_id' => $work->id, 'version' => 1, 'values' => [['key' => $part['key'], 'name' => $part['name'], 'unit' => $part['unit'], 'kind' => 'number', 'value' => $value, 'low' => '3.9', 'high' => '6.0', 'flag' => $flag]], 'machine_id' => $test->machine_id, 'typed_by' => $tech->id]);
        $result->setAttribute('created_at', $out);
        $result->save();
        $work->update(['state' => 'out', 'version' => 1, 'result_id' => $result->id, 'typed_by' => $tech->id, 'typed_at' => $out, 'released_id' => $result->id, 'released_at' => $out, 'first_out_at' => $out, 'flag' => $flag === '' ? '' : 'odd', 'seen_at' => $out, 'seen_by' => $owner->id, 'shown_id' => $result->id, 'shown_at' => $out, 'shown_by' => $owner->id, 'advice' => $advice]);
        $letter = new ResultLetter(['work_id' => $work->id, 'result_id' => $result->id, 'head' => $head, 'next' => $next, 'next_on' => in_array($next, ['again', 'come'], true) ? $out->copy()->addMonths(3)->toDateString() : null, 'lang' => 'en', 'shown_by' => $owner->id]);
        $letter->setAttribute('created_at', $out);
        $letter->save();

        return $letter;
    }
}
