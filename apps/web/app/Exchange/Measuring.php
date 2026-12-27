<?php

declare(strict_types=1);

namespace App\Exchange;

/** Names and units of what a nurse measures, from packages/domain/vitals.json. */
final readonly class Measuring
{
    /** @var list<array{key: string, title: string, unit: string}> */
    public array $measures;

    /** @var array<string, string> */
    public array $awake;

    public function __construct(string $file)
    {
        /** @var array{measures: list<array{key: string, title: string, unit: string}>, awake: array<string, string>} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->measures, $this->awake] = [$d['measures'], $d['awake']];
    }
}
