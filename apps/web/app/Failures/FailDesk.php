<?php

declare(strict_types=1);

namespace App\Failures;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Quality\QualityTask;
use App\Quality\TaskDesk;
use App\Refusal;
use App\Updates\Updates;
use App\Wards\WardBook;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * A hospital plans and practises the day when the power, the network or the program is gone.
 * What did not work becomes a task under Quality, and somebody else looks at it. Nothing real is switched off by us.
 */
final readonly class FailDesk
{
    public const string UPDATE = 'failures';

    public function __construct(private Updates $updates, private WardBook $book, private FailRules $rules, private TaskDesk $tasks, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->book->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    /** Tasks live under Quality. Without it a point stays open here. */
    public function gives(Centre $centre): bool
    {
        return $this->updates->has(TaskDesk::UPDATE, $centre);
    }

    /** @param  list<array{key: ?string, words: string, who: string, minutes: ?int}>  $steps */
    public function plan(string $kind, array $steps, int $days, string $words, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($kind, $steps, $days, $words, $key, $me): void {
            if (FailPlan::query()->where('key', $key)->exists()) {
                return;
            }

            FailPlan::query()->where(['kind' => $kind, 'state' => 'waits'])->exists() && throw new Refusal('A new plan waits already. Somebody has to say yes or no to it first.');
            $used = [];
            $rows = array_map(function (array $s) use (&$used): array {
                // A step that stays keeps its key, so that practices can be compared.
                $name = $s['key'] !== null && ! in_array($s['key'], $used, true) ? $s['key'] : str()->lower(str()->random(8));
                $used[] = $name;

                return ['key' => $name, 'words' => $s['words'], 'who' => $s['who'], 'minutes' => $s['minutes']];
            }, $steps);
            FailPlan::create(['kind' => $kind, 'steps' => $rows, 'days' => $days, 'words' => $words, 'key' => $key, 'made_by' => $me->id]);
            $this->log->centre($me, 'failure.plan', ['what' => $this->rules->kinds[$kind]['title']]);
        });
    }

    public function answer(string $id, bool $yes, ?string $words, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $yes, $words, $me): void {
            $plan = FailPlan::query()->findOrFail($id);
            $plan->state === 'waits' || throw new Refusal('Somebody has answered this already.');
            // Whoever wrote it may take it back, but never agree it.
            $yes && $plan->made_by === $me->id && throw new Refusal('Somebody else has to say yes to your own plan.');
            $plan->update(['state' => $yes ? 'agreed' : 'no', 'answered_by' => $me->id, 'answered_at' => now(), 'no_words' => $yes ? null : $words]);
            $this->log->centre($me, $yes ? 'failure.agreed' : 'failure.refused', ['what' => $this->rules->kinds[$plan->kind]['title']]);
        });
    }

    public static function agreed(string $kind): ?FailPlan
    {
        return FailPlan::query()->where(['kind' => $kind, 'state' => 'agreed'])->orderByDesc('answered_at')->orderByDesc('id')->first();
    }

    /** @param  list<string>  $people */
    public function start(string $kind, string $places, array $people, string $key, StaffMember $me): FailPractice
    {
        return $this->book->alone(function () use ($kind, $places, $people, $key, $me): FailPractice {
            $first = FailPractice::query()->where('key', $key)->first();

            if ($first !== null) {
                return $first;
            }

            $plan = self::agreed($kind) ?? throw new Refusal('Write the plan first. A second person has to say yes to it.');
            FailPractice::query()->whereNull('ended_at')->exists() && throw new Refusal('A practice is running already. End that one first.');
            StaffMember::query()->where('status', 'active')->whereIn('id', $people)->count() === count($people) || throw ValidationException::withMessages(['people' => 'Choose who takes part.']);
            $practice = FailPractice::create(['plan_id' => $plan->id, 'places' => $places, 'people' => $people, 'key' => $key, 'made_by' => $me->id]);
            $this->log->centre($me, 'failure.started', ['what' => $this->rules->kinds[$kind]['title']]);

            return $practice;
        });
    }

    /** @param  'done'|'missing'|'open'  $state */
    public function mark(string $id, string $step, string $state, ?string $words, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $step, $state, $words, $key, $me): void {
            if (FailMark::query()->where('key', $key)->exists()) {
                return;
            }

            $practice = $this->running($id);
            $now = self::steps($practice)->get($step) ?? abort(404);

            // Two people tap at the same time: the first one gives the minute.
            if ($now['state'] === $state) {
                return;
            }

            FailMark::create(['practice_id' => $practice->id, 'step' => $step, 'state' => $state, 'words' => $words, 'key' => $key, 'made_by' => $me->id]);
        });
    }

    public function end(string $id, bool $stopped, string $words, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $stopped, $words, $me): void {
            $practice = $this->running($id);
            $practice->update(['ended_at' => now(), 'ended_by' => $me->id, 'stopped' => $stopped, 'words' => $words]);
            $this->log->centre($me, $stopped ? 'failure.stopped' : 'failure.ended', ['what' => $this->rules->kinds[$practice->plan->kind]['title']]);
        });
    }

    public function give(string $id, string $step, string $title, string $who, string $due, string $key, Centre $centre, StaffMember $me): void
    {
        $this->gives($centre) || throw new Refusal('Tasks stand under Quality. It is not turned on in your hospital.');
        $this->book->alone(function () use ($id, $step, $title, $who, $due, $key, $centre, $me): void {
            $practice = FailPractice::query()->with('plan')->whereNotNull('ended_at')->findOrFail($id);
            self::points($practice)->has($step) || abort(404);

            if (QualityTask::query()->where('key', $key)->exists()) {
                return;
            }

            QualityTask::query()->where(['practice_id' => $practice->id, 'line' => $step])->exists() && throw new Refusal('Somebody has it already.');
            $this->tasks->give(['practice_id' => $practice->id, 'line' => $step], $title, $who, $due, $key, $centre, $me);
        });
    }

    /** Somebody else looks if it is really better. The same rule as for every repair under Quality. */
    public function look(string $id, string $step, bool $fine, string $words, StaffMember $me): void
    {
        $task = QualityTask::query()->where(['practice_id' => $id, 'line' => $step])->firstOrFail();
        $this->tasks->judge($task->id, $fine, $words, $me);
    }

    /** @return Collection<string, array{key: string, words: string, who: string, minutes: ?int, state: string, at: ?Carbon, said: ?string, by: ?string}> */
    public static function steps(FailPractice $p): Collection
    {
        $marks = FailMark::query()->where('practice_id', $p->id)->orderBy('id')->get()->keyBy('step');

        return collect($p->plan->steps)->mapWithKeys(function (array $s) use ($marks, $p): array {
            $m = $marks->get($s['key']);
            $state = match ($m?->state) {
                'done' => 'done', 'missing' => 'missing', default => $p->ended_at !== null && ! $p->stopped ? 'nobody' : 'open'
            };

            $m = $m?->state === 'open' ? null : $m;

            return [$s['key'] => ['key' => $s['key'], 'words' => $s['words'], 'who' => $s['who'], 'minutes' => $s['minutes'], 'state' => $state, 'at' => $m?->created_at, 'said' => $m?->words, 'by' => $m?->made_by]];
        });
    }

    /**
     * What did not work. When something real came between, what nobody got to says nothing.
     *
     * @return Collection<string, array{key: string, words: string, who: string, minutes: ?int, state: string, at: ?Carbon, said: ?string, by: ?string}>
     */
    public static function points(FailPractice $p): Collection
    {
        return $p->ended_at === null ? new Collection : self::steps($p)->whereIn('state', ['missing', 'nobody']);
    }

    /** The call to the support belongs to a practice that runs. */
    public function runs(string $id): string
    {
        return $this->running($id)->id;
    }

    private function running(string $id): FailPractice
    {
        $practice = FailPractice::query()->with('plan')->findOrFail($id);

        return $practice->ended_at === null ? $practice : throw new Refusal('This practice is over.');
    }
}
