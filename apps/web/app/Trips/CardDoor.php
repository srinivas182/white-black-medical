<?php

declare(strict_types=1);

namespace App\Trips;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\FirstHour\Arrival;
use App\Identity\Account;
use App\Messages\Messenger;
use App\Privacy\AccountEvents;
use App\Refusal;
use App\Start\PracticeGate;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The side of the crew: the number on the card opens it, for one person, one trip or one patient who has arrived, and one hour.
 * The patient said yes when the card was made. There is no other way in: see withoutCard in trips.json.
 */
final readonly class CardDoor
{
    public function __construct(private TripRules $rules, private ActivityLog $log, private AccountEvents $events, private Messenger $messenger, private PracticeGate $practice) {}

    public function open(Trip $trip, string $code, string $reason, Centre $centre, StaffMember $me): void
    {
        ($trip->state !== 'on' || $trip->made_by !== $me->id) && throw new Refusal('Only the crew of an open trip can read a card.');
        $this->unlock('trip_id', $trip->id, $code, $reason, null, $centre, $me) && $this->log->centre($me, 'trip.card', ['number' => (string) $trip->number, 'why' => $this->rules->reasons[$reason]]);
    }

    /**
     * For a patient who has arrived. The reason stands there in own words too, and the patient reads them.
     *
     * @return bool False: it was open already
     */
    public function openArrived(Arrival $a, string $code, string $reason, string $words, Centre $centre, StaffMember $me): bool
    {
        $a->state === 'on' || throw new Refusal('This patient is not here any more.');
        $new = $this->unlock('arrival_id', $a->id, $code, $reason, $words, $centre, $me);
        $new && $this->log->centre($me, 'hour.card', ['number' => (string) $a->number, 'why' => $this->rules->reasons[$reason]], patientId: $a->patient_id);

        return $new;
    }

    /** @param  'trip_id'|'arrival_id'  $for */
    private function unlock(string $for, string $id, string $code, string $reason, ?string $words, Centre $centre, StaffMember $me): bool
    {
        $this->practice->isHere() && throw new Refusal('In practice no real card opens.');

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

        if ($this->look($for, $id, $me)?->fingerprint === $print) {
            return false;
        }

        CardLook::create(['card_id' => $card->id, 'for_centre_id' => $centre->id, $for => $id, 'staff_member_id' => $me->id, 'name' => $me->name, 'reason' => $reason, 'words' => $words, 'fingerprint' => $print, 'ends_at' => now()->addMinutes($this->rules->number('cardMinutes'))]);
        $account = Account::query()->findOrFail($card->account_id);
        $this->events->add($account, 'card_opened', ['person' => $card->person->first_name]);
        // No name of a centre: somebody else may read this phone.
        $account->parked_at === null && $this->messenger->fromHq('card_opened', ['link' => route('me.emergency')], $account->phone, "card:{$card->id}");

        return true;
    }

    /** @return ?array<string, mixed> What the patient wrote. Null: nothing is open */
    public function read(Trip $trip, StaffMember $me): ?array
    {
        return $trip->state === 'on' ? $this->body($this->look('trip_id', $trip->id, $me)) : null;
    }

    /** @return ?array<string, mixed> Closed as soon as the patient has left */
    public function readArrived(Arrival $a, StaffMember $me): ?array
    {
        return $a->state === 'on' ? $this->body($this->look('arrival_id', $a->id, $me)) : null;
    }

    /** @return ?array<string, mixed> */
    private function body(?CardLook $look): ?array
    {
        if ($look === null) {
            return null;
        }

        // Looked up each time: a card that was turned off, or has a new number, closes at once.
        $card = EmergencyCard::query()->with('person')->whereKey($look->card_id)->where('fingerprint', $look->fingerprint)->first();

        return $card?->body === null ? null : [
            ...array_diff_key($card->body, ['paper' => 0]), 'name' => trim("{$card->person->first_name} {$card->person->last_name}"), 'birthDate' => $card->person->birth_date, 'until' => $look->ends_at->toIso8601String(),
        ];
    }

    private function look(string $for, string $id, StaffMember $me): ?CardLook
    {
        return CardLook::query()->where([$for => $id, 'staff_member_id' => $me->id])->where('ends_at', '>', now())->latest('id')->first();
    }
}
