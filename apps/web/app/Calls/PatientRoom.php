<?php

declare(strict_types=1);

namespace App\Calls;

use App\Booking\BookingSettings;
use App\Booking\CareLink;
use App\Booking\LinkedFiles;
use App\Centres\Centre;
use App\Connections\Services\TestCalls;
use App\Country\Country;
use App\Diary\Diary;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Identity\Account;
use App\Look\Looks;
use App\Packages\Modules;
use App\Prices\Payer;
use App\Prices\PriceList;
use App\Privacy\AccountEvents;
use App\Refusal;
use App\Scripts\Prescriber;
use App\Updates\Updates;
use App\VisitPackages\PackageDesk;

/** The online visit on the side of the patient, for website and app. */
final readonly class PatientRoom
{
    public function __construct(private LinkedFiles $files, private RoomRules $rules, private CallRoom $room, private Diary $diary, private Modules $modules, private AccountEvents $events, private Looks $looks, private Updates $updates, private Interpreters $interpreters) {}

    /**
     * @param  bool  $here  The page is open on a screen now, so the doctor sees that somebody is there
     * @return array<string, mixed>
     */
    public function page(Account $account, string $linkId, string $visitId, bool $here = true): array
    {
        return $this->inside($account, $linkId, $visitId, function (Visit $visit, Centre $centre, CareLink $link) use ($here): array {
            $call = $this->room->find($visit);
            $state = $this->state($visit, $call);
            $country = Country::of($centre->country);

            if ($here && $call !== null && in_array($state, ['waits', 'open'], true)) {
                $call->update(['patient_seen_at' => now()]);
            }

            // For somebody with an own secret, the chat stays only while it is needed on this phone.
            $reads = $state !== 'over' || ! $link->person->keepsSecrets();
            $payer = $visit->patient->payer === 'medical_aid' ? Payer::MedicalAid : Payer::Cash;

            return [
                'visit' => $visit->id, 'state' => $state, 'lines' => $reads ? $this->room->lines($call, false, $country) : [], 'calls' => $this->room->canCall(), 'want' => $call?->want, 'ended' => $call?->ended,
                'opens' => $visit->starts_at->copy()->subMinutes($this->rules->number('opensMinutes'))->setTimezone($country->timezone)->format('H:i'),
                'doctor' => $this->room->host($visit, $call), 'registered' => $this->registered($visit, $call), 'there' => Call::there($call?->staff_seen_at), 'phone' => BookingSettings::current()->phone, 'mayWrite' => in_array($state, ['waits', 'open'], true),
                'ways' => $this->ways($visit, $centre),
                'paidAhead' => app(PackageDesk::class)->fits($visit)?->name,
                'price' => PriceList::load()->on($country->today()->toDateString(), $visit->service_id, $payer, $visit->staff_member_id),
                'agreed' => $call?->agreed_at === null ? null : ['at' => $call->agreed_at->copy()->setTimezone($country->timezone)->format('j M Y, H:i'), 'version' => (int) $call->agreed_version],
                'interpreter' => $this->interpreters->shown($call), 'place' => (string) $call?->place, 'emergency' => $country->emergency,
            ];
        });
    }

    /** @return list<string> How this service lets people talk. The cheaper one can be only writing. */
    private function ways(Visit $visit, Centre $centre): array
    {
        return ($this->updates->has('my-hours', $centre) ? $visit->service->ways : null) ?? $this->rules->keys('wants');
    }

    /** Booklet 10 of the HPCSA: the patient can read who the doctor is, before the yes. Empty when it was never filled in. */
    private function registered(Visit $visit, ?Call $call): string
    {
        $details = Prescriber::of($call->admitted_by ?? $visit->staff_member_id)?->details;

        return $details === null ? '' : implode(', ', array_filter([$details['qualification'], Country::here()->offices['council']['name'].' '.$details['registration'], $details['practice'] === '' ? '' : "practice {$details['practice']}"]));
    }

    /** @param  array{version: int, want: string, place: string, reach: string}  $said */
    public function agree(Account $account, string $linkId, string $visitId, array $said): void
    {
        $this->inside($account, $linkId, $visitId, function (Visit $visit, Centre $centre, CareLink $link) use ($account, $said): void {
            $call = $this->room->of($visit);
            $state = $this->state($visit, $call);

            if (! in_array($state, ['ask', 'waits', 'open'], true)) {
                throw new Refusal($state === 'early' ? 'The waiting room is not open yet.' : 'This visit is closed. Please call the centre.');
            }

            if ($said['version'] !== $this->rules->number('version')) {
                throw new Refusal('These words have changed. Load the page again and read them once more.');
            }

            if (! in_array($said['want'], $this->ways($visit, $centre), true)) {
                throw new Refusal('This visit does not offer that. Choose another way to talk.');
            }

            $new = $call->agreed_at === null;
            $call->update(['want' => $said['want'], 'place' => $said['place'], 'reach' => $said['reach'] === '' ? null : $said['reach'], 'patient_seen_at' => now(), ...($new ? ['agreed_at' => now(), 'agreed_version' => $said['version'], 'agreed_by' => $link->person_id, 'came_at' => now()] : [])]);
            $visit->state === VisitState::Booked && $this->diary->step($visit, VisitState::Arrived, $centre, null);
            $new && $this->events->add($account, 'online_agreed', ['person' => $link->person->first_name, 'centre' => $this->looks->of($centre)->name()]);
        });
    }

    public function say(Account $account, string $linkId, string $visitId, string $words, ?string $picture, string $key): void
    {
        $this->inside($account, $linkId, $visitId, fn (Visit $visit) => $this->room->say($this->room->of($visit), $words, $picture, $key, null));
    }

    public function picture(Account $account, string $linkId, string $visitId, string $line): string
    {
        return $this->inside($account, $linkId, $visitId, function (Visit $visit, Centre $centre, CareLink $link) use ($line): string {
            $call = $this->room->find($visit) ?? abort(404);
            abort_if($call->ended_at !== null && $link->person->keepsSecrets(), 404);

            return $this->room->picture($call, $line);
        });
    }

    /** @return array<string, mixed> */
    public function ticket(Account $account, string $linkId, string $visitId): array
    {
        return $this->inside($account, $linkId, $visitId, fn (Visit $visit): array => $this->room->ticket($this->room->of($visit), 'patient'));
    }

    public function dropped(Account $account, string $linkId, string $visitId): void
    {
        $this->inside($account, $linkId, $visitId, fn (Visit $visit) => $this->room->dropped($this->room->of($visit)));
    }

    /** The patient lets the interpreter in, or not. */
    public function interpreter(Account $account, string $linkId, string $visitId, bool $yes): void
    {
        $this->inside($account, $linkId, $visitId, fn (Visit $visit, Centre $centre) => $this->interpreters->answer($this->room->find($visit) ?? abort(404), $yes, $centre));
    }

    public function endInterpreter(Account $account, string $linkId, string $visitId): bool
    {
        return $this->inside($account, $linkId, $visitId, fn (Visit $visit): bool => $this->interpreters->end($this->room->find($visit) ?? abort(404), null));
    }

    /** @return array{centre: string, call: string} For the link that opens the call out of the app */
    public function address(Account $account, string $linkId, string $visitId): array
    {
        return $this->inside($account, $linkId, $visitId, function (Visit $visit, Centre $centre): array {
            $call = $this->room->find($visit);
            $call !== null && $call->isRunning() || throw new Refusal('The doctor has not opened the room, or the visit is over.');

            return ['centre' => $centre->id, 'call' => $call->id];
        });
    }

    /**
     * @param  ?array<string, mixed>  $note
     * @return array{at: int, notes: list<array<string, mixed>>}
     */
    public function pass(Account $account, string $linkId, string $visitId, ?array $note, int $after, TestCalls $test): array
    {
        return $this->inside($account, $linkId, $visitId, fn (Visit $visit): array => $this->room->pass($this->room->find($visit) ?? abort(404), 'patient', $note, $after, $test));
    }

    /** @return 'early'|'ask'|'waits'|'open'|'over'|'closed' */
    private function state(Visit $visit, ?Call $call): string
    {
        return match (true) {
            in_array($visit->state, [VisitState::Cancelled, VisitState::Missed], true) => 'closed',
            $call?->ended_at !== null, $visit->state === VisitState::Done => 'over',
            now()->lt($visit->starts_at->copy()->subMinutes($this->rules->number('opensMinutes'))) && $visit->state === VisitState::Booked => 'early',
            ! $this->rules->isOpen($visit) || ! $this->modules->open('video') => 'closed',
            $call?->agreed_at === null => 'ask',
            $call->admitted_at === null => 'waits',
            default => 'open',
        };
    }

    /**
     * @template T
     *
     * @param  callable(Visit, Centre, CareLink): T  $work
     * @return T
     */
    private function inside(Account $account, string $linkId, string $visitId, callable $work): mixed
    {
        // In a list, because a step without an answer is not the same as a closed centre.
        $done = $this->files->inside(CareLink::mine($account, $linkId), function (Centre $centre, CareLink $link) use ($visitId, $work): array {
            $visit = $this->files->seen($link)->with(['service', 'person', 'patient'])->findOrFail($visitId);
            abort_unless(RoomRules::isOnline($visit), 404);

            return [$work($visit, $centre, $link)];
        }) ?? abort(404);

        return $done[0];
    }
}
