<?php

declare(strict_types=1);

namespace App\TheatrePlan;

/**
 * Two operations that need the same room, person or tool at the same time. Only counts, never moves anything.
 *
 * @phpstan-type Block array{case: string, name: string, room: string, people: list<string>, tools: list<string>, from: int, till: int}
 * @phpstan-type Clash array{kind: 'room'|'person'|'tool'|'away', what: string, with: ?string}
 */
final readonly class PlanClash
{
    /**
     * @param  Block  $a
     * @param  iterable<Block>  $others
     * @param  array<string, int>  $minutes  Room or tool => seconds between two operations
     * @param  list<string>  $away
     * @return list<Clash>
     */
    public static function of(array $a, iterable $others, array $minutes, array $away): array
    {
        $out = array_map(fn (string $id): array => ['kind' => 'away', 'what' => $id, 'with' => null], array_values(array_intersect($a['people'], $away)));

        foreach ($others as $b) {
            if ($b['case'] === $a['case']) {
                continue;
            }

            $meets = fn (int $rest): bool => $a['from'] < $b['till'] + $rest && $b['from'] < $a['till'] + $rest;
            $a['room'] === $b['room'] && $meets($minutes[$a['room']] ?? 0) && $out[] = ['kind' => 'room', 'what' => $a['room'], 'with' => $b['case']];

            foreach ($meets(0) ? array_intersect($a['people'], $b['people']) : [] as $id) {
                $out[] = ['kind' => 'person', 'what' => $id, 'with' => $b['case']];
            }

            foreach (array_intersect($a['tools'], $b['tools']) as $id) {
                $meets($minutes[$id] ?? 0) && $out[] = ['kind' => 'tool', 'what' => $id, 'with' => $b['case']];
            }
        }

        return $out;
    }
}
