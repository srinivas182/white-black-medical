<?php

declare(strict_types=1);

namespace App\OwnPart;

final readonly class OwnPartRules
{
    /** How long an answer of a medical aid counts for a likely cost */
    public int $sureDays;

    /** An own part that is older than this is late */
    public int $lateDays;

    public int $weeks;

    public int $mostOpen;

    public int $mostLines;

    /** @var array<string, string> */
    public array $why;

    /** @var array<string, array{title: string, text: string, area: string, step: int}> */
    public array $states;

    public function __construct(string $file)
    {
        /** @var array{rules: array{sureDays: int, lateDays: int, weeks: int, mostOpen: int, mostLines: int}, why: array<string, string>, states: array<string, array{title: string, text: string, area: string, step: int}>} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        ['sureDays' => $this->sureDays, 'lateDays' => $this->lateDays, 'weeks' => $this->weeks, 'mostOpen' => $this->mostOpen, 'mostLines' => $this->mostLines] = $d['rules'];
        [$this->why, $this->states] = [$d['why'], $d['states']];
    }
}
