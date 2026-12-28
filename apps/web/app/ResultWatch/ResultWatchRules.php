<?php

declare(strict_types=1);

namespace App\ResultWatch;

/** How we count, from packages/domain/result-watch.json. What is too much is written down by HQ, never here. */
final readonly class ResultWatchRules
{
    /** @var array<string, int> */
    private array $rules;

    /** @var list<string> */
    public array $keys;

    /** @var array<string, array{title: string, about: string, for: list<string>}> */
    public array $numbers;

    /** @var array<string, array{title: string, next: string, for: list<string>}> */
    public array $needs;

    public function __construct(string $file)
    {
        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->rules, $this->keys, $this->numbers, $this->needs] = [$data['rules'], $data['keys'], $data['numbers'], $data['needs']];
    }

    public function number(string $name): int
    {
        return $this->rules[$name];
    }

    /** @return list<string> Which numbers are looked at before the next wave of this function */
    public function of(string $update): array
    {
        return array_keys(array_filter($this->numbers, fn (array $n): bool => in_array($update, $n['for'], true)));
    }

    /**
     * What holds this function back in a centre.
     *
     * @param  list<string>  $needs
     * @return list<string>
     */
    public function holding(string $update, array $needs): array
    {
        return array_values(array_filter($needs, fn (string $n): bool => in_array($update, $this->needs[$n]['for'] ?? [], true)));
    }
}
