<?php

declare(strict_types=1);

namespace App\SafetyReview;

/**
 * Our own list of what can go wrong, as it stands in docs/safety/threats.md. Read, never written: it belongs to the program and changes with it.
 *
 * @phpstan-type Threat array{number: int, danger: string, answer: string, state: string, open: bool, tested: bool}
 */
final readonly class ThreatBook
{
    public function __construct(private string $file) {}

    /** @return list<Threat> Empty when the list did not come along to this server */
    public function all(): array
    {
        $rows = [];

        foreach (is_file($this->file) ? (array) file($this->file, FILE_IGNORE_NEW_LINES) : [] as $line) {
            if (preg_match('/^\|\s*(\d+)\s*\|(.*)\|\s*$/', (string) $line, $m) !== 1) {
                continue;
            }

            $cells = array_map(fn (string $c): string => trim(str_replace(['**', '`', '\\|'], ['', '', '|'], $c)), preg_split('/(?<!\\\\)\|/', $m[2]) ?: []);
            count($cells) === 3 && $rows[] = ['number' => (int) $m[1], 'danger' => $cells[0], 'answer' => $cells[1], 'state' => $cells[2], 'open' => preg_match('/^(Built|Repaired)/', $cells[2]) !== 1 || preg_match('/\bOpen\b|not tested|in part/i', $cells[2]) === 1, 'tested' => preg_match('/(?<!not )\btested\b/i', $cells[2]) === 1];
        }

        usort($rows, fn (array $a, array $b): int => $a['number'] <=> $b['number']);

        return $rows;
    }

    /** @return ?Threat */
    public function one(int $number): ?array
    {
        return array_column($this->all(), null, 'number')[$number] ?? null;
    }
}
