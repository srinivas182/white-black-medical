<?php

declare(strict_types=1);

namespace App\BeforeOperation;

/** Limits, names of the parts and languages, from packages/domain/before-operation.json. No question and no hour stands there. */
final readonly class BeforeRules
{
    /** @var array<string, int> */
    private array $numbers;

    /** @var array<string, array{title: string, must: bool}> */
    public array $parts;

    /** @var array<string, string> */
    public array $languages;

    public function __construct(string $file)
    {
        /** @var array{rules: array<string, int>, parts: array<string, array{title: string, must: bool}>, languages: array<string, string>} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->numbers, $this->parts, $this->languages] = [$d['rules'], $d['parts'], $d['languages']];
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }
}
