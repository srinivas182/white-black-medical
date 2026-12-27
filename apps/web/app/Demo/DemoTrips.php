<?php

declare(strict_types=1);

namespace App\Demo;

use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Account;
use App\Identity\Phone;
use App\Passport\OwnRecord;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Trips\Cards;
use App\Trips\EmergencyCard;
use App\Trips\Trip;
use App\Trips\TripBook;
use App\Trips\TripLine;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Emergency trips and a card. Every person, value and medicine is made up, and no paramedic has read it. */
final readonly class DemoTrips
{
    /** So that a test and a demo can type it. */
    public const string CODE = '100020003000';

    public function __construct(private Updates $updates, private Team $team, private TripBook $book, private Cards $cards, private PatientBook $patients) {}

    /**
     * @param  string  $crew  Phone of a paramedic
     * @param  string  $patient  Phone of a patient with a card. Empty: nobody
     */
    public function fill(Centre $centre, StaffMember $owner, string $crew, string $patient): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => TripBook::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $themba = $this->team->invite(Phone::from($crew === '' ? '06'.random_int(10_000_000, 99_999_999) : $crew), 'Themba Nkosi', ['paramedic'], $owner);
        $themba->update(['status' => 'active']);
        $naledi = $this->team->invite(Phone::from('06'.random_int(10_000_000, 99_999_999)), 'Ayanda Molefe', ['paramedic'], $owner);
        $naledi->update(['status' => 'active']);
        $patient === '' || $this->card($centre, $owner, $patient);

        // On the way to us, with another crew.
        $now = now();
        $this->trip($naledi, $now->copy()->subMinutes(34), [
            [0, 'tap', ['tap' => 'called', 'words' => '']], [2, 'tap', ['tap' => 'go', 'words' => '']], [13, 'tap', ['tap' => 'there', 'words' => '']], [14, 'who', ['name' => '', 'age' => '60', 'sex' => 'male']],
            [15, 'tap', ['tap' => 'talks', 'words' => '']], [15, 'tap', ['tap' => 'pain', 'words' => '']], [17, 'values', ['values' => ['systolic' => 152, 'diastolic' => 94, 'pulse' => 108, 'oxygen' => 93, 'awake' => 'alert']]],
            [18, 'tap', ['tap' => 'oxygen', 'words' => '']], [22, 'words', ['words' => "Made-up example. Fell off a ladder, about 2 metres. Pain in the left hip.\nNo papers with him. A neighbour called us."]],
            [24, 'tap', ['tap' => 'still', 'words' => '']], [27, 'values', ['values' => ['systolic' => 144, 'diastolic' => 90, 'pulse' => 98, 'oxygen' => 97, 'awake' => 'alert']]], [29, 'tap', ['tap' => 'leave', 'words' => '']], [30, 'to', ['here' => true, 'minutes' => 15]],
        ]);

        // The weeks before.
        foreach ([3, 5, 4, 6, 4, 7, 5] as $week => $many) {
            foreach (range(1, $many) as $i) {
                $start = $now->copy()->subWeeks(7 - $week)->startOfWeek()->addDays($i % 6)->addHours(7 + $i);
                $drive = 8 + ($i * 3 + $week) % 9;
                $with = $drive + 14 + ($i * 5) % 11;
                $road = $with + 12 + ($week + $i) % 8;
                $this->old($i % 2 === 0 ? $themba : $naledi, $start, [['called', 0], ['go', 2], ['there', $drive], ['leave', $with], ['door', $road]], $road + 6 + $i, $i, $owner);
            }
        }
    }

    /** @param  list<array{int, string, array<string, mixed>}>  $lines  Minutes, kind and body */
    private function trip(StaffMember $crew, Carbon $start, array $lines): Trip
    {
        return $this->book->write((string) str()->uuid(), $start, array_map(fn (array $l): array => ['key' => (string) str()->uuid(), 'kind' => $l[1], 'body' => $l[2], 'at' => $start->copy()->addMinutes($l[0])], $lines), $crew)['trip'];
    }

    /**
     * Written straight to the tables: nobody can send a trip that is weeks old.
     *
     * @param  list<array{string, int}>  $marks
     */
    private function old(StaffMember $crew, Carbon $start, array $marks, int $end, int $i, StaffMember $owner): void
    {
        $stays = $i === 5;
        $over = $start->copy()->addMinutes($end);
        $trip = new Trip(['key' => (string) str()->uuid(), 'number' => (int) Trip::query()->max('number') + 1, 'state' => $stays ? 'off' : 'handed', 'ended' => $stays ? 'stays' : null, 'who' => ['name' => ['Lindiwe Zulu', 'Pieter Swart', 'Aisha Khan', 'Sam Botha', '', 'Mpho Radebe', 'Joyce Naidoo'][$i - 1], 'age' => (string) (24 + 7 * $i), 'sex' => $i % 2 === 0 ? 'male' : 'female'],
            'made_by' => $crew->id, 'started_at' => $start, 'handed_at' => $over, 'closed_at' => $over, 'to_us' => $i % 3 !== 0,
            'taken' => $stays ? null : ($i % 3 === 0 ? ['name' => 'Sister Dlamini', 'job' => 'Nurse', 'place' => 'City Hospital', 'way' => 'link'] : ['name' => $owner->name, 'job' => 'Doctor', 'place' => 'Our centre', 'way' => 'here'])]);
        $trip->setAttribute('created_at', $start);
        $trip->save();

        foreach ($marks as [$mark, $minutes]) {
            $line = new TripLine(['trip_id' => $trip->id, 'key' => (string) str()->uuid(), 'kind' => 'tap', 'mark' => $mark, 'body' => ['tap' => $mark, 'words' => ''], 'made_by' => $crew->id, 'at' => $start->copy()->addMinutes($minutes)]);
            $line->setAttribute('created_at', $line->at);
            $line->save();
        }
    }

    private function card(Centre $centre, StaffMember $owner, string $phone): void
    {
        $account = Account::forPhone(Phone::from($phone));
        $person = $account->people()->firstOrCreate(['relation' => 'self'], ['first_name' => 'Naledi', 'last_name' => 'Khoza', 'birth_date' => '1974-03-22']);
        $file = $this->patients->register(new PatientDetails('Naledi', 'Khoza', '1974-03-22', 'female', 'none', null, (string) Phone::from($phone), 'cash', null, 'yes'), [], 40, $owner);
        CareLink::create(['person_id' => $person->id, 'for_centre_id' => $centre->id, 'patient_id' => $file->id, 'checked_at' => now(), 'sees_all' => true]);
        OwnRecord::create(['person_id' => $person->id, 'kind' => 'allergy', 'details' => ['name' => 'Penicillin', 'what' => 'swollen face']]);
        OwnRecord::create(['person_id' => $person->id, 'kind' => 'medicine', 'details' => ['name' => 'Made-up tablet A', 'how' => '1 in the morning']]);
        OwnRecord::create(['person_id' => $person->id, 'kind' => 'medicine', 'details' => ['name' => 'Made-up tablet B', 'how' => '1 in the evening']]);
        $this->cards->save($account, $person->id, ['allergies' => ['Penicillin, swollen face'], 'medicines' => ['Made-up tablet A, 1 in the morning'], 'illnesses' => ['Sugar illness since 2015'], 'more' => 'I do not hear well on the left side.', 'contacts' => [['name' => 'Bongani', 'who' => 'my husband', 'phone' => '072 555 0301']], 'paper' => true], false);

        // One known number for each test system. Never on the live system: the command does not run there.
        if (! EmergencyCard::query()->where('fingerprint', EmergencyCard::print(self::CODE))->exists()) {
            EmergencyCard::query()->where('person_id', $person->id)->firstOrFail()->update(['code' => self::CODE, 'fingerprint' => EmergencyCard::print(self::CODE)]);
        }
    }
}
