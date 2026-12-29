<?php

declare(strict_types=1);

namespace App\Trips;

use App\Centres\Centre;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\Person;
use App\Look\Looks;
use App\Passport\OwnRecord;
use App\Privacy\AccountEvents;
use App\Refusal;
use App\Scripts\ScriptCode;
use App\Tenancy\CentreContext;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/**
 * The side of the patient: write the card, get a number for it, see who opened it, turn it off.
 *
 * @phpstan-import-type Body from EmergencyCard
 */
final readonly class Cards
{
    public function __construct(private TripRules $rules, private AccountEvents $events, private Updates $updates, private Looks $looks, private CentreContext $context) {}

    /** A card makes sense as soon as one centre can read it. */
    public function on(): bool
    {
        $row = $this->updates->rows()->get(TripBook::UPDATE);

        return $row !== null && ($row->isOut() || $row->state === 'done');
    }

    /** @return ?int Null: not here yet */
    public function count(Account $account): ?int
    {
        return $this->on() ? EmergencyCard::query()->where('account_id', $account->id)->whereNotNull('body')->count() : null;
    }

    /** @return array<string, mixed> */
    public function page(Account $account): array
    {
        $people = $account->people()->oldest()->orderBy('id')->get();
        $cards = EmergencyCard::query()->whereIn('person_id', $people->modelKeys())->get()->keyBy('person_id');
        $own = OwnRecord::query()->whereIn('person_id', $people->modelKeys())->whereNull('ended_on')->oldest()->get()->groupBy('person_id');

        return ['people' => array_values($people->map(function (Person $p) use ($cards, $own): array {
            $card = $cards->get($p->id);
            $mine = $own->get($p->id) ?? collect();
            $line = fn (OwnRecord $r): string => mb_substr($r->details['name'].(($more = $r->details[$r->kind === 'medicine' ? 'how' : 'what'] ?? '') === '' ? '' : ", {$more}"), 0, 100);

            return [
                'id' => $p->id, 'name' => trim("{$p->first_name} {$p->last_name}"), 'birthDate' => $p->birth_date, 'adult' => $p->relation !== 'self' && $p->isAdult(), 'private' => $p->keepsSecrets(),
                // Only offered. Nothing goes on the card before the patient taps it.
                'offers' => ['allergies' => array_values($mine->where('kind', 'allergy')->map($line)->unique()->all()), 'medicines' => array_values($mine->where('kind', 'medicine')->map($line)->unique()->all())],
                'card' => $card?->body === null || $card->code === null ? null : [
                    ...$card->body, 'code' => $card->code, 'picture' => 'data:image/svg+xml;base64,'.base64_encode(ScriptCode::draw($card->code)), 'changed' => $card->updated_at->copy()->setTimezone(Country::zone())->format('Y-m-d'),
                ],
                'looks' => $card === null ? [] : $this->looksOf($card, $p),
            ];
        })->all())];
    }

    /** @param  Body  $body */
    public function save(Account $account, string $personId, array $body, bool $agreed): void
    {
        $person = $account->people()->findOrFail($personId);
        $person->relation !== 'self' && $person->isAdult() && ! $agreed && throw new Refusal("{$person->first_name} is an adult. Ask first, and then tick that you asked.");
        DB::transaction(function () use ($account, $person, $body): void {
            Person::query()->lockForUpdate()->findOrFail($person->id);
            $card = EmergencyCard::query()->firstOrNew(['person_id' => $person->id], ['account_id' => $account->id]);
            $new = $card->body === null;
            $card->fill(['body' => $body, 'agreed_at' => now()]);
            $card->code === null && $this->number($card);
            $card->save();
            $this->events->add($account, $new ? 'card_made' : 'card_changed', ['person' => $person->first_name]);
        });
    }

    /** The old number stops at once, also for somebody who reads the card now. */
    public function renew(Account $account, string $personId): void
    {
        $card = $this->mine($account, $personId);
        $this->number($card);
        $card->save();
        $this->events->add($account, 'card_number', ['person' => $card->person->first_name]);
    }

    public function off(Account $account, string $personId): void
    {
        $card = $this->mine($account, $personId);
        $card->update(['body' => null, 'fingerprint' => null, 'code' => null]);
        $this->events->add($account, 'card_off', ['person' => $card->person->first_name]);
    }

    /** When it is not sure any more whose phone this is. */
    public function stopAll(Account $account): void
    {
        EmergencyCard::query()->where('account_id', $account->id)->update(['body' => null, 'fingerprint' => null, 'code' => null]);
    }

    /** @return list<array<string, mixed>> For the download */
    public function export(Account $account): array
    {
        return array_values(array_map(fn (array $p): array => ['name' => $p['name'], 'card' => $p['card'] === null ? null : array_diff_key($p['card'], ['picture' => 0, 'paper' => 0]), 'opened' => array_map(fn (array $l): array => array_diff_key($l, ['id' => 0]), $p['looks'])],
            array_filter($this->page($account)['people'], fn (array $p): bool => $p['card'] !== null || $p['looks'] !== [])));
    }

    /** @return list<array{id: int, at: string, by: ?string, reason: ?string}> A child who may have secrets: that it was opened, never where and why */
    private function looksOf(EmergencyCard $card, Person $person): array
    {
        $looks = CardLook::query()->where('card_id', $card->id)->orderByDesc('id')->limit(30)->get();
        $names = $person->keepsSecrets() ? [] : Centre::query()->whereKey($looks->pluck('for_centre_id')->unique()->all())->get()->mapWithKeys(fn (Centre $c): array => [$c->id => $this->context->run($c->id, fn (): string => $this->looks->of($c)->name())])->all();

        return array_values($looks->map(fn (CardLook $l): array => [
            'id' => $l->id, 'at' => $l->created_at->copy()->setTimezone(Country::zone())->format('Y-m-d H:i'),
            'by' => $person->keepsSecrets() ? null : "{$l->name}, ".($names[$l->for_centre_id] ?? ''), 'reason' => $person->keepsSecrets() ? null : $this->rules->reasons[$l->reason].($l->words === null ? '' : ": {$l->words}"),
        ])->all());
    }

    private function mine(Account $account, string $personId): EmergencyCard
    {
        return EmergencyCard::query()->with('person')->where('person_id', $account->people()->findOrFail($personId)->id)->whereNotNull('body')->firstOrFail();
    }

    private function number(EmergencyCard $card): void
    {
        // 12 numbers: easy to type with one thumb, and impossible to guess with a few tries.
        $code = str_pad((string) random_int(0, 999_999_999_999), 12, '0', STR_PAD_LEFT);
        $card->fill(['code' => $code, 'fingerprint' => EmergencyCard::print($code)]);
    }
}
