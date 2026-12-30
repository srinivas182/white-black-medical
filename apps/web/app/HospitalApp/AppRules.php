<?php

declare(strict_types=1);

namespace App\HospitalApp;

/** From packages/domain/hospital-app.json. */
final readonly class AppRules
{
    public const string UPDATE = 'hospital-app';

    /** @var array<string, int> */
    private array $numbers;

    /** @var list<int> Hours: a question waited less than this. The last group is everything longer, and what still waits */
    public array $waits;

    /** @var array<string, array{title: string, when: string}> */
    public array $steps;

    /** @var array<string, array{title: string, when: string}> */
    public array $asks;

    public function __construct(string $file)
    {
        /** @var array{rules: array<string, int>, waits: list<int>, steps: array<string, array{title: string, when: string}>, asks: array<string, array{title: string, when: string}>} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->numbers, $this->waits, $this->steps, $this->asks] = [$d['rules'], $d['waits'], $d['steps'], $d['asks']];
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }
}
