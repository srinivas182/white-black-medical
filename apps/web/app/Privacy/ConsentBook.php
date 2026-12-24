<?php

declare(strict_types=1);

namespace App\Privacy;

use App\Identity\Account;
use App\Identity\Person;
use App\Refusal;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * What each person said yes or no to. Without a clear and current yes the answer is no.
 *
 * @phpstan-type Purpose array{key: string, version: string, title: string, text: string, no: string}
 */
final class ConsentBook
{
    /** @var array<string, Purpose> */
    private readonly array $purposes;

    public function __construct(string $file, private readonly AccountEvents $events)
    {
        $json = is_file($file) ? file_get_contents($file) : false;
        /** @var list<Purpose> $list */
        $list = json_decode($json === false ? throw new RuntimeException("{$file} is missing.") : $json, true, flags: JSON_THROW_ON_ERROR);
        $this->purposes = array_column($list, null, 'key');
    }

    /** @return list<Purpose> */
    public function purposes(): array
    {
        return array_values($this->purposes);
    }

    /** Asked by every part of the platform before it uses data for one of these purposes. */
    public function allows(Person $person, string $purpose): bool
    {
        return $this->state($person, $purpose, $this->latest([$person->id])) === 'yes';
    }

    public function answer(Account $account, string $personId, string $purpose, bool $yes, bool $askedPerson, string $channel): Person
    {
        $person = $account->people()->findOrFail($personId);
        $question = $this->purposes[$purpose] ?? throw new Refusal('This question no longer exists. Open the page again.');

        // A no is always possible at once. For a yes, another adult has to be asked first.
        if ($yes && $this->isOtherAdult($person) && ! $askedPerson) {
            throw new Refusal("{$person->first_name} is an adult. Ask {$person->first_name} first, then tick the box.");
        }

        Consent::create([
            'person_id' => $person->id, 'account_id' => $account->id, 'purpose' => $purpose, 'answer' => $yes, 'text_version' => $question['version'],
            'asked_person' => $yes && $this->isOtherAdult($person), 'was_adult' => $person->isAdult(), 'channel' => $channel,
        ]);
        $this->events->add($account, 'consent', ['person' => $person->first_name, 'question' => $question['title'], 'answer' => $yes ? 'yes' : 'no']);

        return $person;
    }

    /**
     * Every person of the account with the state of each question: yes, no or open.
     *
     * @return list<array{id: string, name: string, otherAdult: bool, answers: array<string, string>}>
     */
    public function overview(Account $account): array
    {
        $people = $account->people()->oldest()->orderBy('id')->get();
        $latest = $this->latest($people->modelKeys());

        return array_values($people->map(fn (Person $p): array => [
            'id' => $p->id,
            'name' => $p->first_name,
            'otherAdult' => $this->isOtherAdult($p),
            'answers' => array_map(fn (array $q): string => $this->state($p, $q['key'], $latest), $this->purposes),
        ])->all());
    }

    /** @param  Collection<string, Consent>  $latest */
    private function state(Person $person, string $purpose, Collection $latest): string
    {
        $line = $latest->get("{$person->id} {$purpose}");

        if ($line === null) {
            return 'open';
        }

        if (! $line->answer) {
            return 'no';
        }

        $newWords = $line->text_version !== ($this->purposes[$purpose]['version'] ?? null);
        $grewUp = ! $line->was_adult && $person->isAdult();

        return $newWords || $grewUp ? 'open' : 'yes';
    }

    /**
     * @param  array<int, mixed>  $personIds
     * @return Collection<string, Consent>
     */
    private function latest(array $personIds): Collection
    {
        return Consent::query()->whereIn('person_id', $personIds)
            ->selectRaw('distinct on (person_id, purpose) *')->orderBy('person_id')->orderBy('purpose')->orderByDesc('id')->get()
            ->toBase()->keyBy(fn (Consent $c): string => "{$c->person_id} {$c->purpose}");
    }

    private function isOtherAdult(Person $person): bool
    {
        return $person->relation !== 'self' && $person->isAdult();
    }
}
