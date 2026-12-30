<?php

declare(strict_types=1);

namespace App\TheatreCount;

/** Limits, from packages/domain/theatre-count.json. What is counted stands nowhere in the program. */
final readonly class CountRules
{
    /** @var array<string, int> */
    private array $numbers;

    public function __construct(string $file)
    {
        /** @var array{rules: array<string, int>} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $this->numbers = $d['rules'];
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }
}
