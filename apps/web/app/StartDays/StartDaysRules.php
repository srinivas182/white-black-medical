<?php

declare(strict_types=1);

namespace App\StartDays;

/** From packages/domain/start-days.json. */
final readonly class StartDaysRules
{
    public const string UPDATE = 'first-days';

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
