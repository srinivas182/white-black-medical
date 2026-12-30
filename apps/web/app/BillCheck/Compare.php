<?php

declare(strict_types=1);

namespace App\BillCheck;

use App\StayFinal\StayFinal;

/**
 * Two bills of one stay, line by line, in whole cents. It says what is different, and never who is right.
 * The differences of all lines together are always the difference of the two totals.
 *
 * @phpstan-import-type Line from StayFinal
 * @phpstan-import-type SideLine from BillSide
 *
 * @phpstan-type Row array{spot: string, item: ?string, name: string, unit: ?string, words: list<string>, ours: ?array{count: int, each: int, cents: int}, theirs: ?array{count: ?int, cents: int}, off: int, state: 'same'|'price'|'count'|'both'|'ours'|'theirs', print: string, each: ?int}
 */
final class Compare
{
    /**
     * @param  list<Line>  $ours
     * @param  list<SideLine>  $theirs
     * @param  array<string, string>  $names  Of our things, for one that stands only on the other bill
     * @return list<Row>
     */
    public static function of(array $ours, array $theirs, array $names = []): array
    {
        $rows = $side = [];

        foreach ($theirs as $l) {
            $spot = $l['item'] ?? 't:'.hash('sha256', self::plain($l['words']));
            $old = $side[$spot] ?? ['item' => $l['item'], 'words' => [], 'count' => 0, 'cents' => 0];
            $side[$spot] = ['item' => $l['item'], 'words' => array_values(array_unique([...$old['words'], $l['words']])), 'count' => $old['count'] === null || $l['count'] === null ? null : $old['count'] + $l['count'], 'cents' => $old['cents'] + $l['cents']];
        }

        foreach ($ours as $l) {
            if ($l['count'] === 0) {
                continue;
            }

            $t = $side[$l['item']] ?? null;
            unset($side[$l['item']]);
            $rows[] = self::row($l['item'], $l['item'], $l['name'], $l['unit'], ['count' => $l['count'], 'each' => $l['cents'], 'cents' => $l['count'] * $l['cents']], $t);
        }

        foreach ($side as $spot => $t) {
            $rows[] = self::row((string) $spot, $t['item'], $t['item'] === null ? $t['words'][0] : ($names[$t['item']] ?? $t['words'][0]), null, null, $t);
        }

        return $rows;
    }

    /**
     * @param  ?array{count: int, each: int, cents: int}  $ours
     * @param  ?array{item: ?string, words: list<string>, count: ?int, cents: int}  $t
     * @return Row
     */
    private static function row(string $spot, ?string $item, string $name, ?string $unit, ?array $ours, ?array $t): array
    {
        $theirs = $t === null ? null : ['count' => $t['count'], 'cents' => $t['cents']];
        // What one costs there, only when it is a whole number of cents.
        $each = $theirs !== null && $theirs['count'] !== null && $theirs['count'] > 0 && $theirs['cents'] % $theirs['count'] === 0 ? intdiv($theirs['cents'], $theirs['count']) : null;
        $counts = $ours !== null && $theirs !== null && ($theirs['count'] === null || $theirs['count'] === $ours['count']);

        return ['spot' => $spot, 'item' => $item, 'name' => $name, 'unit' => $unit, 'words' => $t['words'] ?? [], 'ours' => $ours, 'theirs' => $theirs, 'off' => ($theirs['cents'] ?? 0) - ($ours['cents'] ?? 0), 'each' => $each,
            'state' => match (true) {
                $ours === null => 'theirs', $theirs === null => 'ours', $counts && $theirs['cents'] === $ours['cents'] => 'same', $counts => 'price', $each === $ours['each'] => 'count', default => 'both',
            },
            'print' => hash('sha256', json_encode([$spot, $ours, $theirs], JSON_THROW_ON_ERROR))];
    }

    public static function plain(string $words): string
    {
        return mb_strtolower(str($words)->squish()->toString());
    }
}
