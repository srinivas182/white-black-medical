<?php

declare(strict_types=1);

namespace App\Updates;

use App\Centres\Centre;
use App\Country\Country;
use App\Shop\Vendor;

/**
 * The new functions that this program holds, and the numbers for the waves. In packages/domain/updates.json.
 *
 * @phpstan-type News array{key: string, title: string, since: string, care: bool, where: string, for: string, words: string, back: string, country?: bool, law?: string, who?: string, package?: string}
 */
final readonly class UpdateRules
{
    /** @var array<string, News> */
    public array $all;

    /** @var array<string, int> */
    private array $numbers;

    /** @var list<int> */
    public array $waves;

    public function __construct(string $file)
    {
        /** @var array{rules: array<string, int|list<int>>, updates: list<News>} $data */
        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $this->all = array_column($data['updates'], null, 'key');
        /** @var list<int> $waves */
        $waves = $data['rules']['waves'];
        $this->waves = $waves;
        $this->numbers = array_filter($data['rules'], is_int(...));
    }

    public function number(string $name): int
    {
        return $this->numbers[$name];
    }

    /** Most updates are for centres. With "who": "vendor" it is for vendors, and centres hear nothing of it. */
    public function forVendors(string $key): bool
    {
        return ($this->all[$key]['who'] ?? 'centre') === 'vendor';
    }

    public function isFor(string $key, Centre|Vendor $who): bool
    {
        return isset($this->all[$key]) && $this->forVendors($key) === $who instanceof Vendor && $this->hasRules($key, Country::of($who->country))
            // Some functions belong to one package only, for example wards to hospitals.
            && (! isset($this->all[$key]['package']) || ($who instanceof Centre && $who->package === $this->all[$key]['package']));
    }

    /** A function with rules of a country stays closed until somebody has written them for that country. */
    public function hasRules(string $key, Country $country): bool
    {
        return ! ($this->all[$key]['country'] ?? false) || $country->hasRulesFor($key);
    }

    /** The next wave in percent, or null when everybody has it. */
    public function after(int $percent): ?int
    {
        return array_find($this->waves, fn (int $w): bool => $w > $percent);
    }

    /**
     * Where a centre stands in the line, from 0 to 99. Always the same for one update, another one for the next update,
     * so it is not always the same centres that go early.
     */
    public static function place(string $key, string $centreId): int
    {
        return (int) hexdec(substr(hash('sha256', "{$key}:{$centreId}"), 0, 8)) % 100;
    }
}
