<?php

declare(strict_types=1);

namespace App\Failures;

/** From packages/domain/failures.json. Questions only: no step and no minute comes from us. */
final readonly class FailRules
{
    /** @var array<string, int> */
    private array $numbers;

    /** @var array<string, array{title: string, text: string}> */
    public array $kinds;

    public function __construct(string $file)
    {
        /** @var array{rules: array<string, int>, kinds: array<string, array{title: string, text: string}>} $d */
        $d = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        [$this->numbers, $this->kinds] = [$d['rules'], $d['kinds']];
    }

    public function number(string $key): int
    {
        return $this->numbers[$key];
    }
}
