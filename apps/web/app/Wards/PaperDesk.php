<?php

declare(strict_types=1);

namespace App\Wards;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Patient;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * A ward without network. The list of a ward leaves the program on paper, and what people wrote on it comes back later,
 * with the time when it happened and two names: who did it, and who typed it. No medicines: they stay on the medicine paper of the hospital.
 */
final readonly class PaperDesk
{
    public const string UPDATE = 'ward-paper';

    public function __construct(private WardBook $book, private Updates $updates, private ActivityLog $log, private WardGate $gate, private WardRules $rules) {}

    public function on(Centre $centre): bool
    {
        return $this->book->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    /** @return Collection<int, Ward> The wards where this person works now */
    public function wards(Centre $centre, StaffMember $me): Collection
    {
        return Ward::query()->where('active', true)->orderBy('name')->orderBy('id')->get()->toBase()->filter(fn (Ward $w): bool => $this->gate->shows($centre, $me, $w->id))->values();
    }

    public function ward(string $id, Centre $centre, StaffMember $me): Ward
    {
        return $this->wards($centre, $me)->firstWhere('id', $id) ?? abort(404);
    }

    /** @param  'page'|'kept'  $way  Kept: from the locked list, when there was no network. It arrives later. */
    public function printed(string $ward, int $people, string $way, Carbon $at, string $key, Centre $centre, StaffMember $me): void
    {
        $this->book->alone(function () use ($ward, $people, $way, $at, $key, $centre, $me): void {
            if (WardPrint::query()->where('key', $key)->exists()) {
                return;
            }

            // What was printed stands here, also when this person works on another ward by now.
            $w = $way === 'kept' ? Ward::query()->findOrFail($ward) : $this->ward($ward, $centre, $me);
            WardPrint::create(['ward_id' => $w->id, 'people' => $people, 'way' => $way, 'printed_at' => min($at, now()), 'made_by' => $me->id, 'key' => $key]);
            $this->log->centre($me, 'paper.printed', ['what' => $w->name, 'many' => (string) $people]);
        });
    }

    public function number(string $title, string $phone, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($title, $phone, $key, $me): void {
            if (WardNumber::query()->where('key', $key)->exists()) {
                return;
            }

            WardNumber::query()->whereNull('off_at')->count() < $this->rules->paper['mostNumbers'] || throw new Refusal("At most {$this->rules->paper['mostNumbers']} numbers. A long card does not help in a hurry.");
            WardNumber::create(['title' => $title, 'phone' => $phone, 'place' => 1 + (int) WardNumber::query()->max('place'), 'made_by' => $me->id, 'key' => $key]);
            $this->log->centre($me, 'paper.number', ['what' => $title]);
        });
    }

    public function numberOff(string $id, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            $n = WardNumber::query()->whereNull('off_at')->findOrFail($id);
            $n->update(['off_at' => now(), 'off_by' => $me->id]);
            $this->log->centre($me, 'paper.number_off', ['what' => $n->title]);
        });
    }

    public function gap(string $ward, Carbon $from, Carbon $until, string $why, ?string $words, string $key, Centre $centre, StaffMember $me): WardGap
    {
        return $this->book->alone(function () use ($ward, $from, $until, $why, $words, $key, $centre, $me): WardGap {
            $known = WardGap::query()->where('key', $key)->first();

            if ($known !== null) {
                return $known;
            }

            $w = $this->ward($ward, $centre, $me);
            $until->isFuture() && throw ValidationException::withMessages(['until' => 'This time has not come yet. Write it down when the network is back.']);
            $until->gt($from) || throw ValidationException::withMessages(['until' => 'The end has to be after the beginning.']);
            $from->lt(now()->subDays($this->rules->paper['oldestDays'])) && throw ValidationException::withMessages(['from' => "At most {$this->rules->paper['oldestDays']} days back."]);
            $from->diffInHours($until) > $this->rules->paper['longestHours'] && throw ValidationException::withMessages(['until' => "At most {$this->rules->paper['longestHours']} hours. Write a longer time in parts."]);
            WardGap::query()->where('ward_id', $w->id)->where('from_at', '<', $until)->where('until_at', '>', $from)->exists() && throw new Refusal('This time stands there already, or a part of it. Open that one.');
            $gap = WardGap::create(['ward_id' => $w->id, 'from_at' => $from, 'until_at' => $until, 'why' => $why, 'words' => $words, 'made_by' => $me->id, 'key' => $key]);
            $this->log->centre($me, 'paper.gap', ['what' => $w->name]);

            return $gap;
        });
    }

    /** @param  array{stay: string, kind: string, task: ?string, words: ?string, at: Carbon, by: string, key: string}  $said */
    public function late(string $gap, array $said, Centre $centre, StaffMember $me): void
    {
        $this->book->alone(function () use ($gap, $said, $centre, $me): void {
            if (WardLate::query()->where('key', $said['key'])->exists()) {
                return;
            }

            $g = $this->open($gap, $centre, $me);
            $stay = self::people($g)->firstWhere('id', $said['stay']) ?? throw new Refusal('This patient was not on the ward in this time.');
            $said['at']->betweenIncluded($g->from_at, $g->until_at) || throw ValidationException::withMessages(['at' => 'This is not inside the time without network. What was done later stands in the program already.']);
            $who = StaffMember::query()->find($said['by']);
            $who !== null && $who->may(Ability::UseWardPaper) || throw ValidationException::withMessages(['by' => 'Choose whose name stands on the paper.']);
            $task = $said['kind'] === 'task' && $said['task'] !== null ? WardTask::query()->where('stay_id', $stay->id)->find($said['task']) : null;
            $said['kind'] !== 'task' || $task !== null || throw ValidationException::withMessages(['task' => 'Choose the task.']);
            $said['kind'] === 'task' || $said['words'] !== null || throw ValidationException::withMessages(['words' => 'Write what stands on the paper, 3 to 500 letters.']);
            $said['words'] !== null && WardSetDesk::dose($said['words']) && throw ValidationException::withMessages(['words' => 'This looks like a medicine with a dose. It stays on the medicine paper of your hospital. Write here only the rest.']);

            if ($task !== null) {
                $task->done_at === null && $task->off_at === null || throw new Refusal('This task is finished in the program already.');
                $task->created_at->copy()->startOfMinute()->lte($said['at']) || throw ValidationException::withMessages(['at' => 'The doctor ordered this later. Look at the time again.']);
                $task->update(['done_at' => $said['at'], 'done_by' => $who->id, 'end_words' => $said['words']]);
            }

            WardLate::create(['gap_id' => $g->id, 'stay_id' => $stay->id, 'patient_id' => $stay->patient_id, 'kind' => $said['kind'], 'task_id' => $task?->id, 'words' => $said['words'], 'happened_at' => $said['at'], 'done_by' => $who->id, 'made_by' => $me->id, 'key' => $said['key']]);
            $this->log->centre($me, 'paper.typed', ['person' => $this->name($stay->patient_id)], patientId: $stay->patient_id);
        });
    }

    /** A line that does not fit the paper stays readable, with the reason. A task goes back to open. */
    public function wrong(string $gap, string $id, string $why, string $key, Centre $centre, StaffMember $me): void
    {
        $this->book->alone(function () use ($gap, $id, $why, $key, $centre, $me): void {
            if (WardLate::query()->where('key', $key)->exists()) {
                return;
            }

            $g = $this->open($gap, $centre, $me);
            $line = WardLate::query()->where('gap_id', $g->id)->where('kind', '<>', 'wrong')->findOrFail($id);
            WardLate::query()->where('on_id', $line->id)->exists() && throw new Refusal('This line is marked as wrong already.');
            WardLate::create([...$line->only(['gap_id', 'stay_id', 'patient_id', 'done_by']), 'kind' => 'wrong', 'on_id' => $line->id, 'words' => $why, 'happened_at' => $line->happened_at, 'made_by' => $me->id, 'key' => $key]);
            $line->task_id === null ?: WardTask::query()->findOrFail($line->task_id)->update(['done_at' => null, 'done_by' => null, 'end_words' => null]);
            $this->log->centre($me, 'paper.wrong', ['person' => $this->name($line->patient_id)], patientId: $line->patient_id);
        });
    }

    /** @param  'in'|'none'|'again'  $kind */
    public function look(string $gap, string $stay, string $kind, string $key, Centre $centre, StaffMember $me): void
    {
        $this->book->alone(function () use ($gap, $stay, $kind, $key, $centre, $me): void {
            if (WardGapLook::query()->where('key', $key)->exists()) {
                return;
            }

            $g = $this->open($gap, $centre, $me);
            $s = self::people($g)->firstWhere('id', $stay) ?? throw new Refusal('This patient was not on the ward in this time.');
            $lines = self::counting(WardLate::query()->where(['gap_id' => $g->id, 'stay_id' => $s->id])->orderBy('created_at')->orderBy('id')->get()->toBase());
            $kind === 'none' && $lines->isNotEmpty() && throw new Refusal('Something was typed in for this patient. Choose "All is typed in".');
            $kind === 'in' && $lines->isEmpty() && throw new Refusal('Nothing is typed in for this patient. Stood nothing on the paper? Then choose that.');
            WardGapLook::create(['gap_id' => $g->id, 'stay_id' => $s->id, 'patient_id' => $s->patient_id, 'kind' => $kind, 'made_by' => $me->id, 'key' => $key]);
        });
    }

    /** The second person has the paper in the hand, and compares. */
    public function finish(string $gap, ?string $lesson, Centre $centre, StaffMember $me): void
    {
        $this->book->alone(function () use ($gap, $lesson, $centre, $me): void {
            $g = $this->open($gap, $centre, $me);
            $marks = self::marks($g);
            $left = self::people($g)->filter(fn (Stay $s): bool => ! in_array($marks->get($s->id)?->kind, ['in', 'none'], true))->count();
            $left === 0 || throw new Refusal($left === 1 ? 'One patient is still missing.' : "{$left} patients are still missing.");
            WardLate::query()->where(['gap_id' => $g->id, 'made_by' => $me->id])->exists() || $marks->contains('made_by', $me->id) ? throw new Refusal('You typed a part of it. Somebody else has to compare it with the paper.') : null;
            $g->update(['checked_by' => $me->id, 'checked_at' => now(), 'lesson' => $lesson]);
            $this->log->centre($me, 'paper.checked', ['what' => (string) Ward::query()->whereKey($g->ward_id)->value('name')]);
        });
    }

    /** @param  array{ward: string, day: string, people: list<string>, steps: list<string>, minutes: ?int, words: string, key: string}  $said */
    public function drill(array $said, Centre $centre, StaffMember $me): void
    {
        $this->book->alone(function () use ($said, $centre, $me): void {
            if (WardDrill::query()->where('key', $said['key'])->exists()) {
                return;
            }

            $w = $this->ward($said['ward'], $centre, $me);
            $said['day'] <= Country::of($centre->country)->today()->toDateString() || throw ValidationException::withMessages(['day' => 'Write it down when it is over.']);
            StaffMember::query()->whereIn('id', $said['people'])->count() === count($said['people']) || throw ValidationException::withMessages(['people' => 'Choose who took part.']);
            WardDrill::create(['ward_id' => $w->id, 'day' => $said['day'], 'people' => $said['people'], 'steps' => $said['steps'], 'minutes' => $said['minutes'], 'words' => $said['words'], 'made_by' => $me->id, 'key' => $said['key']]);
            $this->log->centre($me, 'paper.drill', ['what' => $w->name, 'day' => $said['day']]);
        });
    }

    public function rule(int $days, string $words, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($days, $words, $key, $me): void {
            if (WardDrillRule::query()->where('key', $key)->exists()) {
                return;
            }

            WardDrillRule::create(['days' => $days, 'words' => $words, 'made_by' => $me->id, 'key' => $key]);
            $this->log->centre($me, 'paper.rule', ['many' => (string) $days, 'why' => $words]);
        });
    }

    /** @return Collection<int, Stay> Who lay on this ward in this time */
    public static function people(WardGap $gap): Collection
    {
        $stays = BedTime::query()->whereIn('bed_id', Bed::query()->where('ward_id', $gap->ward_id)->select('id'))->where('from_at', '<', $gap->until_at)->where(fn ($q) => $q->whereNull('until_at')->orWhere('until_at', '>', $gap->from_at))->pluck('stay_id')->unique();

        // Never here, a mistake: nothing can stand on paper about it.
        return Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->whereIn('id', $stays)->where(fn ($q) => $q->whereNull('way')->orWhere('way', '<>', 'mistake'))->orderBy('in_at')->orderBy('id')->get()->toBase();
    }

    /** @return Collection<string, WardGapLook> The newest one of each stay */
    public static function marks(WardGap $gap): Collection
    {
        return WardGapLook::query()->where('gap_id', $gap->id)->orderBy('created_at')->orderBy('id')->get()->toBase()->keyBy('stay_id');
    }

    /**
     * @param  Collection<int, WardLate>  $lines
     * @return Collection<int, WardLate> Without the wrong ones
     */
    public static function counting(Collection $lines): Collection
    {
        $wrong = $lines->pluck('on_id')->filter()->all();

        return $lines->filter(fn (WardLate $l): bool => $l->kind !== 'wrong' && ! in_array($l->id, $wrong, true))->values();
    }

    private function open(string $id, Centre $centre, StaffMember $me): WardGap
    {
        $gap = WardGap::query()->findOrFail($id);
        $this->gate->shows($centre, $me, $gap->ward_id) || abort(403);

        return $gap->checked_at === null ? $gap : throw new Refusal('This time is finished. Two people have looked at it.');
    }

    private function name(string $patient): string
    {
        return Patient::query()->withoutGlobalScope('real')->findOrFail($patient)->name();
    }
}
