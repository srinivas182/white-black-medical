<?php

declare(strict_types=1);

namespace App\Delivery;

/** Numbers and words for the way from the shelf to the machine that works. In packages/domain/delivery.json. */
final readonly class DeliveryRules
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

    /** @return list<string> */
    public function keys(string $list): array
    {
        return array_column($this->rules[$list], 'key');
    }

    public function title(string $list, string $key): string
    {
        return array_column($this->rules[$list], 'title', 'key')[$key] ?? $key;
    }

    /** @return list<array{key: string, title: string, note: string, must: bool, only?: string}> */
    public function checks(bool $radiation): array
    {
        return array_values(array_filter($this->rules['checks'], fn (array $c): bool => ! isset($c['only']) || $radiation));
    }

    public function isCold(float $degrees): bool
    {
        return $degrees >= $this->rules['cold']['from'] && $degrees <= $this->rules['cold']['to'];
    }

    public function coldWords(): string
    {
        return "{$this->rules['cold']['from']} to {$this->rules['cold']['to']} °C";
    }
}
