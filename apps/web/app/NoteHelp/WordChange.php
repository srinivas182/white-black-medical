<?php

declare(strict_types=1);

namespace App\NoteHelp;

/** How much of a draft a person changed, in words. Not in letters: a comma is no change. */
final class WordChange
{
    /** Longer notes are compared by their first part. Enough to know, and quick. */
    private const int MOST = 1500;

    /** @return int Percent, 0 to 100 */
    public static function percent(string $draft, string $signed): int
    {
        [$a, $b] = [self::words($draft), self::words($signed)];

        if ($a === [] || $b === []) {
            return $a === $b ? 0 : 100;
        }

        // The longest row of words that stands in both, in order.
        $before = array_fill(0, count($b) + 1, 0);

        foreach ($a as $word) {
            $now = [0];

            foreach ($b as $j => $other) {
                $now[] = $word === $other ? $before[$j] + 1 : max($before[$j + 1], $now[$j]);
            }

            $before = $now;
        }

        return (int) round(100 * (1 - $before[count($b)] / max(count($a), count($b))));
    }

    /** @return list<string> */
    private static function words(string $text): array
    {
        return array_slice(preg_split('/[^\\p{L}\\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, self::MOST);
    }
}
