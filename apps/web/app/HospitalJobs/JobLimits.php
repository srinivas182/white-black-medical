<?php

declare(strict_types=1);

namespace App\HospitalJobs;

/** Technical limits and a few words, from packages/domain/hospital-jobs.json. No kind of job and no minutes stand there. */
final readonly class JobLimits
{
    /** @var array<string, int> */
    private array $numbers;

    /** @var array<string, string> */
    public array $groups;

    /** @var array<string, string> */
    public array $rides;

    /** @var array<string, string> */
    public array $left;

    public function __construct(string $file)
    {
        /** @var array{rules: array<string, int>, groups: array<string, string>, rides: array<string, string>, left: array<string, string>} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->numbers, $this->groups, $this->rides, $this->left] = [$d['rules'], $d['groups'], $d['rides'], $d['left']];
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }
}
