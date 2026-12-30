<?php

declare(strict_types=1);

namespace App\HourChart;

/** Names and technical limits, from packages/domain/close-care.json. No limit for a value and no step stands there. */
final readonly class CloseRules
{
    /** @var array<string, int> */
    private array $numbers;

    /** @var array<int, string> */
    public array $every;

    /** @var array<string, string> */
    public array $kinds;

    /** @var array<string, string> */
    public array $wishes;

    public function __construct(string $file)
    {
        /** @var array{rules: array<string, int>, every: array<int, string>, kinds: array<string, string>, wishes: array<string, string>} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->numbers, $this->every, $this->kinds, $this->wishes] = [$d['rules'], $d['every'], $d['kinds'], $d['wishes']];
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }
}
