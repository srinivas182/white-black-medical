<?php

declare(strict_types=1);

namespace App\Monitors;

/** Signs, units and technical limits, from packages/domain/monitors.json. No limit of health stands there. */
final readonly class MonitorRules
{
    /** @var array<string, int> */
    private array $numbers;

    /** @var array<string, array{title: string, units: list<string>, low: int, high: int, steady: bool}> */
    public array $signs;

    /** @var array<string, string> */
    public array $ends;

    public function __construct(string $file)
    {
        /** @var array{rules: array<string, int>, signs: array<string, array{title: string, units: list<string>, low: int, high: int, steady: bool}>, ends: array<string, string>} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->numbers, $this->signs, $this->ends] = [$d['rules'], $d['signs'], $d['ends']];
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }
}
