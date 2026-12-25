<?php

declare(strict_types=1);

namespace App\Ways;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Files\SafePicture;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** A visit goes its way: what is done, what was left out and why. A centre without an own way never meets this class. */
final readonly class WayBook
{
    public const string UPDATE = 'own-steps';

    public function __construct(private WayRules $rules, private WayStates $states, private Updates $updates, private ActivityLog $log, private StringEncrypter $lock) {}

    /** Called when somebody arrives. */
    public function begin(Visit $visit, Centre $centre): void
    {
        if ($visit->service->kind === 'video' || ! $this->updates->has(self::UPDATE, $centre)) {
            return;
        }

        $live = WayVersion::query()->where('state', 'live')->get();
        $version = $live->first(fn (WayVersion $v): bool => in_array($visit->service_id, $v->services, true)) ?? $live->first(fn (WayVersion $v): bool => $v->services === []);
        $version === null || VisitWay::query()->firstOrCreate(['visit_id' => $visit->id], ['way_version_id' => $version->id]);
    }

    public function of(Visit $visit, Centre $centre): ?VisitWay
    {
        return $this->updates->has(self::UPDATE, $centre) ? VisitWay::query()->with(['version.way', 'visit.patient', 'visit.service'])->where('visit_id', $visit->id)->first() : null;
    }

    /** Asked by the diary before each step forward. */
    public function hold(Visit $visit, VisitState $to, Centre $centre): void
    {
        $parts = match (true) {
            $visit->state === VisitState::Arrived && $to === VisitState::Inside => ['before'],
            $visit->state === VisitState::Inside && $to === VisitState::Done => ['before', 'with'],
            default => null,
        };

        if ($parts === null) {
            return;
        }

        $way = $this->of($visit, $centre);

        if ($way === null || WayStates::isUrgent($visit)) {
            return;
        }

        $missing = WayStates::missing($this->states->one($way), $parts);

        if ($missing !== null) {
            throw new Refusal("First: \"{$missing['title']}\". Open the visit, then Steps. If it cannot wait, set it to urgent in the queue.");
        }
    }

    /**
     * @param  array{key: string, answer: ?string, words: string, signature: ?array{name: string, as: string, lines: list<list<array{0: int, 1: int}>>}, picture: ?string, witness: string, spot: ?array{lat: float, long: float, within: int}}  $said
     */
    public function done(Visit $visit, string $stepId, array $said, Centre $centre, StaffMember $by): void
    {
        $open = $this->open($visit, $stepId, $centre, $said['key']);

        if ($open === null) {
            return;
        }

        [$way, $step] = $open;

        $ready = $step['key'] === null ? null : $this->rules->ready[$step['key']];

        if (isset($ready['proof'])) {
            throw new Refusal(match ($ready['proof']) {
                'note' => 'This is done by itself when a note of this visit is signed.', 'vitals' => 'This is done by itself when values are written down.', default => 'This is done by itself when a bill is made or a package is used.',
            });
        }

        if (! $this->rules->mayDo($by, $step['who'])) {
            throw new Refusal("This step is for: {$this->rules->whoTitle($step['who'])}.");
        }

        if ($step['key'] === 'identity' && $way->visit->patient->unchecked) {
            throw new Refusal('This person booked online, and nobody has looked at a card yet. Open "Check who this is" first.');
        }

        $this->inTurn($way, $stepId);
        $answers = $ready['answers'] ?? [];

        if ($answers !== [] && ! isset($answers[$said['answer'] ?? ''])) {
            throw new Refusal('Choose one of the answers.');
        }

        if (isset($ready['words']) && $said['answer'] === $ready['words'] && $said['words'] === '') {
            throw new Refusal('Write down what it is.');
        }

        // Nobody signs for something that is not written down.
        if (isset($ready['asks']) && $said['words'] === '') {
            throw new Refusal('Write down what the person agrees to.');
        }

        $years = Carbon::parse($way->visit->patient->birth_date)->diffInYears(Country::of($centre->country)->today());
        $this->needSignature($step, $said, $years);
        $this->needPhoto($step, $said, $years);
        // Drawn again and small, before anything is written.
        $jpg = $step['photo'] === 'none' || $said['picture'] === null ? null : SafePicture::open($said['picture'], 100)->within(1600, 1600)->jpg();
        $mark = $this->write($way->visit, $stepId, 'done', $answers === [] ? null : $said['answer'], $said['words'], $said['key'], $by);

        if ($step['sign'] || $step['photo'] !== 'none' || ($step['place'] && $said['spot'] !== null)) {
            $proof = WayProof::create([
                'way_mark_id' => $mark->id, 'signature' => $step['sign'] && $said['signature'] !== null ? [...$said['signature'], 'text' => trim("{$step['title']}. ".(isset($ready['asks']) ? $said['words'] : $step['note']))] : null,
                'photo' => $jpg !== null, 'witness' => $jpg === null && $step['photo'] === 'person' ? $said['witness'] : null, 'spot' => $step['place'] ? $said['spot'] : null,
            ]);
            $jpg === null || $this->disk()->put($proof->path(), $this->lock->encryptString($jpg)) || throw new RuntimeException('The photo could not be stored.');
        }
    }

    /** Left out, with a reason. A locked step only by somebody who gives care. */
    public function skip(Visit $visit, string $stepId, string $why, string $key, Centre $centre, StaffMember $by): void
    {
        $open = $this->open($visit, $stepId, $centre, $key);

        if ($open === null) {
            return;
        }

        [$way, $step] = $open;

        if ($this->rules->isLocked($step['key']) && ! $by->may(Ability::GiveCare)) {
            throw new Refusal('Only a nurse or a doctor can leave this one out.');
        }

        if (! $this->rules->mayDo($by, $step['who'])) {
            throw new Refusal("This step is for: {$this->rules->whoTitle($step['who'])}.");
        }

        $this->inTurn($way, $stepId);
        $this->write($way->visit, $stepId, 'skipped', null, $why, $key, $by);
        $this->log->centre($by, $this->rules->isLocked($step['key']) ? 'way.safety_skipped' : 'way.skipped', ['person' => $way->visit->patient->name(), 'step' => $step['title']], patientId: $way->visit->patient_id);
    }

    /** A wrong tap. The old line stays, the step is open again. */
    public function back(Visit $visit, string $stepId, string $why, string $key, Centre $centre, StaffMember $by): void
    {
        $way = $this->locked($visit, $centre);

        if (WayMark::query()->where('key', $key)->exists()) {
            return;
        }

        $stand = array_find($this->states->one($way), fn (array $s): bool => $s['step']['id'] === $stepId) ?? abort(404);

        if ($stand['mark'] === null) {
            throw new Refusal('There is nothing to take back here.');
        }

        if ($stand['mark']->staff_member_id !== $by->id && ! $by->may(Ability::PlanDiary)) {
            throw new Refusal("{$stand['mark']->person->name} did this. Only that person or a manager can take it back.");
        }

        $this->write($way->visit, $stepId, 'back', null, $why, $key, $by);
        $this->log->centre($by, 'way.back', ['person' => $way->visit->patient->name(), 'step' => $stand['step']['title']], patientId: $way->visit->patient_id);
    }

    public function photo(WayProof $proof): ?string
    {
        $file = $proof->photo ? $this->disk()->get($proof->path()) : null;

        return $file === null ? null : $this->lock->decryptString($file);
    }

    /** @return ?array{0: VisitWay, 1: array{id: string, key: ?string, title: string, note: string, part: string, who: string, must: bool, sign: bool, minutes: ?int, place: bool, photo: string}} Null: this very tap was here already */
    private function open(Visit $visit, string $stepId, Centre $centre, string $key): ?array
    {
        $way = $this->locked($visit, $centre);

        if (WayMark::query()->where('key', $key)->exists()) {
            return null;
        }

        $stand = array_find($this->states->one($way), fn (array $s): bool => $s['step']['id'] === $stepId) ?? abort(404);

        if ($stand['state'] !== 'open') {
            throw new Refusal('Somebody was faster. This step is finished already.');
        }

        return [$way, $stand['step']];
    }

    /** Two people at the same visit wait for one another. */
    private function locked(Visit $visit, Centre $centre): VisitWay
    {
        Visit::query()->lockForUpdate()->findOrFail($visit->id);
        $way = $this->of($visit->refresh(), $centre) ?? abort(404);

        if (! in_array($way->visit->state, [VisitState::Arrived, VisitState::Inside, VisitState::Done], true)) {
            throw new Refusal('The patient is not here now.');
        }

        return $way;
    }

    private function inTurn(VisitWay $way, string $stepId): void
    {
        if (WayStates::isUrgent($way->visit)) {
            return;
        }

        $stands = $this->states->one($way);
        $at = (int) array_find_key($stands, fn (array $s): bool => $s['step']['id'] === $stepId);
        $missing = WayStates::missing(array_slice($stands, 0, $at), $this->rules->parts);

        if ($missing !== null) {
            throw new Refusal("First: \"{$missing['title']}\".");
        }

        if ($stands[$at]['step']['part'] !== 'before' && $way->visit->state === VisitState::Arrived) {
            throw new Refusal('The patient has not gone in yet.');
        }
    }

    /**
     * @param  array<string, mixed>  $step
     * @param  array<string, mixed>  $said
     */
    private function needSignature(array $step, array $said, float $years): void
    {
        if (! $step['sign']) {
            return;
        }

        if (! is_array($said['signature'])) {
            throw new Refusal('This step needs a signature.');
        }

        if ($said['signature']['as'] === 'patient' && $years < $this->rules->number('signAge')) {
            throw new Refusal('This patient is a child. A parent or guardian signs.');
        }

        if (array_sum(array_map(count(...), $said['signature']['lines'])) < 8) {
            throw new Refusal('This is not a signature yet. Please sign again.');
        }
    }

    /**
     * @param  array<string, mixed>  $step
     * @param  array<string, mixed>  $said
     */
    private function needPhoto(array $step, array $said, float $years): void
    {
        if ($step['photo'] === 'thing' && $said['picture'] === null) {
            throw new Refusal('This step needs a photo. Never of a face.');
        }

        if ($step['photo'] === 'person' && $said['picture'] !== null && $years < $this->rules->number('adult')) {
            throw new Refusal('No photo of a child. Write down who of you has seen it.');
        }

        if ($step['photo'] === 'person' && $said['picture'] === null && $said['witness'] === '') {
            throw new Refusal('Take the photo if the person says yes. If not, write down who of you has seen it.');
        }
    }

    private function write(Visit $visit, string $step, string $kind, ?string $answer, string $words, string $key, StaffMember $by): WayMark
    {
        $took = $kind === 'back' ? null : (int) min(100_000, max(0, WayStates::since($visit)->diffInMinutes(now())));

        return WayMark::create(['visit_id' => $visit->id, 'step' => $step, 'kind' => $kind, 'answer' => $answer, 'words' => $words === '' ? null : $words, 'took' => $took, 'staff_member_id' => $by->id, 'key' => $key]);
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config()->string('platform.papers_disk'));
    }
}
