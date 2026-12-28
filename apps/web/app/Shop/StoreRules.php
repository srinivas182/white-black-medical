<?php

declare(strict_types=1);

namespace App\Shop;

use App\Refusal;

/**
 * What may be sold with which licence, per country. Read from packages/domain/store.json, never fixed in the code.
 *
 * @phpstan-type Kind array{key: string, title: string, note: string, needs: list<string>}
 * @phpstan-type LicenceKind array{key: string, title: string, from: string, check: string, years: ?int}
 */
final readonly class StoreRules
{
    /** @var array{groups: list<array{key: string, title: string, area: string}>, rules: array<string, array{source: string, read: string, kinds: list<Kind>, licences: list<LicenceKind>}>} */
    private array $book;

    public function __construct(string $file, private string $country)
    {
        $this->book = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return list<string> */
    public function groups(): array
    {
        return array_column($this->book['groups'], 'key');
    }

    public function groupTitle(string $key): string
    {
        return array_column($this->book['groups'], 'title', 'key')[$key] ?? $key;
    }

    /** @return list<Kind> */
    public function kinds(): array
    {
        return $this->own()['kinds'];
    }

    /** @return list<LicenceKind> */
    public function licences(): array
    {
        return $this->own()['licences'];
    }

    /** @return array{kinds: list<Kind>, licences: list<LicenceKind>} */
    private function own(): array
    {
        return $this->book['rules'][$this->country] ?? throw new Refusal('Nobody has written yet who may sell what in this country. The store is closed until then.');
    }

    public function kindTitle(string $key): string
    {
        return array_column($this->kinds(), 'title', 'key')[$key] ?? $key;
    }

    public function licenceTitle(string $key): string
    {
        return array_column($this->licences(), 'title', 'key')[$key] ?? $key;
    }

    /** @return list<string> The licences a product needs */
    public function needs(string $kind, bool $radiation): array
    {
        return array_values(array_unique([...array_column($this->kinds(), 'needs', 'key')[$kind] ?? [], ...($radiation ? ['radiation'] : [])]));
    }
}
