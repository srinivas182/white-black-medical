<?php

declare(strict_types=1);

namespace App\SafetyReview;

/** Numbers and words of packages/domain/safety-review.json. */
final readonly class ReviewRules
{
    /** @var array<string, array{title: string, note: string}> */
    public array $kinds;

    /** @var array<string, array{title: string, note: string}> */
    public array $weights;

    /** @var array<string, string> */
    public array $areas;

    /** @var list<int> */
    public array $days;

    /** @var array<string, int> */
    private array $numbers;

    public function __construct(string $file)
    {
        /** @var array{rules: array<string, int>, days: list<int>, kinds: array<string, array{title: string, note: string}>, weights: array<string, array{title: string, note: string}>, areas: array<string, string>} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->numbers, $this->days, $this->kinds, $this->weights, $this->areas] = [$d['rules'], $d['days'], $d['kinds'], $d['weights'], $d['areas']];
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }
}
