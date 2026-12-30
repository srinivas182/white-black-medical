<?php

declare(strict_types=1);

namespace App\Sleep;

/** Technical limits and names, from packages/domain/sleep.json. No question, no point and no medicine stands there. */
final readonly class SleepRules
{
    /** @var array<string, int> */
    private array $numbers;

    /** @var array<string, string> How something is given */
    public array $ways;

    /** @var array<string, string> Where somebody goes after recovery */
    public array $to;

    public function __construct(string $file)
    {
        /** @var array{rules: array<string, int>, ways: array<string, string>, to: array<string, string>} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->numbers, $this->ways, $this->to] = [$d['rules'], $d['ways'], $d['to']];
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }
}
