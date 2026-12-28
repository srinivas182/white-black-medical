<?php

declare(strict_types=1);

namespace App\NoteHelp;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Notes\Note;
use App\Patients\Patient;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Carbon;

/** A clinical associate works under a doctor. So the doctor reads the note and signs it too, or asks for a change. */
final readonly class SecondSignature
{
    public const string UPDATE = 'note-tools';

    private const string DOCTOR = 'doctor-and-solo-gp';

    private const string ASSOCIATE = 'clinical-associate';

    public function __construct(private Updates $updates, private ActivityLog $log, private Messenger $messenger, private Looks $looks) {}

    public function needs(StaffMember $me, Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre) && in_array(self::ASSOCIATE, $me->roles, true) && ! self::isDoctor($me);
    }

    public static function isDoctor(StaffMember $me): bool
    {
        return in_array(self::DOCTOR, $me->roles, true);
    }

    /** @return list<array{id: string, name: string}> */
    public function doctors(): array
    {
        return array_values(StaffMember::query()->where('status', 'active')->orderBy('name')->get()->filter(self::isDoctor(...))->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all());
    }

    public function ask(Note $note, string $doctorId, string $question, bool $urgent, Patient $patient, Centre $centre, StaffMember $by): void
    {
        $doctor = StaffMember::query()->where('status', 'active')->whereKey($doctorId)->first();

        if ($doctor === null || ! self::isDoctor($doctor)) {
            throw new Refusal('Choose the doctor who works with you today.');
        }

        NoteCheck::create(['note_id' => $note->id, 'asked_by' => $by->id, 'doctor_id' => $doctor->id, 'question' => $question === '' ? null : $question, 'urgent' => $urgent]);
        $this->log->centre($by, 'note.asked', ['person' => $patient->name(), 'doctor' => $doctor->name], patientId: $patient->id);
        // Only when it cannot wait: a message costs money, and the note stands on the first page of the doctor anyway.
        $urgent && $this->messenger->toStaff('note_asked', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('story', $patient->id)], $doctor->phone);
    }

    /** A new version needs a new signature, from the same doctor. */
    public function again(string $oldId, Note $new, Patient $patient, Centre $centre, StaffMember $by): void
    {
        $old = NoteCheck::query()->where('note_id', $oldId)->first();
        $old === null || $this->ask($new, $old->doctor_id, (string) $old->question, false, $patient, $centre, $by);
    }

    /** Any doctor of the centre can answer: the one who was asked may be ill. The name of who did it stands there. */
    public function answer(string $noteId, bool $agree, string $words, Patient $patient, StaffMember $by): NoteCheck
    {
        self::isDoctor($by) || throw new Refusal('Only a doctor can sign this.');
        $check = NoteCheck::query()->lockForUpdate()->where('note_id', $noteId)->firstOrFail();
        $check->agreed === null || throw new Refusal('This was answered already.');
        $check->asked_by === $by->id && throw new Refusal('Nobody signs the own note a second time.');
        Note::query()->where('corrects_id', $noteId)->exists() && throw new Refusal('There is a newer version. Open the page again.');
        $check->update(['agreed' => $agree, 'answer' => $words === '' ? null : $words, 'answered_by' => $by->id, 'answered_at' => now()]);
        $this->log->centre($by, $agree ? 'note.agreed' : 'note.sent_back', ['person' => $patient->name(), 'writer' => $check->asker->name], patientId: $patient->id);

        return $check;
    }

    /**
     * What waits for this person: notes to sign, and notes that a doctor sent back.
     *
     * @return list<array{patient: string, name: string, kind: string, who: string, words: ?string, urgent: bool, mine: bool, at: string}>
     */
    public function waiting(StaffMember $me): array
    {
        $doctor = self::isDoctor($me);
        $checks = NoteCheck::query()->with(['note', 'asker', 'answerer'])->where(fn ($q) => $q->when($doctor, fn ($q) => $q->whereNull('agreed')->where('asked_by', '<>', $me->id), fn ($q) => $q->where(['agreed' => false, 'asked_by' => $me->id])))->orderByDesc('urgent')->oldest()->limit(50)->get();
        $old = Note::query()->whereIn('corrects_id', $checks->pluck('note_id'))->pluck('corrects_id')->all();
        $names = Patient::query()->whereKey($checks->map(fn (NoteCheck $c): string => $c->note->patient_id))->get()->keyBy('id');

        return array_values($checks->whereNotIn('note_id', $old)->sortByDesc(fn (NoteCheck $c): bool => $c->doctor_id === $me->id)->map(fn (NoteCheck $c): array => [
            'patient' => $c->note->patient_id, 'name' => $names[$c->note->patient_id]->name(), 'kind' => $c->agreed === null ? 'sign' : 'change', 'who' => $c->agreed === null ? $c->asker->name : (string) $c->answerer?->name,
            'words' => $c->agreed === null ? $c->question : $c->answer, 'urgent' => $c->urgent, 'mine' => $c->doctor_id === $me->id, 'at' => $c->created_at->copy()->setTimezone(Country::zone())->format('j M, H:i'),
        ])->all());
    }

    /**
     * @param  list<string>  $noteIds
     * @param  \Closure(Carbon): string  $here
     * @return array<string, array<string, mixed>>
     */
    public function of(array $noteIds, StaffMember $me, \Closure $here): array
    {
        return NoteCheck::query()->with(['doctor', 'answerer'])->whereIn('note_id', $noteIds)->get()->mapWithKeys(fn (NoteCheck $c): array => [$c->note_id => [
            'state' => $c->agreed === null ? 'waits' : ($c->agreed ? 'agreed' : 'change'), 'doctor' => $c->answerer->name ?? $c->doctor->name, 'question' => $c->question, 'answer' => $c->answer, 'urgent' => $c->urgent,
            'at' => $c->answered_at === null ? null : $here($c->answered_at), 'mayAnswer' => $c->agreed === null && $c->asked_by !== $me->id && self::isDoctor($me),
        ]])->all();
    }
}
