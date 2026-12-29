<?php

declare(strict_types=1);

namespace App\AfterCare;

/** Words from packages/domain/after-care.json. No price and no last day stands there. */
final readonly class AfterCareRules
{
    /** @var array<string, int> */
    private array $numbers;

    /** @var array<string, array{title: string, note: string, outside: bool}> */
    public array $payers;

    public function __construct(string $file)
    {
        /** @var array{rules: array<string, int>, payers: array<string, array{title: string, note: string, outside: bool}>} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->numbers, $this->payers] = [$d['rules'], $d['payers']];
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }

    /** Asked on a form of somebody else. The program sends nothing and makes no bill for it. */
    public function outside(?string $payer): bool
    {
        return $payer !== null && $this->payers[$payer]['outside'];
    }
}
