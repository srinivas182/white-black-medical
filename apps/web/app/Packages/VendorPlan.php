<?php

declare(strict_types=1);

namespace App\Packages;

/**
 * What HQ sells to vendors, and what the first orders have to show. From packages/domain/vendor-plan.json.
 *
 * @phpstan-type Item array{key: string, title: string, what: string, price: int, unit: string}
 * @phpstan-type Goal array{key: string, title: string, of: int}
 * @phpstan-type Aim array{key: string, title: string, what: string, aim: int}
 * @phpstan-type Step array{key: string, title: string, what: string}
 */
final readonly class VendorPlan
{
    /** @var array<string, Item> */
    public array $items;

    /** @var list<int> Days after the last day to pay */
    public array $tellDays;

    /** @var array<string, Goal> */
    public array $goals;

    /** @var list<Aim> */
    public array $aims;

    /** @var list<Step> */
    public array $trial;

    public int $quietDays;

    public function __construct(string $file)
    {
        /** @var array{items: list<Item>, tellDays: list<int>, goals: list<Goal>, aims: list<Aim>, trial: list<Step>, quietDays: int} $book */
        $book = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $this->items = array_column($book['items'], null, 'key');
        $this->goals = array_column($book['goals'], null, 'key');
        [$this->tellDays, $this->aims, $this->trial, $this->quietDays] = [$book['tellDays'], $book['aims'], $book['trial'], $book['quietDays']];
    }
}
