<?php

declare(strict_types=1);

namespace App\Hosting;

/**
 * What one centre costs. Only arithmetic: no database, no clock.
 *
 * What is there anyway is shared evenly. Space goes by patients, messages by who sent them.
 *
 * @phpstan-type Pack array{centres: int, patients: int, messages: int}
 * @phpstan-type Line array{package: string, centres: int, cost: float}
 */
final readonly class CellCost
{
    public const int GB = 1_073_741_824;

    /**
     * @param  array<string, ?int>  $prices  In cents. Null: nobody has typed it
     * @param  array<string, Pack>  $packages
     */
    public function __construct(private array $prices, private array $packages, private int $databaseBytes, private int $fileBytes, private int $messages) {}

    /** @return array{fixed: float, database: float, files: float, messages: float, total: float} Cents a month */
    public function month(): array
    {
        $parts = [
            'fixed' => (float) array_sum(array_intersect_key($this->prices, array_flip(['servers', 'workers', 'database', 'memory', 'other']))),
            'database' => $this->databaseBytes / self::GB * ($this->prices['db_gb'] ?? 0),
            'files' => $this->fileBytes / self::GB * ($this->prices['file_gb'] ?? 0),
            'messages' => $this->messages / 100 * ($this->prices['messages'] ?? 0),
        ];

        return [...$parts, 'total' => array_sum($parts)];
    }

    public function centres(): int
    {
        return array_sum(array_column($this->packages, 'centres'));
    }

    /** One centre, when so many share what is there anyway. */
    public function perCentre(int $sharing): float
    {
        return $sharing < 1 ? 0.0 : $this->month()['fixed'] / $sharing + $this->use();
    }

    /** What each new centre adds: its space and its messages. */
    public function use(): float
    {
        $m = $this->month();

        return $this->centres() < 1 ? 0.0 : ($m['total'] - $m['fixed']) / $this->centres();
    }

    /** @return list<Line> One centre of each package, in cents a month */
    public function byPackage(): array
    {
        $m = $this->month();
        $people = max(1, array_sum(array_column($this->packages, 'patients')));
        $sent = array_sum(array_column($this->packages, 'messages'));
        // Codes to sign in and other messages of HQ belong to nobody: everybody pays the same part.
        $rest = $this->messages < 1 ? 0.0 : $m['messages'] * max(0, $this->messages - $sent) / $this->messages;
        $lines = [];

        foreach ($this->packages as $key => $p) {
            $lines[] = ['package' => $key, 'centres' => $p['centres'], 'cost' => ($m['fixed'] + $rest) / $this->centres() + (($m['database'] + $m['files']) * $p['patients'] / $people + ($sent < 1 ? 0.0 : ($m['messages'] - $rest) * $p['messages'] / $sent)) / $p['centres']];
        }

        return $lines;
    }

    /** From how many centres on does the cell bring more than it costs? Null: never, each centre costs more than it brings. */
    public function breakEven(float $income): ?int
    {
        $left = $income - $this->use();

        return $left <= 0 ? null : max(1, (int) ceil($this->month()['fixed'] / $left));
    }
}
