<?php

declare(strict_types=1);

namespace App\Identity;

use App\Refusal;
use Illuminate\Support\Carbon;

/** The people under one phone number: yourself, your children, your parents. Used by website and app. */
final class Family
{
    public const array RELATIONS = ['self', 'child', 'parent', 'partner', 'other'];

    private const int MOST = 12;

    /** @return list<array{id: string, name: string, age: int, relation: string}> */
    public function list(Account $account): array
    {
        return array_values($account->people()->oldest()->get()->map(fn (Person $p): array => [
            'id' => $p->id,
            'name' => "{$p->first_name} {$p->last_name}",
            'age' => Carbon::parse($p->birth_date)->age,
            'relation' => $p->relation,
        ])->all());
    }

    /** @param  array{first_name: string, last_name: string, birth_date: string, relation: string}  $data */
    public function add(Account $account, array $data): Person
    {
        $now = $account->people()->get();

        if ($data['relation'] === 'self' && $now->contains('relation', 'self')) {
            throw new Refusal('You are already in the list.');
        }

        if ($now->count() >= self::MOST) {
            throw new Refusal('One phone number can hold '.self::MOST.' people.');
        }

        $name = fn (string $first, string $last): string => mb_strtolower("{$first} {$last}");

        if ($now->contains(fn (Person $p): bool => $p->birth_date === $data['birth_date'] && $name($p->first_name, $p->last_name) === $name($data['first_name'], $data['last_name']))) {
            throw new Refusal('This person is already in the list.');
        }

        return $account->people()->create($data);
    }
}
