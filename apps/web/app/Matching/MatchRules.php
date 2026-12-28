<?php

declare(strict_types=1);

namespace App\Matching;

/** Reads packages/domain/matching.json, which the website uses too. */
final readonly class MatchRules
{
    /** @var array<string, array{title: string, names: list<string>}> */
    public array $columns;

    /** @var array{mostTimes: int, firstDays: int, graceDays: int, tellDays: int, leastCents: int} */
    public array $plan;

    /** @var array<string, int> */
    private array $numbers;

    public function __construct(string $file)
    {
        /** @var array{columns: array<string, array{title: string, names: list<string>}>, plan: array{mostTimes: int, firstDays: int, graceDays: int, tellDays: int, leastCents: int}, goal: int} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->columns, $this->plan] = [$d['columns'], $d['plan']];
        $this->numbers = array_filter($d, is_int(...));
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }
}
