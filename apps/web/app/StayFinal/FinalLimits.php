<?php

declare(strict_types=1);

namespace App\StayFinal;

/** Technical limits, from packages/domain/stay-final.json. No price and no rule of a medical aid stands there. */
final readonly class FinalLimits
{
    /** @var array<string, int> */
    private array $numbers;

    public function __construct(string $file)
    {
        /** @var array{rules: array<string, int>} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $this->numbers = $d['rules'];
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }
}
