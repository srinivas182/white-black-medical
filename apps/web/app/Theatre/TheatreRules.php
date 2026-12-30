<?php

declare(strict_types=1);

namespace App\Theatre;

/** Limits and headings, from packages/domain/theatre.json. No line of a checklist and no consent stands there. */
final readonly class TheatreRules
{
    /** @var array<string, int> */
    private array $numbers;

    /** @var array<string, string> */
    public array $sides;

    /** @var array<string, string> */
    public array $who;

    /** @var array<string, array{title: string, short: string}> In the order of the day */
    public array $moments;

    /** @var array<string, array{title: string, must: bool, help: string}> */
    public array $note;

    public function __construct(string $file)
    {
        /** @var array{rules: array<string, int>, sides: array<string, string>, who: array<string, string>, moments: array<string, array{title: string, short: string}>, note: array<string, array{title: string, must: bool, help: string}>} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->numbers, $this->sides, $this->who, $this->moments, $this->note] = [$d['rules'], $d['sides'], $d['who'], $d['moments'], $d['note']];
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }
}
