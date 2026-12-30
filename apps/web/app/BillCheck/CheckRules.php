<?php

declare(strict_types=1);

namespace App\BillCheck;

/** From packages/domain/bill-check.json. */
final readonly class CheckRules
{
    /** @var array<string, int> */
    private array $numbers;

    /** @var array<string, array{title: string, next: string, breaks: bool, words: bool}> */
    public array $reasons;

    public function __construct(string $file)
    {
        /** @var array{rules: array<string, int>, reasons: array<string, array{title: string, next: string, breaks: bool, words: bool}>} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->numbers, $this->reasons] = [$d['rules'], $d['reasons']];
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }
}
