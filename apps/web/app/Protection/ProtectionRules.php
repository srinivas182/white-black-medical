<?php

declare(strict_types=1);

namespace App\Protection;

/**
 * Steps after a breach and what is practised, from packages/domain/protection.json. The hours are our own aim: the law says
 * "as soon as reasonably possible". A lawyer must check the steps.
 *
 * @phpstan-type Step array{key: string, title: string, hours: int, for: list<string>, note: string, link?: string}
 * @phpstan-type Practice array{key: string, title: string, days: int, auto: bool, note: string}
 */
final readonly class ProtectionRules
{
    /** @var array{steps: list<Step>, drills: list<Practice>} */
    private array $book;

    public function __construct(string $file)
    {
        $this->book = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return list<Step> */
    public function steps(string $whose): array
    {
        return array_values(array_filter($this->book['steps'], fn (array $s): bool => $whose === 'both' || in_array($whose, $s['for'], true)));
    }

    /** @return list<Practice> */
    public function drills(): array
    {
        return $this->book['drills'];
    }

    /** @return list<string> What people write down themselves */
    public function byHand(): array
    {
        return array_column(array_filter($this->book['drills'], fn (array $d): bool => ! $d['auto']), 'key');
    }
}
