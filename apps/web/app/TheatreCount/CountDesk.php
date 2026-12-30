<?php

declare(strict_types=1);

namespace App\TheatreCount;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Refusal;
use App\Scripts\ScriptCode;
use App\Tenancy\CentreContext;
use App\Theatre\TheatreCase;
use App\Theatre\TheatreDesk;
use App\Updates\Updates;
use App\Wards\WardBook;
use Illuminate\Validation\ValidationException;

/**
 * What goes in has to come out: counted aloud by two people. And whatever was taken out for a laboratory gets there.
 *
 * The program never says that a patient may be closed or may not leave. It only refuses a signed note while a count is wrong and nobody has written what was done.
 */
final readonly class CountDesk
{
    public const string UPDATE = 'theatre-count';

    public function __construct(private CountRules $rules, private TheatreDesk $theatre, private WardBook $book, private Updates $updates, private ScriptCode $codes, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->theatre->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    /* ---------- What the hospital counts ---------- */

    /**
     * @param  list<string>  $items
     * @param  list<array{words: string, last: bool}>  $times
     */
    public function save(array $items, array $times, StaffMember $me): void
    {
        $this->book->alone(function () use ($items, $times, $me): void {
            count(array_unique(array_map(mb_strtolower(...), $items))) === count($items) || throw ValidationException::withMessages(['items' => 'Something stands on the list twice.']);
            array_filter($times, fn (array $t): bool => $t['last']) === [] && throw ValidationException::withMessages(['times' => 'Say which count is the last one.']);
            CountList::query()->whereNull('signed_at')->whereNull('off_at')->update(['off_by' => $me->id, 'off_at' => now()]);
            CountList::create(['body' => ['items' => $items, 'times' => $times], 'made_by' => $me->id]);
            $this->log->centre($me, 'count.list', []);
        });
    }

    public function sign(string $id, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            $list = CountList::query()->whereNull('off_at')->whereNull('signed_at')->findOrFail($id);
            $list->made_by === $me->id && throw new Refusal('Somebody else has to read and sign what you wrote.');
            CountList::now()?->update(['off_by' => $me->id, 'off_at' => now()]);
            $list->update(['signed_by' => $me->id, 'signed_at' => now()]);
            $this->log->centre($me, 'count.list_signed', []);
        });
    }

    /* ---------- The count of one operation ---------- */

    /** @param  list<array{name: string, n: int}>  $items */
    public function in(string $caseId, array $items, string $second, string $key, StaffMember $me): void
    {
        $this->write($caseId, 'in', $key, $me, function () use ($caseId, $items): array {
            // The same words are the same thing, also with other capitals.
            $known = [];

            foreach ([...(CountList::now()->body['items'] ?? []), ...array_keys(CountState::of(CountLine::of($caseId))->want)] as $n) {
                $known[mb_strtolower((string) $n)] ??= (string) $n;
            }

            $out = [];

            foreach ($items as $i) {
                $name = $known[mb_strtolower($i['name'])] ??= $i['name'];
                $out[$name] = ['name' => $name, 'n' => ($out[$name]['n'] ?? 0) + $i['n']];
            }

            count($known) > $this->rules->number('names') && throw new Refusal('There are too many different things on this list.');

            return ['items' => array_values($out)];
        }, $this->second($second, $me));
    }

    /** Written by mistake. The line stays readable. */
    public function undo(string $caseId, int $line, string $words, string $key, StaffMember $me): void
    {
        $this->write($caseId, 'undo', $key, $me, function () use ($caseId, $line, $words): array {
            $lines = CountLine::of($caseId);
            $lines->contains(fn (CountLine $l): bool => $l->id === $line && $l->kind === 'in') || throw new Refusal('Only things that were put in can be taken back here.');
            $lines->contains(fn (CountLine $l): bool => $l->kind === 'undo' && $l->body['of'] === $line) && throw new Refusal('A colleague has taken this back already.');

            return ['of' => $line, 'words' => $words];
        });
    }

    /**
     * @param  array<string, int>  $found  Name => how many
     * @return bool Does it fit?
     */
    public function count(string $caseId, string $time, array $found, string $second, string $key, StaffMember $me): bool
    {
        $line = $this->write($caseId, 'count', $key, $me, function () use ($caseId, $time, $found): array {
            $moment = array_values(array_filter(CountList::now()->body['times'] ?? [], fn (array $t): bool => $t['words'] === $time))[0] ?? throw new Refusal('Your hospital has a new list. Load the page again.');
            $want = CountState::of(CountLine::of($caseId))->want;
            $want === [] && throw new Refusal('Nothing was put in yet. Write that first.');
            array_diff(array_keys($want), array_keys($found)) !== [] && throw new Refusal('Something new was put in meanwhile. Count that too.');

            return ['time' => $time, 'last' => $moment['last'], 'found' => array_map(fn (string $n): array => ['name' => $n, 'found' => $found[$n], 'want' => $want[$n]], array_keys($want))];
        }, $this->second($second, $me));
        $fits = array_filter($line->body['found'], fn (array $f): bool => $f['found'] !== $f['want']) === [];
        $fits || $line->wasRecentlyCreated === false || $this->say($caseId, 'count.wrong', $me);

        return $fits;
    }

    /** It is still not right, and this was done. It never counts as right afterwards. */
    public function settle(string $caseId, bool $picture, string $words, string $doctor, string $key, StaffMember $me): void
    {
        $line = $this->write($caseId, 'settle', $key, $me, function () use ($caseId, $picture, $words, $doctor): array {
            CountState::of(CountLine::of($caseId))->state === 'wrong' || throw new Refusal('The last count is not wrong. Load the page again.');
            $m = StaffMember::query()->where('status', 'active')->find($doctor);

            return ['picture' => $picture, 'words' => $words, 'doctor' => $m !== null && $m->may(Ability::Operate) ? $m->name : throw new Refusal('Choose the doctor who decided it.')];
        });
        $line->wasRecentlyCreated && $this->say($caseId, 'count.settled', $me);
    }

    /** Nobody could count. An emergency is never held up, and the reason stays. */
    public function without(string $caseId, string $why, string $key, StaffMember $me): void
    {
        $line = $this->write($caseId, 'without', $key, $me, function () use ($caseId, $why): array {
            in_array(CountState::of(CountLine::of($caseId))->state, ['wrong', 'settled', 'right'], true) && throw new Refusal('Something was counted already. Write what was done about it.');

            return ['why' => $why];
        });
        $line->wasRecentlyCreated && $this->say($caseId, 'count.without', $me);
    }

    /** Somebody goes and somebody else takes over, in the middle of it. */
    public function team(string $caseId, string $goes, string $comes, string $key, StaffMember $me): void
    {
        $this->write($caseId, 'team', $key, $me, fn (): array => ['goes' => $goes, 'comes' => $comes]);
    }

    /**
     * What holds up a signature. Null: nothing.
     *
     * Asked by the desk of the theatre in the moment of signing. When the hospital has gone back to paper, nothing is asked.
     */
    public function holds(TheatreCase $case): ?string
    {
        if (! $this->on(Centre::query()->findOrFail(app(CentreContext::class)->requireCentreId()))) {
            return null;
        }

        $lines = CountLine::of($case->id);
        $s = CountState::of($lines);

        return match (true) {
            $s->state === 'wrong' => "Stop. The count is wrong. {$s->words()}. Look for it and count again, or write what was done, on the page of the count.",
            ! $s->closes() && ($s->state !== 'none' || CountList::now() !== null) => 'The last count is missing. Count, or write why nobody could, on the page of the count.',
            ! $lines->contains('kind', 'nosample') && ! Sample::query()->where('case_id', $case->id)->whereNull('off_at')->exists() => 'Was something taken out for a laboratory? Say yes or no on the page of the count.',
            default => null,
        };
    }

    /* ---------- Samples ---------- */

    /** @param  array{what: string, side: string, keep: string, over: string}  $said */
    public function sample(string $caseId, array $said, string $second, string $key, StaffMember $me): void
    {
        $other = $this->second($second, $me);
        $this->book->alone(function () use ($caseId, $said, $other, $key, $me): void {
            if (Sample::query()->where('key', $key)->exists()) {
                return;
            }

            $case = $this->case($caseId);
            $wrong = in_array($case->side, ['left', 'right'], true) && in_array($said['side'], ['left', 'right'], true) && $case->side !== $said['side'];
            $wrong && mb_strlen($said['over']) < 5 && throw ValidationException::withMessages(['over' => 'The operation is on the other side. Look again. Is it right all the same? Then write why.']);
            $number = (int) Sample::query()->where('case_id', $caseId)->max('number') + 1;
            $number > $this->rules->number('samples') && throw new Refusal('There are too many samples for one operation.');
            Sample::create(['key' => $key, 'case_id' => $caseId, 'number' => $number, 'code' => $this->codes->fresh(), 'what' => $said['what'], 'side' => $said['side'], 'keep' => $said['keep'] === '' ? null : $said['keep'], 'over' => $wrong ? $said['over'] : null, 'made_by' => $me->id, 'second_id' => $other->id]);
            $this->log->centre($me, 'sample.taken', ['number' => (string) $number, 'person' => $case->name()], patientId: $case->file()?->id);
        });
    }

    public function noSample(string $caseId, string $key, StaffMember $me): void
    {
        $this->write($caseId, 'nosample', $key, $me, function () use ($caseId): array {
            Sample::query()->where('case_id', $caseId)->whereNull('off_at')->exists() && throw new Refusal('There is a sample on the list already.');

            return [];
        });
    }

    public function gone(string $id, string $who, string $to, StaffMember $me): Sample
    {
        return $this->book->alone(function () use ($id, $who, $to, $me): Sample {
            $s = $this->here($id);
            $s->gone_at === null || throw new Refusal('A colleague has written this already.');
            $s->update(['gone_by' => $me->id, 'gone_at' => now(), 'gone_who' => $who, 'gone_to' => $to]);
            $this->log->centre($me, 'sample.gone', ['number' => (string) $s->number, 'person' => $s->case->name(), 'to' => $to], patientId: $s->case->file()?->id);

            return $s;
        });
    }

    /** The laboratory has it. Until then it stays on the list. */
    public function arrived(string $id, string $number, StaffMember $me): Sample
    {
        return $this->book->alone(function () use ($id, $number, $me): Sample {
            $s = $this->here($id);
            $s->gone_at === null && throw new Refusal('Write first who took it away.');
            $s->here_at === null || throw new Refusal('A colleague has written this already.');
            $s->update(['here_by' => $me->id, 'here_at' => now(), 'here_number' => $number === '' ? null : $number]);

            return $s;
        });
    }

    public function sampleOff(string $id, string $words, StaffMember $me): Sample
    {
        return $this->book->alone(function () use ($id, $words, $me): Sample {
            $s = $this->here($id);
            $s->gone_at === null || throw new Refusal('It has left the theatre. Call the laboratory.');
            $s->update(['off_by' => $me->id, 'off_at' => now(), 'off_words' => $words]);
            $this->log->centre($me, 'sample.off', ['number' => (string) $s->number, 'person' => $s->case->name()], patientId: $s->case->file()?->id);

            return $s;
        });
    }

    private function here(string $id): Sample
    {
        $s = Sample::query()->with(['case.patient', 'case.arrival'])->findOrFail($id);

        return $s->off_at === null ? $s : throw new Refusal('This sample was written by mistake, and taken back.');
    }

    private function second(string $id, StaffMember $me): StaffMember
    {
        $m = StaffMember::query()->where('status', 'active')->find($id);

        return $m !== null && $m->id !== $me->id && $m->may(Ability::CheckTheatre) ? $m : throw ValidationException::withMessages(['second' => 'Choose who does it aloud with you.']);
    }

    private function case(string $id): TheatreCase
    {
        $case = TheatreCase::query()->with(['patient', 'arrival'])->whereNull('off_at')->findOrFail($id);
        $case->closed_at === null || throw new Refusal('The note is signed. Add below the note what has to be added.');

        return $case;
    }

    private function say(string $caseId, string $action, StaffMember $me): void
    {
        $case = TheatreCase::query()->with(['patient', 'arrival'])->findOrFail($caseId);
        $this->log->centre($me, $action, ['person' => $case->name()], patientId: $case->file()?->id);
    }

    /** @param  \Closure(): array<string, mixed>  $body */
    private function write(string $caseId, string $kind, string $key, StaffMember $me, \Closure $body, ?StaffMember $second = null): CountLine
    {
        return $this->book->alone(function () use ($caseId, $kind, $key, $me, $body, $second): CountLine {
            $there = CountLine::query()->where('key', $key)->first();

            if ($there !== null) {
                return $there;
            }

            $this->case($caseId);

            return CountLine::create(['key' => $key, 'case_id' => $caseId, 'kind' => $kind, 'body' => [...$body(), 'staff' => $me->name, 'second' => $second?->name], 'staff_id' => $me->id, 'second_id' => $second?->id]);
        });
    }
}
