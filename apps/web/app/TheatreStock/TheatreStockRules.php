<?php

declare(strict_types=1);

namespace App\TheatreStock;

/** Limits and words, from packages/domain/theatre-stock.json. */
final readonly class TheatreStockRules
{
    /** @var array<string, int> */
    private array $numbers;

    /** @var array<string, array{title: string, short: string}> */
    public array $ways;

    /** @var array<string, string> In the order of the day */
    public array $moments;

    /** @var array<string, string> */
    public array $stops;

    public function __construct(string $file)
    {
        /** @var array{rules: array<string, int>, ways: array<string, array{title: string, short: string}>, moments: array<string, string>, stops: array<string, string>} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->numbers, $this->ways, $this->moments, $this->stops] = [$d['rules'], $d['ways'], $d['moments'], $d['stops']];
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }
}
