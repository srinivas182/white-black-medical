<?php

declare(strict_types=1);

namespace App\Trips;

/**
 * Buttons, reasons and times from packages/domain/trips.json. The same file feeds website and app.
 *
 * @phpstan-type Tap array{key: string, title: string, group: string, ask?: string}
 */
final readonly class TripRules
{
    /** @var array<string, int> */
    private array $numbers;

    /** @var array<string, string> */
    public array $reasons;

    /** @var array<string, Tap> */
    public array $taps;

    /** @var list<string> */
    public array $measures;

    /** @var array<string, string> */
    public array $ends;

    /** @var array<string, string> */
    public array $ways;

    /** @var array<string, string> */
    public array $sexes;

    public function __construct(string $file)
    {
        /** @var array{rules: array<string, int>, reasons: array<string, string>, taps: list<Tap>, measures: list<string>, ends: array<string, string>, ways: array<string, string>, sexes: array<string, string>} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->numbers, $this->reasons, $this->taps, $this->measures, $this->ends, $this->ways, $this->sexes] = [$d['rules'], $d['reasons'], array_column($d['taps'], null, 'key'), $d['measures'], $d['ends'], $d['ways'], $d['sexes']];
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }

    /** The times are kept open, so the program can count how long a trip takes. What was seen or done is locked. */
    public function mark(string $tap): ?string
    {
        return ($this->taps[$tap]['group'] ?? '') === 'time' ? $tap : null;
    }
}
