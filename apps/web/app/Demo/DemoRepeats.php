<?php

declare(strict_types=1);

namespace App\Demo;

use App\Bills\BillSettings;
use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Delivery\DoorCode;
use App\Identity\Account;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Repeats\AskDesk;
use App\Repeats\Parcel;
use App\Repeats\ParcelDesk;
use App\Repeats\RepeatAsk;
use App\Scripts\Dispensing;
use App\Scripts\Prescriber;
use App\Scripts\Prescription;
use App\Scripts\ScriptDesk;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Patients who ask again, and parcels of a made-up pharmacy. No medicine here exists. */
final readonly class DemoRepeats
{
    private const array SHOP = ['pharmacy' => 'Demo Pharmacy, Soweto', 'pharmacist' => 'Palesa Mokoena', 'registration' => 'P 00001', 'phone' => '011 555 0177', 'note' => ''];

    public function __construct(private Updates $updates, private ScriptDesk $desk, private ParcelDesk $parcels, private PatientBook $patients) {}

    /** @param  string  $phone  Of the first patient. Empty: nobody */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $phone): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => AskDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        BillSettings::current()->address === null && BillSettings::current()->fill(['address' => "12 Vilakazi Street\nSoweto, 1804"])->save();
        Prescriber::of($owner->id) ?? Prescriber::create(['staff_member_id' => $owner->id, 'details' => ['qualification' => 'MBChB (Demo)', 'registration' => 'MP 0000001', 'practice' => '0000001', 'credential' => '']]);
        $people = [];

        foreach ([['Grace', 'Mabena', 'female', '1961-02-14'], ['Themba', 'Zulu', 'male', '1955-09-03'], ['Lerato', 'Kgosi', 'female', '1979-06-21'], ['Johan', 'Botha', 'male', '1949-12-01'], ['Fatima', 'Jacobs', 'female', '1968-04-30']] as $i => [$first, $last, $sex, $born]) {
            $people[] = $this->patients->register(new PatientDetails($first, $last, $born, $sex, 'none', null, Phone::demo('040'.$i), 'cash', null), [], 41, $owner);
        }

        [$grace, $themba, $lerato, $johan, $fatima] = $people;

        if ($phone !== '') {
            $person = Account::forPhone(Phone::from($phone))->people()->create(['first_name' => 'Grace', 'last_name' => 'Mabena', 'birth_date' => '1961-02-14', 'relation' => 'self']);
            CareLink::create(['person_id' => $person->id, 'for_centre_id' => $centre->id, 'patient_id' => $grace->id, 'checked_at' => now(), 'sees_all' => true]);
        }

        $pill = ['Exampril', '10 mg', '1 in the morning', '3'];
        $night = ['Invental', '5 mg', '1 at night', '5'];

        // Grace: one is used up and can be asked for again, of another one the next pack is due.
        $this->script($grace, $pill, 0, 27, [27], $centre, $owner, $country);
        $this->script($grace, $night, 2, 26, [26], $centre, $owner, $country);

        // Two wait for an answer, one of them too long.
        $this->ask($this->script($themba, $pill, 0, 29, [29], $centre, $owner, $country), 'I get a rash since last week', 5, 2, null, $owner);
        $this->ask($this->script($lerato, $pill, 0, 28, [28], $centre, $owner, $country), null, 0, -2, null, $owner);

        // On the way, and one that nobody has collected.
        $way = $this->script($johan, $night, 2, 27, [27], $centre, $owner, $country);
        $sent = $this->parcel($way, 'ready', 'counter', 0, true);
        $this->parcels->send($sent->id, ['name' => 'Sipho Demo', 'kind' => 'own'], false, $centre);
        $this->script($fatima, $pill, 3, 40, [40], $centre, $owner, $country);

        // What was before, for the charts.
        foreach ([[150, true], [128, true], [121, false], [96, true], [88, true], [64, true], [61, false], [40, true], [36, true], [22, true], [18, true], [12, false], [9, true]] as $n => [$ago, $good]) {
            $old = $this->script($people[$n % 5], ['Testacillin', '500 mg', '1 three times a day', '4'], 0, $ago, [$ago], $centre, $owner, $country);
            $this->ask($old, null, $ago, $ago - 2, $good ? $ago - 1 : $ago - 6, $owner, ['yes', 'come', 'yes', 'no', 'yes'][$n % 5]);
        }

        foreach ([[24, 'done', 'counter', true], [21, 'done', 'home', true], [19, 'done', 'counter', false], [17, 'back', 'counter', true], [14, 'done', 'home', true], [11, 'back', 'home', false], [8, 'done', 'counter', true]] as $n => [$ago, $state, $way, $good]) {
            $this->parcel($this->script($people[$n % 5], ['Samplofen', '200 mg', '1 with food', '2'], 0, $ago + 2, $state === 'done' ? [$ago - 1] : [], $centre, $owner, $country), $state, $way, $ago, $good);
        }
    }

    /**
     * @param  array{string, string, string, string}  $what
     * @param  list<int>  $given  Days ago
     */
    private function script(Patient $patient, array $what, int $repeats, int $ago, array $given, Centre $centre, StaffMember $owner, Country $country): Prescription
    {
        [$name, $strength, $how, $schedule] = $what;
        $script = $this->desk->sign($patient, ['items' => [['name' => $name, 'strength' => $strength, 'form' => 'tablet', 'quantity' => 28, 'how' => $how, 'schedule' => $schedule, 'repeats' => $repeats, 'every' => $repeats > 0 ? 28 : null]], 'allergies' => 'Asked, none known', 'takes' => '', 'address' => '7 Mandela Road, Soweto', 'way' => 'paper', 'pin' => '', 'reasons' => [], 'key' => (string) str()->uuid()], $centre, $owner, $country->today()->subDays($ago));
        $script instanceof Prescription || throw new RuntimeException('A demo prescription has a warning.');

        foreach ($given as $day) {
            (new Dispensing)->forceFill(['prescription_id' => $script->id, 'item' => 0, 'key' => (string) str()->uuid(), 'details' => ['amount' => '28', ...array_diff_key(self::SHOP, ['phone' => ''])], 'created_at' => now()->subDays($day)])->save();
        }

        return $script;
    }

    private function ask(Prescription $script, ?string $words, int $ago, int $due, ?int $answered, StaffMember $owner, string $state = 'open'): void
    {
        (new RepeatAsk)->forceFill(['patient_id' => $script->patient_id, 'prescription_id' => $script->id, 'lines' => [0], 'words' => $words, 'due_at' => now()->subDays($due), 'key' => (string) str()->uuid(), 'created_at' => now()->subDays($ago)->subHour(), ...($answered === null ? [] : ['state' => $state, 'answered_by' => $owner->id, 'answered_at' => now()->subDays($answered), 'answer' => ['no' => 'You do not need it any more. Call us if it comes back.', 'come' => 'We want to see you first. Any morning is fine.'][$state] ?? null])])->save();
    }

    private function parcel(Prescription $script, string $state, string $way, int $ago, bool $inTime): Parcel
    {
        $parcel = (new Parcel)->forceFill([
            'patient_id' => $script->patient_id, 'prescription_id' => $script->id, 'state' => $state, 'way' => $way, 'items' => [['line' => 0, 'amount' => 28]], 'who' => self::SHOP, 'cold' => false, 'day' => now()->subDays($ago)->toDateString(), 'due_on' => now()->subDays($ago)->toDateString(), 'in_time' => $inTime, 'code' => DoorCode::make(), 'key' => (string) str()->uuid(), 'created_at' => now()->subDays($ago)->subHours(2),
            ...($state === 'ready' ? [] : ['ended_at' => now()->subDays($ago - 1), 'taker' => $state === 'done' ? 'The patient' : null, 'why' => $state === 'back' ? ($way === 'home' ? 'Nobody opened' : 'Nobody came for two weeks') : null, 'bringer' => $way === 'home' ? ['name' => 'Sipho Demo', 'kind' => 'own'] : null]),
        ]);
        $parcel->save();

        return $parcel;
    }
}
