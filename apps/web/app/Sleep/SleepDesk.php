<?php

declare(strict_types=1);

namespace App\Sleep;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Refusal;
use App\Tenancy\CentreContext;
use App\Theatre\TheatreCase;
use App\Theatre\TheatreDesk;
use App\Updates\Updates;
use App\Wards\WardBook;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * From the first look of the anaesthetist to leaving recovery. The program proposes no medicine, no amount and no decision.
 * Nobody leaves recovery without the score of the hospital, or without a person who says why. Nobody is ever locked in.
 */
final readonly class SleepDesk
{
    public const string UPDATE = 'sleep';

    public function __construct(private SleepRules $rules, private TheatreDesk $theatre, private WardBook $book, private Updates $updates, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->theatre->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    /** @param  array{version: int, rule: ?string, answers: array<string, string>, notes: array<string, string>, found: string, plan: string, told: string, go: bool, why: string}  $said */
    public function look(string $id, array $said, string $key, StaffMember $me): void
    {
        $this->write($id, 'look', $key, $me, function (TheatreCase $case, SleepState $s) use ($said): array {
            $s->last('begin') === null || throw new Refusal('The anaesthesia has begun. Write a note instead.');
            $case->version === $said['version'] || throw new Refusal('Something has changed: the operation or the side. Read it again.');
            $rule = SleepRule::now('look');
            $rule?->id === $said['rule'] || throw new Refusal('Your hospital has new questions. Load the page again.');
            $errors = self::missing($rule, $said['answers'], $said['notes']);
            $errors === [] || throw ValidationException::withMessages($errors);
            $answers = array_map(fn (array $q): array => ['words' => $q['words'], 'answer' => $said['answers'][$q['key']], 'note' => $said['notes'][$q['key']] ?? '', 'look' => self::wants($q['look'], $said['answers'][$q['key']])], $rule?->questions() ?? []);

            return ['rule' => $rule?->id, 'answers' => $answers, 'found' => $said['found'], 'plan' => $said['plan'], 'told' => $said['told'], 'go' => $said['go'], 'why' => $said['go'] ? '' : $said['why']];
        });
    }

    /**
     * @param  array<array-key, mixed>  $answers
     * @param  array<array-key, mixed>  $notes
     * @return array<string, string> What is still missing, for each question
     */
    public static function missing(?SleepRule $rule, array $answers, array $notes): array
    {
        $errors = [];

        foreach ($rule?->questions() ?? [] as $q) {
            $answer = $answers[$q['key']] ?? '';
            in_array($answer, ['yes', 'no', 'unknown'], true) || $errors["answers.{$q['key']}"] = 'Choose one.';
            self::wants($q['look'], $answer) && in_array(trim((string) (is_scalar($notes[$q['key']] ?? '') ? $notes[$q['key']] ?? '' : '')), [''], true) && $errors["notes.{$q['key']}"] = 'Write what you know, or what has to be done.';
        }

        return $errors;
    }

    private static function wants(string $look, mixed $answer): bool
    {
        return $answer === 'unknown' || ($look !== '' && $look === $answer);
    }

    /** It cannot wait, and nobody could look before. A person says why. */
    public function unseen(string $id, string $why, string $key, StaffMember $me): void
    {
        $this->write($id, 'unseen', $key, $me, function (TheatreCase $case, SleepState $s) use ($why): array {
            $s->last('begin') === null || throw new Refusal('The anaesthesia has begun. Write a note instead.');

            return ['why' => $why];
        });
    }

    /** Written again, the newer time counts, and the older one stays readable. */
    public function begin(string $id, string $how, ?string $at, string $key, Centre $centre, StaffMember $me): void
    {
        $this->write($id, 'begin', $key, $me, function (TheatreCase $case, SleepState $s) use ($how): array {
            match ($s->look()) {
                'none' => throw new Refusal('Nobody has looked at this person yet. It cannot wait? Write that, and go on at once.'),
                'old' => throw new Refusal('Something else is planned since you looked. Look again. It cannot wait? Write that, and go on at once.'),
                'wait' => throw new Refusal('The last look says: not yet. Look again. It cannot wait? Write that, and go on at once.'),
                default => null,
            };
            $s->last('came', 'left', 'without') === null || throw new Refusal('This person is in recovery already.');

            return ['how' => $how];
        }, $at, $centre);
    }

    /** What somebody has given, typed by a person. The program knows no medicine and no amount. */
    public function given(string $id, string $what, string $amount, string $way, ?string $at, string $key, Centre $centre, StaffMember $me): void
    {
        $this->write($id, 'given', $key, $me, fn (): array => ['what' => $what, 'amount' => $amount, 'way' => $way], $at, $centre);
    }

    public function note(string $id, string $words, ?string $at, string $key, Centre $centre, StaffMember $me): void
    {
        $this->write($id, 'note', $key, $me, fn (): array => ['words' => $words], $at, $centre);
    }

    /** Crossed out, and still readable. */
    public function undo(string $id, int $line, string $why, string $key, StaffMember $me): void
    {
        $this->write($id, 'undo', $key, $me, function (TheatreCase $case, SleepState $s) use ($line, $why): array {
            $s->all()->contains(fn (SleepLine $l): bool => $l->id === $line && in_array($l->kind, ['given', 'note'], true)) || abort(404);
            $s->all()->contains(fn (SleepLine $l): bool => $l->kind === 'undo' && $l->body['line'] === $line) && throw new Refusal('This is crossed out already.');

            return ['line' => $line, 'why' => $why];
        });
    }

    public function end(string $id, ?string $at, string $key, Centre $centre, StaffMember $me): void
    {
        $this->write($id, 'end', $key, $me, function (TheatreCase $case, SleepState $s, Carbon $when): array {
            $begin = $s->last('begin') ?? throw new Refusal('Write down first when it began.');
            $s->last('came', 'left', 'without') === null || throw new Refusal('This person is in recovery already.');
            $when->lt($begin->happened_at) && throw ValidationException::withMessages(['at' => 'This is before it began.']);

            return [];
        }, $at, $centre);
    }

    /** Handed over. Now two people know what happened. */
    public function came(string $id, string $words, string $taker, ?string $at, string $key, Centre $centre, StaffMember $me): void
    {
        $this->write($id, 'came', $key, $me, function (TheatreCase $case, SleepState $s, Carbon $when) use ($words, $taker): array {
            $begin = $s->last('begin') ?? throw new Refusal('Write down first when the anaesthesia began.');
            $s->last('came') === null || throw new Refusal('This person is in recovery already.');
            $s->last('left', 'without') === null || throw new Refusal('This person has left already.');
            $when->lt($begin->happened_at) && throw ValidationException::withMessages(['at' => 'This is before it began.']);

            return ['words' => $words, 'taker' => $taker];
        }, $at, $centre);
    }

    /** @param  array<string, int>  $picked  For each part the place of the answer */
    public function score(string $id, string $rule, array $picked, string $words, string $key, StaffMember $me): bool
    {
        return (bool) ($this->write($id, 'score', $key, $me, function (TheatreCase $case, SleepState $s) use ($rule, $picked, $words): array {
            $s->phase() === 'recovery' || throw new Refusal('This person is not in recovery.');
            $of = SleepRule::now('wake');
            $of?->id === $rule || throw new Refusal('Your hospital has a new score. Load the page again.');
            $wake = $of->wake();
            [$errors, $parts, $total, $low] = [[], [], 0, []];

            foreach ($wake['parts'] as $p) {
                $o = $p['options'][$picked[$p['key']] ?? -1] ?? null;

                if ($o === null) {
                    $errors["picked.{$p['key']}"] = 'Choose one.';

                    continue;
                }

                $total += $o['points'];
                $p['least'] !== null && $o['points'] < $p['least'] && $low[] = $p['words'];
                $parts[] = ['words' => $p['words'], 'said' => $o['words'], 'points' => $o['points']];
            }

            // A sum with a hole in it is never shown.
            $errors === [] || throw ValidationException::withMessages($errors);

            return ['rule' => $of->id, 'name' => $wake['name'], 'parts' => $parts, 'total' => $total, 'need' => $wake['enough'], 'low' => $low, 'enough' => $total >= $wake['enough'] && $low === [], 'words' => $words];
        })->body['enough'] ?? false);
    }

    /** With the score. */
    public function left(string $id, string $to, string $taker, string $words, string $key, StaffMember $me): void
    {
        $this->write($id, 'left', $key, $me, function (TheatreCase $case, SleepState $s) use ($to, $taker, $words): array {
            $s->phase() === 'recovery' || throw new Refusal('This person is not in recovery.');
            $why = $s->stops(SleepRule::now('wake'));
            $why === null || throw new Refusal("{$why} It cannot wait? Write down why, and go at once.");

            return ['to' => $to, 'taker' => $taker, 'words' => $words];
        });
    }

    /** Without the score. It is never stopped, and another person looks at it afterwards. */
    public function without(string $id, string $to, string $taker, string $why, string $second, string $key, StaffMember $me): void
    {
        $this->write($id, 'without', $key, $me, function (TheatreCase $case, SleepState $s) use ($to, $taker, $why, $second): array {
            $s->last('begin') === null && throw new Refusal('No anaesthesia has begun here.');
            $s->phase() !== 'left' || throw new Refusal('This person has left already.');

            return ['to' => $to, 'taker' => $taker, 'why' => $why, 'second' => $second];
        });
    }

    /** Somebody else has looked at a person who left without the score. */
    public function seen(string $id, string $words, string $key, StaffMember $me): void
    {
        $this->write($id, 'seen', $key, $me, function (TheatreCase $case, SleepState $s) use ($words, $me): array {
            $l = $s->last('without') ?? throw new Refusal('Nobody left without the score here.');
            $l->staff_id === $me->id && throw new Refusal('Somebody else has to look at what you wrote.');
            $s->last('seen') === null || throw new Refusal('A colleague has looked at this already.');

            return ['words' => $words];
        });
    }

    public function sign(string $id, string $words, string $key, StaffMember $me): void
    {
        $this->write($id, 'signed', $key, $me, function (TheatreCase $case, SleepState $s) use ($words): array {
            $s->last('begin') === null && throw new Refusal('No anaesthesia has begun here.');
            $s->last('end') === null && throw new Refusal('Write down first when it ended.');
            $s->phase() === 'left' || throw new Refusal('This person is still in recovery. Sign after that.');

            return ['words' => $words];
        });
    }

    public function add(string $id, string $words, string $key, StaffMember $me): void
    {
        $this->write($id, 'added', $key, $me, function (TheatreCase $case, SleepState $s) use ($words): array {
            $s->last('signed') === null && throw new Refusal('It is not signed yet. Write a note.');

            return ['words' => $words];
        });
    }

    /** The stay cannot end while somebody sleeps or lies in recovery and nobody has said how this person left it. */
    public function holds(string $patient): ?string
    {
        if (! $this->on(Centre::query()->findOrFail(app(CentreContext::class)->requireCentreId()))) {
            return null;
        }

        foreach (TheatreCase::query()->whereNull('off_at')->where('patient_id', $patient)->where('created_at', '>', now()->subDays($this->rules->number('backDays')))->get() as $case) {
            if (in_array(SleepState::of($case)->phase(), ['asleep', 'end', 'recovery'], true)) {
                return 'After the anaesthesia nobody has written down how this person left recovery. Do that first, under Theatre, Sleep and recovery. With the score, or with a reason.';
            }
        }

        return null;
    }

    /** @param  Closure(TheatreCase, SleepState, Carbon): array<string, mixed>  $work  Gives back what is written, or stops it */
    private function write(string $id, string $kind, string $key, StaffMember $me, Closure $work, ?string $at = null, ?Centre $centre = null): SleepLine
    {
        return $this->book->alone(function () use ($id, $kind, $key, $me, $work, $at, $centre): SleepLine {
            $there = SleepLine::query()->where('key', $key)->first();

            if ($there !== null) {
                return $there;
            }

            $case = TheatreCase::query()->whereNull('off_at')->findOrFail($id);
            $state = SleepState::of($case);
            $state->last('signed') !== null && ! in_array($kind, ['added', 'seen'], true) && throw new Refusal('This record is signed. Only add to it.');
            $state->all()->count() >= $this->rules->number('mostLines') && throw new Refusal('Too much is written here. Write a letter to the file.');
            $when = $at === null || $centre === null ? now() : $this->when($at, $case, $centre);
            $body = $work($case, $state, $when);
            $line = SleepLine::create(['case_id' => $case->id, 'key' => $key, 'kind' => $kind, 'version' => $case->version, 'body' => [...$body, 'staff' => $me->name], 'staff_id' => $me->id, 'happened_at' => $when]);
            $file = $case->file();
            in_array($kind, ['look', 'unseen', 'begin', 'came', 'left', 'without', 'signed'], true) && $this->log->centre($me, "sleep.{$kind}", ['person' => $case->name()], patientId: $file?->id);

            return $line;
        });
    }

    private function when(string $at, TheatreCase $case, Centre $centre): Carbon
    {
        $when = Carbon::parse($at, Country::of($centre->country)->timezone)->utc();
        $when->isFuture() && throw ValidationException::withMessages(['at' => 'This time has not come yet.']);
        $when->lt(Carbon::parse($case->day)->subDay()) && throw ValidationException::withMessages(['at' => 'This is before the day of the operation.']);

        return $when;
    }
}
