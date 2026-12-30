<?php

declare(strict_types=1);

namespace App\CountryCell;

/**
 * From packages/domain/country-cell.json.
 *
 * @phpstan-type Flow array{key: string, title: string, what: string, holds: string, kind: ?string}
 */
final readonly class CellRules
{
    /** @var array<string, string> What the law may say about where data stands */
    public array $rules;

    /** @var array<string, Flow> */
    public array $flows;

    /** @var array<string, string> What one cell can take over from another one */
    public array $kinds;

    /** @var list<array{key: string, title: string, next: string, todo: string}> */
    public array $steps;

    public function __construct(string $file)
    {
        /** @var array{rules: array<string, string>, flows: list<Flow>, kinds: array<string, string>, steps: list<array{key: string, title: string, next: string, todo: string}>} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->rules, $this->flows, $this->kinds, $this->steps] = [$d['rules'], array_column($d['flows'], null, 'key'), $d['kinds'], $d['steps']];
    }
}
