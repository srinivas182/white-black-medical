<?php

declare(strict_types=1);

namespace App\Demo;

use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\FamilySays\FamilySay;
use App\FamilySays\FamilySayLine;
use App\FamilySays\SayDesk;
use App\Identity\Account;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** What families say. All of it is invented: no family has said anything yet. */
final readonly class DemoSays
{
    public function __construct(private Updates $updates) {}

    /** @param  string  $phone  Of a patient who wrote one of them. Empty: nobody */
    public function fill(Centre $centre, StaffMember $owner, string $phone): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => SayDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $link = null;

        if ($phone !== '') {
            $account = Account::forPhone(Phone::from($phone));
            $link = CareLink::query()->whereIn('person_id', $account->people()->select('id'))->where('for_centre_id', $centre->id)->first();
            $p = Patient::query()->orderBy('created_at')->orderBy('id')->first();

            if ($link === null && $p !== null) {
                $person = $account->people()->firstOrCreate(['relation' => 'self'], ['first_name' => $p->first_name, 'last_name' => $p->last_name, 'birth_date' => $p->birth_date]);
                $link = CareLink::create(['person_id' => $person->id, 'for_centre_id' => $centre->id, 'patient_id' => $p->id, 'checked_at' => now(), 'sees_all' => true]);
            }
        }

        // about, how hard, words, name, days ago, the answer, written by the patient with the phone
        foreach ([
            ['words', 3, 'Made up: the paper said "fasting". I did not know that I may not drink tea.', null, 2, null, false],
            ['time', 2, 'Made up: I waited two hours, and nobody said why.', 'Zanele Dube', 4, null, false],
            ['page', 3, 'Made up: my mother has small eyes for small letters. She did not find the button to say yes.', null, 9, null, false],
            ['people', 1, 'Made up: the nurse sat down with us. Thank you.', null, 1, null, false],
            ['call', 2, 'Made up: the picture was there but we heard nothing for some minutes.', null, 12, 'Made up: thank you. We now try the sound before the doctor comes.', true],
            ['home', 2, 'Made up: I did not know whom to call on Sunday.', 'Peter Naidoo', 17, 'Made up: you are right. The number stands on top of the page now.', false],
            ['time', 1, 'Made up: quick this time.', null, 24, 'Made up: good to hear.', false], ['words', 2, 'Made up: too many long words in the letter.', null, 31, 'Made up: we have written it anew.', false], ['stay', 3, 'Made up: it was loud at night.', null, 39, 'Made up: the doors close softly now.', false],
        ] as [$about, $hard, $words, $name, $days, $answer, $mine]) {
            $byPatient = $mine && $link !== null;
            $s = new FamilySay(['link_id' => $byPatient ? $link->id : null, 'name' => $name, 'about' => $about, 'hard' => $hard, 'words' => $words, 'made_by' => $byPatient ? null : $owner->id, 'key' => (string) str()->uuid()]);
            $s->created_at = now()->subDays($days)->subHours(2);
            $s->save();

            if ($answer !== null) {
                $l = new FamilySayLine(['say_id' => $s->id, 'kind' => 'answer', 'words' => $answer, 'key' => (string) str()->uuid(), 'made_by' => $owner->id]);
                $l->created_at = now()->subDays($days - 2);
                $l->save();
            }
        }
    }
}
