<?php

declare(strict_types=1);

namespace App\FamilySays;

/** From packages/domain/family-says.json. */
final readonly class SayRules
{
    /** @var array<string, int> */
    private array $numbers;

    /** @var array<string, string> */
    public array $subjects;

    public function __construct(string $file)
    {
        /** @var array{rules: array<string, int>, subjects: array<string, string>} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->numbers, $this->subjects] = [$d['rules'], $d['subjects']];
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }
}
