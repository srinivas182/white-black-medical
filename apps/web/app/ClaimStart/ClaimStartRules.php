<?php

declare(strict_types=1);

namespace App\ClaimStart;

/** How we count claims, from packages/domain/claim-start.json. What is too much is written down by HQ, never here. */
final readonly class ClaimStartRules
{
    /** @var array<string, int> */
    private array $rules;

    /** @var array<string, array{title: string, about: string}> */
    public array $numbers;

    /** @var array<string, array{title: string, todo: string, who: string, hard: bool}> */
    public array $needs;

    /** @var array<string, array{title: string, number: ?string}> */
    public array $checks;

    public function __construct(string $file)
    {
        /** @var array{rules: array<string, int>, numbers: array<string, array{title: string, about: string}>, needs: array<string, array{title: string, todo: string, who: string, hard: bool}>, checks: array<string, array{title: string, number: ?string}>} $data */
        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->rules, $this->numbers, $this->needs, $this->checks] = [$data['rules'], $data['numbers'], $data['needs'], $data['checks']];
    }

    public function number(string $name): int
    {
        return $this->rules[$name];
    }
}
