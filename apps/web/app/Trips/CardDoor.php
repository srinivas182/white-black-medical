<?php

declare(strict_types=1);

namespace App\Trips;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Identity\Account;
use App\Messages\Messenger;
use App\Privacy\AccountEvents;
use App\Refusal;
use App\Start\PracticeGate;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The side of the crew: the number on the card opens it, for one person, one trip and one hour.
 * The patient said yes when the card was made. There is no other way in: see withoutCard in trips.json.
 */
final readonly class CardDoor
{
    public function __construct(private TripRules $rules, private ActivityLog $log, private AccountEvents $events, private Messenger $messenger, private PracticeGate $practice) {}

    public function open(Trip $trip, string $code, string $reason, Centre $centre, StaffMember $me): void
    {
        $this->practice->isHere() && throw new Refusal('In practice no real card opens.');
        ($trip->state !== 'on' || $trip->made_by !== $me->id) && throw new Refusal('Only the crew of an open trip can read a card.');

        // For one person, and for the whole centre together.
        foreach (["card:{$me->id}" => 5, "card:{$centre->id}" => 30] as $limit => $most) {
            RateLimiter::tooManyAttempts($limit, $most) && throw new Refusal('Too many tries. Wait 10 minutes, and ask the person or the family.');
        }

        $print = EmergencyCard::print($code);
        $card = EmergencyCard::query()->with('person')->where('fingerprint', $print)->first();

        if ($card?->body === null) {
            RateLimiter::hit("card:{$me->id}", 600);
            RateLimiter::hit("card:{$centre->id}", 600);

            throw new Refusal('This number does not fit. Compare it with the card once more.');
        }

        if ($this->look($trip, $me)?->fingerprint === $print) {
            return;
        }

        CardLook::create(['card_id' => $card->id, 'for_centre_id' => $centre->id, 'trip_id' => $trip->id, 'staff_member_id' => $me->id, 'name' => $me->name, 'reason' => $reason, 'fingerprint' => $print, 'ends_at' => now()->addMinutes($this->rules->number('cardMinutes'))]);
        $this->log->centre($me, 'trip.card', ['number' => (string) $trip->number, 'why' => $this->rules->reasons[$reason]]);
        $account = Account::query()->findOrFail($card->account_id);
        $this->events->add($account, 'card_opened', ['person' => $card->person->first_name]);
        // No name of a centre: somebody else may read this phone.
        $account->parked_at === null && $this->messenger->fromHq('card_opened', ['link' => route('me.emergency')], $account->phone, "card:{$card->id}");
    }

    /** @return ?array<string, mixed> What the patient wrote. Null: nothing is open */
    public function read(Trip $trip, StaffMember $me): ?array
    {
        $look = $this->look($trip, $me);

        if ($look === null) {
            return null;
        }

        // Looked up each time: a card that was turned off, or has a new number, closes at once.
        $card = EmergencyCard::query()->with('person')->whereKey($look->card_id)->where('fingerprint', $look->fingerprint)->first();

        return $card?->body === null ? null : [
            ...array_diff_key($card->body, ['paper' => 0]), 'name' => trim("{$card->person->first_name} {$card->person->last_name}"), 'birthDate' => $card->person->birth_date, 'until' => $look->ends_at->toIso8601String(),
        ];
    }

    private function look(Trip $trip, StaffMember $me): ?CardLook
    {
        return $trip->state !== 'on' ? null : CardLook::query()->where(['trip_id' => $trip->id, 'staff_member_id' => $me->id])->where('ends_at', '>', now())->latest('id')->first();
    }
}
