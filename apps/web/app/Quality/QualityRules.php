<?php

declare(strict_types=1);

namespace App\Quality;

/** Words and numbers of packages/domain/quality.json. */
final readonly class QualityRules
{
    /** @var array<string, mixed> */
    public array $all;

    public function __construct(string $file)
    {
        $this->all = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return array<string, string> */
    public function causes(): array
    {
        return $this->all['causes'];
    }

    /** @return list<int> */
    public function every(): array
    {
        return array_map(intval(...), array_keys($this->all['every']));
    }

    /** @return list<array{key: string, text: string}> The five moments of the World Health Organization, in our words */
    public function hands(): array
    {
        return $this->all['hands'];
    }

    public function number(string $key): int
    {
        return (int) $this->all[$key];
    }

    public function infection(string $key): int
    {
        return (int) $this->all['infection'][$key];
    }

    /** @return list<int> Hours */
    public function report(): array
    {
        return array_map(intval(...), array_keys($this->all['infection']['report']));
    }

    /** @return list<string> */
    public function from(): array
    {
        return array_map(strval(...), array_keys($this->all['infection']['from']));
    }
}
