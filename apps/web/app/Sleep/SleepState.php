<?php

declare(strict_types=1);

namespace App\Sleep;

use App\Theatre\TheatreCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Where somebody is between the first look and leaving recovery. Worked out from the lines, nothing is stored twice. */
final readonly class SleepState
{
    /** @param  Collection<int, SleepLine>  $lines  In the order in which they were written */
    private function __construct(private int $version, private Collection $lines) {}

    /** @param  ?Collection<int, SleepLine>  $lines */
    public static function of(TheatreCase $case, ?Collection $lines = null): self
    {
        return new self($case->version, $lines ?? SleepLine::query()->where('case_id', $case->id)->orderBy('id')->get()->toBase());
    }

    public function last(string ...$kinds): ?SleepLine
    {
        return $this->lines->whereIn('kind', $kinds)->last();
    }

    /** @return Collection<int, SleepLine> */
    public function all(): Collection
    {
        return $this->lines;
    }

    /** @return 'none'|'old'|'go'|'wait'|'unseen' Old: something else is planned since then */
    public function look(): string
    {
        $l = $this->last('look', 'unseen');

        return match (true) {
            $l === null => 'none',
            $l->version !== $this->version && $this->last('begin') === null => 'old',
            $l->kind === 'unseen' => 'unseen',
            default => $l->body['go'] === true ? 'go' : 'wait',
        };
    }

    /** @return 'look'|'ready'|'asleep'|'end'|'recovery'|'left' */
    public function phase(): string
    {
        return match (true) {
            $this->last('left', 'without') !== null => 'left',
            $this->last('came') !== null => 'recovery',
            $this->last('end') !== null => 'end',
            $this->last('begin') !== null => 'asleep',
            in_array($this->look(), ['go', 'unseen'], true) => 'ready',
            default => 'look',
        };
    }

    /** What stands between this person and leaving recovery. Null: the score is there. */
    public function stops(?SleepRule $rule): ?string
    {
        if ($rule === null) {
            return 'Your hospital has not signed a recovery score yet. Use your paper, and write down below why this page has none.';
        }

        $wake = $rule->wake();
        $since = $this->last('came')->id ?? 0;
        $scores = $this->lines->where('kind', 'score')->filter(fn (SleepLine $l): bool => $l->id > $since && $l->body['rule'] === $rule->id)->values();
        $last = $scores->last();

        return match (true) {
            $last === null => 'Take the score first.',
            $last->body['enough'] !== true => 'The last score is not enough. Take it again later, or call the anaesthetist.',
            $last->happened_at->lt(now()->subMinutes($wake['again'])) => 'The last score is too old. Take it once more before this person leaves.',
            $scores->slice(-$wake['times'])->filter(fn (SleepLine $l): bool => $l->body['enough'] === true)->count() < $wake['times'] => "Your hospital wants {$wake['times']} scores in a row that are enough.",
            default => null,
        };
    }

    /** When the next score is due. Null: not in recovery, or no rule. */
    public function due(?SleepRule $rule): ?Carbon
    {
        $came = $this->last('came');

        if ($rule === null || $came === null || $this->phase() !== 'recovery') {
            return null;
        }

        $score = $this->last('score');

        // The first one at once.
        return $score === null || $score->id < $came->id ? $came->happened_at : $score->happened_at->copy()->addMinutes($rule->wake()['again']);
    }
}
