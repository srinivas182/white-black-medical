<?php

declare(strict_types=1);

namespace App\Safety;

/**
 * Kinds, levels, steps and papers, from packages/domain/safety.json. A lawyer and a clinician must check the steps.
 *
 * @phpstan-type Step array{key: string, title: string, hours: int, link?: string}
 */
final readonly class SafetyRules
{
    /** @var array<string, mixed> */
    private array $book;

    public function __construct(string $file, private string $country)
    {
        $this->book = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return list<string> */
    public function kinds(): array
    {
        return array_column($this->book['kinds'], 'key');
    }

    /** @return list<string> */
    public function harms(): array
    {
        return array_column($this->book['harm'], 'key');
    }

    public function level(string $harm): int
    {
        return (int) array_column($this->book['harm'], 'level', 'key')[$harm];
    }

    public function kindTitle(string $kind): string
    {
        return array_column($this->book['kinds'], 'title', 'key')[$kind] ?? $kind;
    }

    /** @return list<Step> A serious one has more to do */
    public function steps(string $kind, int $level): array
    {
        $steps = $this->book['steps'][array_column($this->book['kinds'], 'steps', 'key')[$kind]];

        return $level === 1 && in_array($kind, ['care', 'device'], true) ? [...$steps, ...$this->book['steps']['serious']] : $steps;
    }

    /** @return ?Step */
    public function step(string $key, string $kind): ?array
    {
        return array_column($this->steps($kind, 1), null, 'key')[$key] ?? null;
    }

    public function look(string $key): int
    {
        return (int) $this->book['looks'][$key];
    }

    /** @return array{before: int, after: int} Days around a look in which a visit is a good reason */
    public function near(): array
    {
        return $this->book['looks']['near'];
    }

    /** @return non-empty-list<int> */
    public function remind(): array
    {
        return $this->book['remind'];
    }

    /** @return list<string> */
    public function papers(string $who): array
    {
        return array_column(($this->book['papers'][$this->country] ?? $this->book['papers']['*'])[$who], 'key');
    }

    public function paperTitle(string $who, string $kind): string
    {
        return array_column(($this->book['papers'][$this->country] ?? $this->book['papers']['*'])[$who], 'title', 'key')[$kind] ?? $kind;
    }
}
