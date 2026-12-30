<?php

declare(strict_types=1);

namespace App\GoingHome;

/** Names of the parts and limits, from packages/domain/going-home.json. No sign, no dose and no advice stands there. */
final readonly class HomeRules
{
    /** @var array<string, int> */
    private array $numbers;

    /** @var array<string, string> */
    public array $kinds;

    /** @var array<string, array{title: string, ask: string}> */
    public array $topics;

    public function __construct(string $file)
    {
        /** @var array{rules: array<string, int>, kinds: array<string, string>, topics: array<string, array{title: string, ask: string}>} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->numbers, $this->kinds, $this->topics] = [$d['rules'], $d['kinds'], $d['topics']];
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }
}
