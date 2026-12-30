<?php

declare(strict_types=1);

namespace App\WardEase;

/**
 * Who comes next on a walk through the ward: the first one after this bed, and at the end again from the first bed.
 * Going on from here, and not "the oldest one first", so nobody is walked past for ever because somebody else sleeps.
 */
final readonly class NextPerson
{
    public const string UPDATE = 'ward-ease';

    /**
     * @template T of array{id: string, name: string, place: ?string}
     *
     * @param  list<T>  $walk  Everybody in the order of the walk, also whoever needs nothing now
     * @param  array<string, bool>  $waits  Whoever is waited for
     * @return ?array{id: string, name: string, place: ?string, left: int} Left: how many wait besides this one
     */
    public static function after(string $here, array $walk, array $waits): ?array
    {
        $at = array_find_key($walk, fn (array $p): bool => $p['id'] === $here);
        $round = $at === null ? $walk : [...array_slice($walk, $at + 1), ...array_slice($walk, 0, $at)];
        $open = array_values(array_filter($round, fn (array $p): bool => $waits[$p['id']] ?? false));

        return $open === [] ? null : ['id' => $open[0]['id'], 'name' => $open[0]['name'], 'place' => $open[0]['place'], 'left' => count($open) - 1];
    }

    /**
     * Whoever looks after somebody walks to the own people. Whoever looks after nobody walks to everybody.
     *
     * @template T of array{id: string, name: string, place: ?string}
     *
     * @param  list<T>  $walk
     * @param  array<string, ?string>  $keepers  Who looks after whom
     * @return list<T>
     */
    public static function mine(array $walk, array $keepers, string $me): array
    {
        $own = array_values(array_filter($walk, fn (array $p): bool => ($keepers[$p['id']] ?? null) === $me));

        return $own === [] ? $walk : $own;
    }
}
