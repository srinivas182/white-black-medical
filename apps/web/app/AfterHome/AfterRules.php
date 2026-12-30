<?php

declare(strict_types=1);

namespace App\AfterHome;

/** Names and technical limits, from packages/domain/after-home.json. No day, no question and no thing stands there. */
final readonly class AfterRules
{
    /** @var array<string, int> */
    private array $numbers;

    /** @var array<string, string> */
    public array $steps;

    /** @var array<string, string> */
    public array $parts;

    public function __construct(string $file)
    {
        /** @var array{rules: array<string, int>, steps: array<string, string>, parts: array<string, string>} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->numbers, $this->steps, $this->parts] = [$d['rules'], $d['steps'], $d['parts']];
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }
}
