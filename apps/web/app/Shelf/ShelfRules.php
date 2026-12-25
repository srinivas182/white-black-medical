<?php

declare(strict_types=1);

namespace App\Shelf;

/** Numbers and words from packages/domain/shelf.json. The screens read the same file. */
final readonly class ShelfRules
{
    /** @var array{rules: array<string, int>, units: list<string>, waste: array<string, string>, kinds: array<string, string>} */
    private array $data;

    public function __construct(string $file)
    {
        $this->data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    }

    public function number(string $key): int
    {
        return $this->data['rules'][$key];
    }

    /** @return list<string> */
    public function units(): array
    {
        return $this->data['units'];
    }

    /** @return list<string> */
    public function wasteKeys(): array
    {
        return array_map(strval(...), array_keys($this->data['waste']));
    }

    public function waste(string $key): string
    {
        return $this->data['waste'][$key];
    }

    public function kind(string $key): string
    {
        return $this->data['kinds'][$key];
    }

    /** Schedule 6 always stands in the book. Only some of schedule 5 have to: the person who keeps it says which. */
    public static function inBook(?string $schedule, bool $wanted): bool
    {
        return $schedule === '6' || ($schedule === '5' && $wanted);
    }
}
