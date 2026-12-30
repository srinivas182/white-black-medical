<?php

declare(strict_types=1);

namespace App\LocalMoney;

/** From packages/domain/local-money.json. */
final readonly class LocalMoney
{
    public const string UPDATE = 'local-money';

    /** @var list<array{key: string, title: string, ask: string}> */
    public array $asks;

    /** @var array<string, int> */
    private array $numbers;

    public function __construct(string $file)
    {
        /** @var array{rules: array<string, int>, asks: list<array{key: string, title: string, ask: string}>} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->numbers, $this->asks] = [$d['rules'], $d['asks']];
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }
}
