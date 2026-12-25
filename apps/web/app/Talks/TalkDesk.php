<?php

declare(strict_types=1);

namespace App\Talks;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Booking\VisitForm;
use App\Care\CareBook;
use App\Care\VitalSigns;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\Visit;
use App\Files\SafePicture;
use App\Identity\Phone;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Patients\Patient;
use App\Refusal;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Asks another doctor, inside the centre. Who asks sees the patient and decides. The other one advises.
 *
 * @phpstan-import-type Shown from Talk
 *
 * @phpstan-type Outside array{name: string, field: string, number: string, phone: string, known: string}
 */
final readonly class TalkDesk
{
    public const string UPDATE = 'talks';

    public function __construct(private TalkRules $rules, private ActivityLog $log, private Messenger $messenger, private Looks $looks, private StringEncrypter $lock) {}

    /** @return list<array{id: string, name: string, roles: list<string>}> */
    public function team(StaffMember $me): array
    {
        return array_values(StaffMember::query()->where('status', 'active')->orderBy('name')->get()->filter(fn (StaffMember $m): bool => $m->id !== $me->id && $m->may(Ability::ReadNotes))->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name, 'roles' => $m->roles])->all());
    }

    /**
     * @param  array{kind: string, question: string, urgent: bool, person: ?string, outside: ?Outside, shows: list<string>, yes: ?array{by: string, name: string, how: string, lines: list<list<array{0: int, 1: int}>>}, sure: bool, key: string}  $said
     */
    public function ask(Patient $patient, array $said, Centre $centre, StaffMember $by): Talk
    {
        // Tapped twice on a slow line: the first one counts.
        $old = Talk::query()->where('key', $said['key'])->first();

        if ($old !== null) {
            return $old;
        }

        $patient->unchecked && throw new Refusal('First check who this is.');
        $kind = $said['kind'];
        $yes = $kind === 'named' ? $this->yes($said['yes'], $patient, $centre) : null;
        $kind === 'nameless' && $this->nameless($said['question'], $said['sure'], $patient, $centre);
        $talk = Talk::create(['patient_id' => $patient->id, 'asked_by' => $by->id, 'kind' => $kind, 'urgent' => $said['urgent'], 'question' => $said['question'], 'shown' => $this->shown($patient, $kind, $said['shows'], $centre), 'yes' => $yes, 'key' => $said['key']]);
        $this->invite($talk, $said['person'], $said['outside'], $centre, $by);

        return $talk;
    }

    /**
     * One more person, for example because nobody answers.
     *
     * @param  ?Outside  $outside
     */
    public function invite(Talk $talk, ?string $person, ?array $outside, Centre $centre, StaffMember $by): void
    {
        $this->open($talk);
        $guests = $talk->guests()->with('person')->get();
        $guests->count() >= $this->rules->number('mostGuests') && throw new Refusal('Four doctors were asked already. Please call somebody.');

        if ($talk->kind === 'team') {
            $colleague = StaffMember::query()->where('status', 'active')->whereKey($person ?? '')->first();
            $colleague !== null && $colleague->id !== $by->id && $colleague->may(Ability::ReadNotes) || throw ValidationException::withMessages(['person' => 'Choose a colleague.']);
            $guests->contains('staff_member_id', $colleague->id) && throw new Refusal("{$colleague->name} was asked already.");
            TalkGuest::create(['talk_id' => $talk->id, 'staff_member_id' => $colleague->id]);
            // Only when it cannot wait: a message costs money, and the question stands on the first page anyway.
            $talk->urgent && $this->messenger->toStaff('talk_team', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('centre.talk', $talk->id)], $colleague->phone);
            $this->log->centre($by, 'talk.asked', ['person' => $talk->patient->name(), 'doctor' => $colleague->name], patientId: $talk->patient_id);

            return;
        }

        $outside ?? throw ValidationException::withMessages(['name' => 'Say which doctor you ask.']);
        TalkRules::looksRight($outside['number']) || throw ValidationException::withMessages(['number' => 'Type it as the council writes it, for example MP 0123456.']);
        $number = TalkRules::plain($outside['number']);
        $guests->contains(fn (TalkGuest $g): bool => ($g->details['number'] ?? '') === $number && $g->state !== 'stopped') && throw new Refusal('This doctor was asked already.');
        $guest = TalkGuest::create(['talk_id' => $talk->id, 'details' => [...$outside, 'number' => $number]]);
        $this->send($guest, $centre);
        $this->log->centre($by, $talk->kind === 'named' ? 'talk.asked' : 'talk.asked_nameless', ['person' => $talk->patient->name(), 'doctor' => $guest->name()], patientId: $talk->patient_id);
    }

    /** A new link, and more days. The link before it stops. */
    public function again(Talk $talk, string $guestId, Centre $centre, StaffMember $by): void
    {
        $this->open($talk);
        $guest = $talk->guests()->whereNotNull('details')->findOrFail($guestId);
        $guest->state === 'stopped' && throw new Refusal('You have stopped this one. Ask again as a new doctor.');
        ($guest->details['phone'] ?? '') === '' && throw new Refusal('This is long ago, and the phone number is deleted. Ask again as a new doctor.');
        $guest->updated_at?->gt(now()->subMinutes(2)) && throw new Refusal('The link was sent just now. Give it a moment.');
        $this->send($guest, $centre);
        $this->log->centre($by, 'talk.again', ['person' => $talk->patient->name(), 'doctor' => $guest->name()], patientId: $talk->patient_id);
    }

    /** The patient takes the yes back, or it was the wrong doctor. At once. */
    public function stop(Talk $talk, string $guestId, StaffMember $by): void
    {
        $guest = $talk->guests()->findOrFail($guestId);
        $guest->update(['state' => 'stopped', 'open_until' => $guest->details === null ? null : now()]);
        DB::table('talk_links')->where('talk_guest_id', $guest->id)->delete();
        $this->log->centre($by, 'talk.stopped', ['person' => $talk->patient->name(), 'doctor' => $guest->name()], patientId: $talk->patient_id);
    }

    public function say(Talk $talk, string $words, ?string $picture, bool $sure, string $key, Centre $centre, StaffMember $by): void
    {
        if (TalkLine::query()->where('key', $key)->exists()) {
            return;
        }

        $this->open($talk);
        $this->mayWrite($talk, $by) || throw new Refusal('Only the people who were asked write here. Write an own note if you want to say something.');
        $talk->kind === 'nameless' && $words !== '' && $this->nameless($words, $sure, $talk->patient, $centre, 'words');

        if ($picture === null) {
            $this->line($talk, 'words', $words, $key, $by, null);

            return;
        }

        $talk->kind === 'nameless' && throw new Refusal('No photos without the name: a face, a tattoo or a room can tell who it is. Ask the patient for a yes, and ask with the name.');
        $talk->lines()->where('kind', 'photo')->count() >= $this->rules->number('mostPictures') && throw new Refusal("There is room for {$this->rules->number('mostPictures')} photos.");
        $jpg = SafePicture::open($picture, 100)->within(1600, 1600)->jpg();
        $line = $this->line($talk, 'photo', $words, $key, $by, null);
        $this->disk()->put($line->path(), $this->lock->encryptString($jpg)) || throw new RuntimeException('The photo could not be stored.');
    }

    /** Signed with the name. Nobody changes it afterwards. */
    public function advise(Talk $talk, string $words, string $key, StaffMember|TalkGuest $by): void
    {
        if (TalkLine::query()->where('key', $key)->exists()) {
            return;
        }

        $this->open($talk);
        $guest = $by instanceof TalkGuest ? $by : $talk->guests()->where('staff_member_id', $by->id)->where('state', '<>', 'stopped')->first();
        $guest ?? throw new Refusal('Only somebody who was asked can give advice here.');
        $this->line($talk, 'advice', $words, $key, $by instanceof StaffMember ? $by : null, $by instanceof TalkGuest ? $by : null);
        $guest->update(['state' => 'advised']);
        $this->said($talk, 'talk.advised', $guest, $by);

        // Who asks may be with the next patient. Only when it cannot wait, because it costs money.
        if ($talk->urgent) {
            $this->messenger->toStaff('talk_answer', ['centre' => $this->looks->of(Centre::query()->findOrFail($talk->centre_id))->messageName(), 'link' => route('centre.talk', $talk->id)], $talk->asker->phone);
        }
    }

    public function decline(Talk $talk, StaffMember|TalkGuest $by): void
    {
        $this->open($talk);
        $guest = $by instanceof TalkGuest ? $by : $talk->guests()->where('staff_member_id', $by->id)->firstOrFail();
        $guest->state === 'asked' || throw new Refusal('You have answered already.');
        $guest->update(['state' => 'declined']);
        $this->said($talk, 'talk.declined', $guest, $by);
    }

    /** Who asked says what happens now. Only then is it finished, and nobody from outside gets in any more. */
    public function finish(Talk $talk, string $end, string $words, StaffMember $by): void
    {
        $talk = Talk::query()->with(['patient', 'guests'])->lockForUpdate()->findOrFail($talk->id);
        $this->open($talk);
        $talk->asked_by === $by->id || ! $this->works($talk->asked_by) || throw new Refusal("{$talk->asker->name} asked, and finishes it.");
        $advised = $talk->lines()->where('kind', 'advice')->exists();
        $end !== 'none' && ! $advised && throw new Refusal('Nobody has given advice yet. Choose "It is settled without advice".');
        $end === 'none' && $advised && throw new Refusal('There is advice. Say what you do with it.');
        $end !== 'yes' && $words === '' && throw ValidationException::withMessages(['words' => 'Say in a few words what you do, and why.']);
        $talk->update(['ended' => $end, 'end_words' => $words === '' ? null : $words, 'ended_by' => $by->id, 'ended_at' => now()]);
        DB::table('talk_links')->whereIn('talk_guest_id', $talk->guests->modelKeys())->delete();
        $this->log->centre($by, 'talk.ended', ['person' => $talk->patient->name(), 'end' => $this->rules->title('ends', $end)], patientId: $talk->patient_id);
    }

    /** @param  ?TalkGuest  $guest  A doctor elsewhere */
    public function line(Talk $talk, string $kind, string $words, string $key, ?StaffMember $by, ?TalkGuest $guest): TalkLine
    {
        $talk->lines()->count() >= $this->rules->number('mostLines') && throw new Refusal('This talk is full. Please go on by phone.');

        return TalkLine::create(['talk_id' => $talk->id, 'staff_member_id' => $by?->id, 'talk_guest_id' => $guest?->id, 'kind' => $kind, 'words' => $words === '' ? null : $words, 'key' => $key]);
    }

    public function mayWrite(Talk $talk, StaffMember $me): bool
    {
        return $talk->ended_at === null && ($talk->asked_by === $me->id || $talk->guests->contains(fn (TalkGuest $g): bool => $g->staff_member_id === $me->id && $g->state !== 'stopped'));
    }

    public function photo(Talk $talk, string $lineId): string
    {
        return $this->lock->decryptString((string) $this->disk()->get($talk->lines()->where('kind', 'photo')->findOrFail($lineId)->path()));
    }

    private function open(Talk $talk): void
    {
        $talk->ended_at === null || throw new Refusal('This talk is finished. Ask a new question.');
    }

    private function works(string $staffId): bool
    {
        return StaffMember::query()->whereKey($staffId)->where('status', 'active')->exists();
    }

    private function said(Talk $talk, string $action, TalkGuest $guest, StaffMember|TalkGuest $by): void
    {
        $this->log->centre($by instanceof StaffMember ? $by : null, $action, ['person' => $talk->patient->name(), 'doctor' => $guest->name()], actor: "{$guest->name()}, from outside", patientId: $talk->patient_id);
    }

    private function send(TalkGuest $guest, Centre $centre): void
    {
        $code = bin2hex(random_bytes(20));
        $until = now()->addDays($this->rules->number('openDays'));
        DB::table('talk_links')->where('talk_guest_id', $guest->id)->delete();
        DB::table('talk_links')->insert(['fingerprint' => TalkDoor::fingerprint($code), 'for_centre_id' => $centre->id, 'talk_guest_id' => $guest->id, 'ends_at' => $until]);
        $guest->update(['open_until' => $until, 'state' => $guest->state === 'declined' ? 'asked' : $guest->state]);
        $guest->touch();
        $this->messenger->toStaff('talk_outside', ['centre' => $this->looks->of($centre)->messageName(), 'day' => $until->copy()->setTimezone(Country::of($centre->country)->timezone)->format('j F'), 'link' => route('advice.enter', $code)], (string) Phone::from((string) ($guest->details['phone'] ?? ''), $centre->country));
    }

    private function nameless(string $words, bool $sure, Patient $patient, Centre $centre, string $field = 'question'): void
    {
        ['must' => $must, 'maybe' => $maybe] = Nameless::look($words, $patient, $this->looks->of($centre)->name());

        if ($must !== []) {
            throw ValidationException::withMessages([$field => 'Take this out: '.implode(', ', $must).'.']);
        }

        if ($maybe !== [] && ! $sure) {
            throw ValidationException::withMessages([$field => 'Read it again. It may tell who this is: '.implode('; ', $maybe).'.', 'sure' => 'Take it out, or tick that nobody can know from it who this is.']);
        }
    }

    /**
     * @param  ?array{by: string, name: string, how: string, lines: list<list<array{0: int, 1: int}>>}  $said
     * @return array{by: string, name: string, how: string, at: string, lines?: list<list<array{0: int, 1: int}>>}
     */
    private function yes(?array $said, Patient $patient, Centre $centre): array
    {
        $said ?? throw ValidationException::withMessages(['yesBy' => 'The patient has to say yes first.']);
        $years = Carbon::parse($patient->birth_date)->diffInYears(Country::of($centre->country)->today());
        $said['by'] === 'patient' && $years < $this->rules->number('signAge') && throw ValidationException::withMessages(['yesBy' => 'This patient is a child. A parent or guardian says yes.']);
        $signed = $said['how'] === 'signed';
        $signed && array_sum(array_map(count(...), $said['lines'])) < 8 && throw ValidationException::withMessages(['lines' => 'Please sign first.']);

        return ['by' => $said['by'], 'name' => $said['name'], 'how' => $said['how'], 'at' => now()->toIso8601String(), ...($signed ? ['lines' => $said['lines']] : [])];
    }

    /**
     * Copied once, so it stays clear on what the advice was based.
     *
     * @param  list<string>  $shows
     * @return Shown
     */
    public function shown(Patient $patient, string $kind, array $shows, Centre $centre): array
    {
        $shown = ['age' => Nameless::age($patient, Country::of($centre->country)->today(), $this->rules->number('oldAge')), 'sex' => $patient->sex, ...($kind === 'named' ? ['name' => $patient->name()] : [])];

        // The own team opens the file.
        if ($kind === 'team') {
            return $shown;
        }

        $files = CareBook::files($patient);
        $visits = Visit::query()->whereIn('patient_id', $files)->orderByDesc('starts_at')->limit(50)->pluck('id');
        $told = VisitForm::query()->whereIn('visit_id', $visits)->latest()->first()->health ?? [];

        foreach (['allergies', 'medicines'] as $part) {
            in_array($part, $shows, true) && ($told[$part] ?? '') !== '' && $shown[$part] = (string) $told[$part];
        }

        if (in_array('vitals', $shows, true)) {
            $sets = VitalSigns::query()->whereIn('patient_id', $files)->orderByDesc('taken_at')->limit(20)->get();
            $last = $sets->whereNotIn('id', $sets->pluck('corrects_id')->filter())->first(fn (VitalSigns $v): bool => $v->values !== []);
            // Without the name also without a day.
            $last === null || $shown['vitals'] = ['at' => $kind === 'named' ? $last->taken_at->copy()->setTimezone(Country::of($centre->country)->timezone)->format('Y-m-d') : null, 'values' => $last->values];
        }

        return $shown;
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config()->string('platform.papers_disk'));
    }
}
