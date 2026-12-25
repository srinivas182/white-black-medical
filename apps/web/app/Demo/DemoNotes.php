<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Connections\CentreConnection;
use App\Country\Country;
use App\Identity\Phone;
use App\NoteHelp\NoteCheck;
use App\NoteHelp\NoteHelp;
use App\Notes\NoteBook;
use App\Patients\Patient;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** Drafts of the last weeks, as numbers, and a note that waits for the signature of a doctor. */
final readonly class DemoNotes
{
    public function __construct(private Updates $updates, private NoteBook $book) {}

    public function fill(Centre $centre, Team $team, StaffMember $owner, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");

        foreach (['note-tools', 'ai-notes'] as $key) {
            $row = Update::query()->firstOrNew(['key' => $key], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
            $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        }

        $this->updates->forget();
        CentreConnection::create(['kind' => 'notes', 'service' => 'test', 'keys' => ['word' => 'yes'], 'test_ok' => true, 'tested_at' => now()]);
        $team->invite(Phone::from('06'.random_int(10_000_000, 99_999_999)), 'Lebo Nkosi', ['clinical-associate'], $owner);
        $lebo = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->name === 'Lebo Nkosi');
        $patients = Patient::query()->orderBy('file_number')->get()->all();

        foreach ([4, 0, 12, 35, 8, 15, 3, 22, 9, 0, 18, 60, 7, 11, 5, 14, 2, 41] as $i => $changed) {
            $help = NoteHelp::create(['patient_id' => $patients[$i % 6]->id, 'asked_by' => $owner->id, 'way' => ['listen', 'speak', 'listen', 'typed'][$i % 4], 'version' => 1, 'yes_by' => 'patient', 'state' => $i % 9 === 8 ? 'thrown' : 'used', 'service' => 'test', 'seconds' => 240, 'took' => 9 + $i % 7, 'lines' => 10, 'flagged' => $i % 3, 'used_lines' => 8, 'changed' => $i % 9 === 8 ? null : $changed, 'key' => (string) str()->uuid()]);
            $help->forceFill(['created_at' => now()->subDays(1 + $i * 3)])->saveQuietly();
        }

        $note = $this->book->sign($patients[4], ['reason' => 'Burning when passing water, for two days', 'found' => 'No fever. Belly soft.', 'plan' => 'Urine test sent. Testacillin after the result.', 'advice' => 'Drink a lot. Come back if you get a fever.'], false, false, $country->today()->toDateString(), '', (string) str()->uuid(), $country, $lebo);
        // Straight to the table: the owner of a demo has not signed in yet.
        $note === null || NoteCheck::create(['note_id' => $note->id, 'asked_by' => $lebo->id, 'doctor_id' => $owner->id, 'question' => 'May I start before the result is there?', 'urgent' => false]);
    }
}
