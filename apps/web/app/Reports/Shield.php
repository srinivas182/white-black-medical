<?php

declare(strict_types=1);

namespace App\Reports;

/**
 * No answer about a group that is smaller than the safe number, also not when somebody takes the other groups off the sum.
 * Pure rules, without a database.
 */
final readonly class Shield
{
    public function __construct(private int $safe, private int $round, private int $roundMoney) {}

    /**
     * Which groups stay hidden. When the hidden ones together are still too few, the next smallest group is hidden too.
     *
     * @param  array<string, Part>  $parts
     * @return list<string>
     */
    public function hidden(array $parts): array
    {
        $size = fn (string $key): int => count($parts[$key]->people);
        $filled = array_values(array_filter(array_map(strval(...), array_keys($parts)), fn (string $key): bool => $size($key) > 0));
        usort($filled, fn (string $a, string $b): int => $size($a) <=> $size($b) ?: strcmp($a, $b));
        $hidden = array_values(array_filter($filled, fn (string $key): bool => $size($key) < $this->safe));

        if ($hidden === []) {
            return [];
        }

        $together = [];

        foreach ($hidden as $key) {
            $together += $parts[$key]->people;
        }

        foreach (array_slice($filled, count($hidden)) as $next) {
            if (count($together) >= $this->safe && count($hidden) > 1) {
                break;
            }

            $hidden[] = $next;
            $together += $parts[$next]->people;
        }

        return $hidden;
    }

    /** Nobody at all may be said. One to nine may not. */
    public function mayShow(Part $part): bool
    {
        return $part->people === [] ? $part->count === 0 && $part->sum === 0 : count($part->people) >= $this->safe;
    }

    /** Rounded numbers do not tell who came in between two answers. */
    public function round(?int $value, string $unit): ?int
    {
        $to = match ($unit) {
            'count' => $this->round, 'money' => $this->roundMoney, default => 1,
        };

        return $value === null ? null : (int) round($value / $to) * $to;
    }
}
