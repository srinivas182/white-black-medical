<?php

declare(strict_types=1);

namespace App\Identity;

use App\Booking\CareLink;
use App\Privacy\AccountEvents;
use App\Refusal;
use App\Sharing\Sharing;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/** The people under one phone number: yourself, your children, your parents. Used by website and app. */
final readonly class Family
{
    public const array RELATIONS = ['self', 'child', 'parent', 'partner', 'other'];

    private const int MOST = 12;

    public function __construct(private AccountEvents $events, private Sharing $sharing) {}

    /** @return list<array{id: string, name: string, first_name: string, last_name: string, birth_date: string, age: int, relation: string}> */
    public function list(Account $account): array
    {
        return array_values($account->people()->oldest()->orderBy('id')->get()->map(fn (Person $p): array => [
            'id' => $p->id,
            'name' => "{$p->first_name} {$p->last_name}",
            'first_name' => $p->first_name,
            'last_name' => $p->last_name,
            'birth_date' => $p->birth_date,
            'age' => Carbon::parse($p->birth_date)->age,
            'relation' => $p->relation,
        ])->all());
    }

    /** @param  array{first_name: string, last_name: string, birth_date: string, relation: string}  $data */
    public function add(Account $account, array $data): Person
    {
        $people = $account->people()->get();

        if ($people->count() >= self::MOST) {
            throw new Refusal('One phone number can hold '.self::MOST.' people.');
        }

        $this->check($people, $data);
        $person = $account->people()->create($data);
        $this->events->add($account, 'person_added', ['person' => $person->first_name]);

        return $person;
    }

    /** @param  array{first_name: string, last_name: string, birth_date: string, relation: string}  $data */
    public function correct(Account $account, string $personId, array $data): Person
    {
        $person = $account->people()->findOrFail($personId);
        $this->check($account->people()->whereKeyNot($personId)->get(), $data);
        $before = "{$person->first_name} {$person->last_name}, {$person->birth_date}";
        $person->update($data);

        // The desk compared the birth date and looked at an ID. After a change it has to do that again.
        if ($person->wasChanged(['birth_date', 'relation'])) {
            CareLink::query()->where('person_id', $person->id)->update(['sees_all' => false]);
            $this->sharing->stopAll($account, $person);
        }

        $this->events->add($account, 'person_changed', ['person' => $person->first_name, 'before' => $before]);

        return $person;
    }

    /**
     * @param  Collection<int, Person>  $others
     * @param  array{first_name: string, last_name: string, birth_date: string, relation: string}  $data
     */
    private function check(Collection $others, array $data): void
    {
        if ($data['relation'] === 'self' && $others->contains('relation', 'self')) {
            throw new Refusal('You are already in the list.');
        }

        $name = fn (string $first, string $last): string => mb_strtolower("{$first} {$last}");

        if ($others->contains(fn (Person $p): bool => $p->birth_date === $data['birth_date'] && $name($p->first_name, $p->last_name) === $name($data['first_name'], $data['last_name']))) {
            throw new Refusal('This person is already in the list.');
        }
    }
}
