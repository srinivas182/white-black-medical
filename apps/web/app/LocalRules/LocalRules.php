<?php

declare(strict_types=1);

namespace App\LocalRules;

/** From packages/domain/local-rules.json. */
final readonly class LocalRules
{
    public const string UPDATE = 'country-rules';

    /** @var array<string, string> */
    public array $kinds;

    /** @var array<string, string> */
    public array $who;

    /** @var list<string> Roles that stand in a register in most countries */
    public array $register;

    /** @var array<string, int> */
    private array $numbers;

    public function __construct(string $file)
    {
        /** @var array{rules: array<string, int>, kinds: array<string, string>, who: array<string, string>, register: list<string>} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->numbers, $this->kinds, $this->who, $this->register] = [$d['rules'], $d['kinds'], $d['who'], $d['register']];
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }
}
