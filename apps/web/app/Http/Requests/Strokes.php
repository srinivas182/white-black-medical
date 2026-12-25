<?php

declare(strict_types=1);

namespace App\Http\Requests;

/** A signature as lines. Points on a paper of 600 by 200, anything else is left out. */
final class Strokes
{
    /** @return list<list<array{0: int, 1: int}>> */
    public static function read(string $json): array
    {
        $raw = json_decode($json ?: '[]', true);
        $lines = [];

        foreach (array_slice(is_array($raw) ? $raw : [], 0, 60) as $line) {
            $points = [];

            foreach (array_slice(is_array($line) ? $line : [], 0, 600) as $p) {
                is_array($p) && is_numeric($p[0] ?? null) && is_numeric($p[1] ?? null) && $points[] = [max(0, min(600, (int) $p[0])), max(0, min(200, (int) $p[1]))];
            }

            $points === [] || $lines[] = $points;
        }

        return $lines;
    }
}
