<?php

declare(strict_types=1);

namespace App\Machines;

/** Numbers and words for machines, work on them, loans and quotes. In packages/domain/machines.json. */
final readonly class MachineRules
{
    /** @var array<string, mixed> */
    private array $rules;

    public function __construct(string $file)
    {
        $this->rules = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    }

    public function number(string $key): int
    {
        return (int) $this->rules[$key];
    }

    /** @return list<int> Days before a machine needs care */
    public function remind(): array
    {
        return $this->rules['remind'];
    }

    public function loanTerms(): string
    {
        return $this->rules['loanTerms'];
    }

    /** @return list<string> */
    public function keys(string $list): array
    {
        return array_column($this->rules[$list], 'key');
    }

    public function title(string $list, string $key): string
    {
        return array_column($this->rules[$list], 'title', 'key')[$key] ?? $key;
    }
}
