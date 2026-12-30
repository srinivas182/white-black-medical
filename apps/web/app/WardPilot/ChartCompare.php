<?php

declare(strict_types=1);

namespace App\WardPilot;

/**
 * Two charts of one day, line by line. It compares letters and numbers, and says nothing about an illness.
 *
 * @phpstan-type Item array{kind: string, words: string, value: string, at: ?int}
 * @phpstan-type Row array{line: int, kind: string, words: string, state: 'same'|'value'|'time'|'ours'|'theirs', ours: ?Item, theirs: ?Item, minutes: ?int}
 */
final class ChartCompare
{
    /**
     * @param  list<Item>  $ours
     * @param  list<Item>  $theirs
     * @param  int  $allowed  Minutes that may lie between, written by the hospital
     * @param  int  $far  Further apart they are two things, and not one
     * @return list<Row> In the order of the day. The number of a line never changes for the same two charts
     */
    public static function of(array $ours, array $theirs, int $allowed, int $far): array
    {
        $pairs = [];

        foreach ($ours as $i => $a) {
            foreach ($theirs as $j => $b) {
                if ($a['kind'] !== $b['kind'] || self::plain($a['words']) !== self::plain($b['words'])) {
                    continue;
                }

                $off = $a['at'] === null || $b['at'] === null ? 0 : intdiv(abs($a['at'] - $b['at']), 60);
                // The nearest in time belong together. Of two that are as near, the one that says the same.
                $off <= $far && $pairs[] = [$off, self::value($a) === self::value($b) ? 0 : 1, $i, $j];
            }
        }

        sort($pairs);
        $rows = $usedOurs = $usedTheirs = [];

        foreach ($pairs as [$off, $other, $i, $j]) {
            if (isset($usedOurs[$i]) || isset($usedTheirs[$j])) {
                continue;
            }

            $usedOurs[$i] = $usedTheirs[$j] = true;
            $rows[] = self::row($ours[$i], $theirs[$j], $other === 1 ? 'value' : ($off > $allowed ? 'time' : 'same'), $off);
        }

        foreach ($ours as $i => $a) {
            isset($usedOurs[$i]) || $rows[] = self::row($a, null, 'ours', null);
        }

        foreach ($theirs as $j => $b) {
            isset($usedTheirs[$j]) || $rows[] = self::row(null, $b, 'theirs', null);
        }

        usort($rows, fn (array $a, array $b): int => [self::at($a), $a['kind'], $a['words'], $a['state'], self::text($a)] <=> [self::at($b), $b['kind'], $b['words'], $b['state'], self::text($b)]);

        return array_map(fn (array $r, int $n): array => ['line' => $n, ...$r], $rows, array_keys($rows));
    }

    /** "5 mg" and "5mg" are the same, "5 mg" and "50 mg" never. */
    public static function plain(string $words): string
    {
        return str_replace([' ', "\u{00a0}"], '', str_replace(',', '.', mb_strtolower(trim($words))));
    }

    /** @param  Item  $i */
    private static function value(array $i): string
    {
        $plain = self::plain($i['value']);

        return is_numeric($plain) ? (string) (float) $plain : $plain;
    }

    /**
     * @param  ?Item  $ours
     * @param  ?Item  $theirs
     * @param  'same'|'value'|'time'|'ours'|'theirs'  $state
     * @return array{kind: string, words: string, state: 'same'|'value'|'time'|'ours'|'theirs', ours: ?Item, theirs: ?Item, minutes: ?int}
     */
    private static function row(?array $ours, ?array $theirs, string $state, ?int $minutes): array
    {
        $one = $ours ?? $theirs ?? ['kind' => '', 'words' => ''];

        return ['kind' => $one['kind'], 'words' => $one['words'], 'state' => $state, 'ours' => $ours, 'theirs' => $theirs, 'minutes' => $minutes];
    }

    /** @param  array{ours: ?Item, theirs: ?Item}  $r */
    private static function at(array $r): int
    {
        return $r['ours']['at'] ?? $r['theirs']['at'] ?? 0;
    }

    /** @param  array{ours: ?Item, theirs: ?Item}  $r */
    private static function text(array $r): string
    {
        return ($r['ours']['value'] ?? '').'|'.($r['theirs']['value'] ?? '').'|'.($r['theirs']['at'] ?? '');
    }
}
