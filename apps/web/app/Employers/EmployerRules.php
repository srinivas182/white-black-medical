<?php

declare(strict_types=1);

namespace App\Employers;

use App\Exchange\ExchangeRules;

/** Numbers of packages/domain/employers.json. None of them is a medical limit. */
final readonly class EmployerRules
{
    /** @var list<string> */
    public array $kinds;

    /** @var list<int> */
    public array $minutes;

    /** @var list<int> */
    public array $payDays;

    /** @var array<string, int> */
    private array $numbers;

    public function __construct(string $file, private ExchangeRules $words)
    {
        /** @var array{kinds: list<string>, minutes: list<int>, payDays: list<int>, mostMonths: int, soonDays: int, workersMost: int, listMost: int, checksMost: int, aheadDays: int, waitDays: int, paperMonths: int, youngest: int, invitationDays: int} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->kinds, $this->minutes, $this->payDays] = [$d['kinds'], $d['minutes'], $d['payDays']];
        $this->numbers = array_filter($d, is_int(...));
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }

    /** Words about HIV, the mind, abuse, birth and addiction never go to an employer. A list can miss something: a person has to look too. */
    public function tellsIllness(string $words): bool
    {
        return $this->words->staysHere($words);
    }
}
