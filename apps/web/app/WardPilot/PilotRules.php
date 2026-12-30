<?php

declare(strict_types=1);

namespace App\WardPilot;

/** From packages/domain/ward-pilot.json. */
final readonly class PilotRules
{
    /** @var array<string, int> */
    private array $numbers;

    /** @var array<string, array{title: string, breaks: bool, words: bool}> */
    public array $reasons;

    /** @var array<string, array{title: string}> */
    public array $points;

    /** @var array<string, string> */
    public array $given;

    public function __construct(string $file)
    {
        /** @var array{rules: array<string, int>, reasons: array<string, array{title: string, breaks: bool, words: bool}>, points: array<string, array{title: string}>, given: array<string, string>} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->numbers, $this->reasons, $this->points, $this->given] = [$d['rules'], $d['reasons'], $d['points'], $d['given']];
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }
}
