<?php

declare(strict_types=1);

namespace App\Notes;

use App\Activity\ActivityLog;
use App\Care\CareBook;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Patient;
use App\Refusal;

/** Writes, signs and corrects notes. The log says that there is a note, never what stands in it. */
final readonly class NoteBook
{
    public function __construct(private CareBook $care, private ActivityLog $log) {}

    /** @param  array<string, string>  $body  Empty: throw the draft away */
    public function keep(Patient $patient, array $body, StaffMember $by): void
    {
        $mine = ['patient_id' => $patient->id, 'written_by' => $by->id];
        $body === [] ? NoteDraft::query()->where($mine)->delete() : NoteDraft::query()->updateOrCreate($mine, ['body' => $body]);
    }

    /**
     * @param  array<string, string>  $body
     * @return ?Note Null: it was signed already
     */
    public function sign(Patient $patient, array $body, bool $closed, bool $open, string $day, string $late, string $key, Country $country, StaffMember $by, bool $helped = false): ?Note
    {
        // Tapped twice on a slow line: the first one counts.
        if (Note::query()->where('key', $key)->exists()) {
            return null;
        }

        $patient->unchecked && throw new Refusal('First check who this is.');
        $today = $country->today()->toDateString();
        $note = Note::create([
            'patient_id' => $patient->id, 'visit_id' => $day === $today ? $this->care->visitNow($patient, $country)?->id : null, 'written_by' => $by->id, 'body' => $body, 'closed' => $closed,
            'about_day' => $day, 'late' => $day === $today ? null : $late, 'key' => $key, 'helped' => $helped,
        ]);
        $open && ! $closed && $this->say($note, true, $by);
        $this->keep($patient, [], $by);
        $this->log->centre($by, 'note.signed', ['person' => $patient->name()], patientId: $patient->id);

        return $note;
    }

    /**
     * @param  array<string, string>  $body
     * @return ?Note Null: it was corrected already
     */
    public function correct(string $id, Patient $patient, array $body, string $why, string $key, StaffMember $by): ?Note
    {
        if (Note::query()->where('key', $key)->exists()) {
            return null;
        }

        $old = $this->newest($id, $patient, $by);
        $new = Note::create([
            'patient_id' => $patient->id, 'visit_id' => $old->visit_id, 'written_by' => $by->id, 'body' => $body, 'closed' => $old->closed, 'about_day' => $old->about_day, 'late' => $old->late,
            'corrects_id' => $old->id, 'why' => $why, 'key' => $key, 'helped' => $old->helped,
        ]);
        // What the patient could read stays readable, now with the right words.
        (NoteOpening::of([$old->id])[$old->id] ?? false) && $this->say($new, true, $by);
        $this->log->centre($by, 'note.corrected', ['person' => $patient->name()], patientId: $patient->id);

        return $new;
    }

    public function open(string $id, Patient $patient, bool $open, StaffMember $by): void
    {
        $note = $this->newest($id, $patient, $by);
        $note->closed && throw new Refusal('This is a private note. The patient reads only the part that is written for the patient.');
        $this->say($note, $open, $by);
        $this->log->centre($by, $open ? 'note.opened' : 'note.closed', ['person' => $patient->name()], patientId: $patient->id);
    }

    private function say(Note $note, bool $open, StaffMember $by): void
    {
        NoteOpening::create(['note_id' => $note->id, 'open' => $open, 'staff_member_id' => $by->id]);
    }

    /** Only the writer changes a note. Somebody else writes an own one. */
    private function newest(string $id, Patient $patient, StaffMember $by): Note
    {
        $note = Note::query()->whereIn('patient_id', CareBook::files($patient))->findOrFail($id);

        if ($note->written_by !== $by->id) {
            throw new Refusal("Only {$note->person->name} can change this note. Write an own note about it.");
        }

        Note::query()->where('corrects_id', $note->id)->exists() && throw new Refusal('There is a newer version. Open the page again.');

        return $note;
    }
}
