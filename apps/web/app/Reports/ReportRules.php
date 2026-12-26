<?php

declare(strict_types=1);

namespace App\Reports;

/**
 * What can be counted, by what, and for which days. In packages/domain/reports.json.
 *
 * @phpstan-type Measure array{key: string, title: string, about: string, unit: string, needs: string, area: string, splits: list<string>, of?: string}
 * @phpstan-type Split array{key: string, title: string, ordered: bool, personal: bool, periods?: list<string>, needs?: string}
 */
final readonly class ReportRules
{
    /** @var array<string, mixed> */
    private array $rules;

    /** @var array<string, Measure> */
    public array $measures;

    /** @var array<string, Split> */
    public array $splits;

    public function __construct(string $file)
    {
        $this->rules = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $this->measures = array_column($this->rules['measures'], null, 'key');
        $this->splits = array_column($this->rules['splits'], null, 'key');
    }

    public function number(string $key): int
    {
        return (int) $this->rules[$key];
    }

    /** @return array<string, array{key: string, title: string, done: bool}> */
    public function periods(): array
    {
        return array_column($this->rules['periods'], null, 'key');
    }

    /** @return list<array{key: string, title: string, measure: string, split: string, period: string}> */
    public function ready(): array
    {
        return $this->rules['ready'];
    }

    /** @return list<string> Roles that can get a report from somebody else */
    public function shareWith(): array
    {
        return $this->rules['shareWith'];
    }

    /** @return array<string, string> */
    public function every(): array
    {
        return $this->rules['every'];
    }

    /** @return array<string, string> */
    public function words(string $split): array
    {
        return $this->rules['words'][$split] ?? [];
    }
}
