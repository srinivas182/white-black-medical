<?php

declare(strict_types=1);

namespace App\Reports;

/** One group while it is counted. Holds who is in it, so it can be hidden when they are too few. Never leaves this folder. */
final class Part
{
    /** @var array<string, true> */
    public array $people = [];

    public int $count = 0;

    public int $sum = 0;

    public function add(string $person, int $count, int $sum): void
    {
        $person === '' || $this->people[$person] = true;
        $this->count += $count;
        $this->sum += $sum;
    }

    public function join(self $other): void
    {
        $this->people += $other->people;
        $this->count += $other->count;
        $this->sum += $other->sum;
    }

    /** Null: nothing to divide by. */
    public function value(string $measure): ?int
    {
        return match ($measure) {
            'people' => count($this->people), 'wait', 'inside' => $this->count === 0 ? null : (int) round($this->sum / $this->count),
            'missedShare', 'inTime' => $this->count === 0 ? null : (int) (round(20 * $this->sum / $this->count) * 5), 'billed', 'received' => $this->sum, default => $this->count,
        };
    }
}
