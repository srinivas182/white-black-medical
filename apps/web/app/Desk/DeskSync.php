<?php

declare(strict_types=1);

namespace App\Desk;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Bills\Bill;
use App\Bills\BillDraft;
use App\Bills\BillMaker;
use App\Bills\CashDesk;
use App\Bills\PayWay;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\Diary;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Diary\Waiting;
use App\Patients\DoublesFound;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Prices\Money;
use App\Prices\Service;
use App\Queue\Place;
use App\Queue\QueueBook;
use App\Queue\Urgency;
use App\Queue\WaitingRoom;
use App\Refusal;
use App\Tenancy\CentreContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/**
 * Takes what a desk did without internet, one tap at a time. The same tap a second time gets the first answer.
 * What the centre did in the meantime counts. When both do not fit, a person decides.
 *
 * @phpstan-type Who array{first: string, last: string, birth: string, sex: string, phone: ?string, file: ?int}
 * @phpstan-type Said array{key: string, kind: string, at: string, on: ?string, who: ?Who, same: ?string, notSame: list<string>, service: ?string, person: ?string, urgency: string, because: string, doctor: ?string, lines: list<array{service: string, quantity: int}>, expected: int, paper: string, part: string, until: ?string}
 * @phpstan-type Result array{patient: string, visit: ?string, bill: ?string, words: string}
 */
final readonly class DeskSync
{
    public function __construct(private DeskRules $rules, private Diary $diary, private WaitingRoom $room, private QueueBook $queue, private PatientBook $patients, private BillMaker $bills, private CashDesk $cash, private ActivityLog $log, private CentreContext $context) {}

    /** @param  Said  $said */
    public function take(array $said, Centre $centre, StaffMember $by): DeskTap
    {
        // Two windows that send the same tap at the same moment wait for each other.
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["desk:{$this->context->requireCentreId()}:{$said['key']}"]);
        $known = DeskTap::query()->where('key', $said['key'])->first();

        if ($known !== null) {
            return $known;
        }

        $country = Country::of($centre->country);
        $at = $this->when($said['at'], $country);

        // Inside its own step: a no leaves nothing behind.
        return DB::transaction(function () use ($said, $at, $centre, $country, $by): DeskTap {
            $done = match ($said['kind']) {
                'walkin' => $this->walkIn($said, $at, $centre, $country, $by),
                'cash' => $this->cash($said, $centre, $country, $by),
                'wish' => $this->wish($said, $country, $by),
                default => $this->step($said, $at, $centre, $country, $by),
            };
            $this->log->centre($by, 'desk.sent', ['what' => $this->rules->kinds[$said['kind']], 'at' => $at->copy()->setTimezone($country->timezone)->format('j M, H:i')], patientId: $done['patient']);

            return DeskTap::create(['key' => $said['key'], 'staff_member_id' => $by->id, 'kind' => $said['kind'], 'state' => 'done', 'patient_id' => $done['patient'], 'visit_id' => $done['visit'], 'bill_id' => $done['bill'], 'words' => $done['words'], 'happened_at' => $at]);
        });
    }

    /** A person wrote it down in another way, or it was wrong. It leaves the computer, and stays in the list. */
    public function byHand(string $key, string $kind, string $at, string $why, Country $country, StaffMember $by): void
    {
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["desk:{$this->context->requireCentreId()}:{$key}"]);

        if (DeskTap::query()->where('key', $key)->exists()) {
            return;
        }

        $when = $this->clock($at, $country);
        DeskTap::create(['key' => $key, 'staff_member_id' => $by->id, 'kind' => $kind, 'state' => 'by_hand', 'words' => $why, 'happened_at' => $when]);
        $this->log->centre($by, 'desk.by_hand', ['what' => $this->rules->title($kind), 'at' => $when->copy()->setTimezone($country->timezone)->format('j M, H:i'), 'why' => $why]);
    }

    /** The clock of the computer can be wrong. Never later than now. */
    private function clock(string $at, Country $country): Carbon
    {
        $when = Carbon::parse($at)->utc();

        return $when->isFuture() ? now() : $when->max($country->today()->subYear());
    }

    private function when(string $at, Country $country): Carbon
    {
        $when = $this->clock($at, $country);

        return $when->lt($country->today()->subDays($this->rules->oldestDays)) ? throw new Refusal("This is older than {$this->rules->oldestDays} days. Write it down by hand, and tap Solved by hand.") : $when;
    }

    /**
     * @param  Said  $said
     * @return Result
     */
    private function step(array $said, Carbon $at, Centre $centre, Country $country, StaffMember $by): array
    {
        $visit = Visit::query()->lockForUpdate()->with('patient')->findOrFail($this->visitOf($said));
        $name = $visit->patient->name();
        $result = fn (string $words): array => ['patient' => $visit->patient_id, 'visit' => $visit->id, 'bill' => null, 'words' => $words];

        if ($said['kind'] === 'gone') {
            in_array($visit->state, [VisitState::Missed, VisitState::Cancelled], true) || $this->diary->step($visit, VisitState::Missed, $centre, $by);

            return $result("{$name} did not come");
        }

        $to = VisitState::from(['arrive' => 'arrived', 'inside' => 'inside', 'done' => 'done'][$said['kind']]);
        $way = [VisitState::Booked, VisitState::Arrived, VisitState::Inside, VisitState::Done];
        $visit->state !== VisitState::Cancelled || throw new Refusal("The visit of {$name} was cancelled in the meantime. Is the person here, then put them in the queue as somebody without appointment.");

        if ($visit->state === VisitState::Missed) {
            $this->diary->step($visit, VisitState::Booked, $centre, $by);
            $visit->refresh();
        }

        $now = (int) array_search($visit->state, $way, true);
        $goal = (int) array_search($to, $way, true);

        if ($now >= $goal) {
            return $result("{$name}: was written down already");
        }

        for ($i = $now + 1; $i <= $goal; $i++) {
            $this->go($visit, $way[$i], $at, $centre, $country, $by);
        }

        return $result("{$name}: ".mb_strtolower($this->rules->kinds[$said['kind']]));
    }

    /** One step, with the time when it happened. */
    private function go(Visit $visit, VisitState $to, Carbon $at, Centre $centre, Country $country, StaffMember $by): void
    {
        $visit->refresh();
        $day = fn (Carbon $c): string => $c->copy()->setTimezone($country->timezone)->toDateString();

        if ($to === VisitState::Arrived && $day($visit->starts_at) !== $country->today()->toDateString()) {
            // It was yesterday, and the internet came back only now. No number and no queue any more.
            $day($visit->starts_at) === $day($at) || throw new Refusal('This visit is on another day. Move it first.');
            $visit->update(['state' => $to, 'arrived_at' => $at]);
            $this->log->centre($by, 'visit.arrived', ['person' => $visit->patient->name(), ...$this->diary->when($visit, $centre)], patientId: $visit->patient_id);

            return;
        }

        $this->diary->step($visit, $to, $centre, $by);
        $visit->refresh();
        $field = match ($to) {
            VisitState::Arrived => 'arrived_at', VisitState::Inside => 'inside_at', default => 'done_at',
        };
        // Never before the step in front of it, when a clock was wrong.
        $before = ['arrived_at' => null, 'inside_at' => $visit->arrived_at, 'done_at' => $visit->inside_at][$field];
        $true = $before !== null && $at->lt($before) ? $before : $at;
        $visit->update([$field => $true]);
        $place = Place::query()->where('visit_id', $visit->id)->first();

        if ($to === VisitState::Arrived) {
            $place?->update(['due_at' => ! $visit->walk_in && $true->lte($visit->starts_at->copy()->addMinutes(QueueBook::GRACE_MINUTES)) ? $visit->starts_at : $true]);
        } elseif ($to === VisitState::Inside) {
            $place?->update(['called_at' => $true]);
        }
    }

    /**
     * @param  Said  $said
     * @return Result
     */
    private function walkIn(array $said, Carbon $at, Centre $centre, Country $country, StaffMember $by): array
    {
        $patient = $this->person($said, $by);
        $from = $at->copy()->setTimezone($country->timezone)->startOfDay();
        $today = Visit::query()->where('patient_id', $patient->id)->where('starts_at', '>=', $from)->where('starts_at', '<', $from->copy()->addDay())->whereIn('state', [VisitState::Booked, VisitState::Arrived, VisitState::Inside])->orderBy('starts_at')->first();

        if ($today !== null) {
            $booked = $today->state === VisitState::Booked;
            $booked && $this->go($today, VisitState::Arrived, $at, $centre, $country, $by);

            return ['patient' => $patient->id, 'visit' => $today->id, 'bill' => null, 'words' => $patient->name().($booked ? ' had an appointment, and is in the queue now' : ' was in the queue already')];
        }

        $service = Service::query()->where('offered', true)->find($said['service']) ?? throw new Refusal('This service is no longer offered. Put the person in the queue by hand.');

        if ($this->queue->isOpen() && $from->toDateString() === $country->today()->toDateString()) {
            $place = $this->room->walkIn($patient->id, $service->id, $said['person'], Urgency::named($said['urgency']), $said['because'], $said['key'], $centre, $by);
            $place->visit->update(['starts_at' => $at, 'ends_at' => $at->copy()->addMinutes($service->minutes), 'arrived_at' => $at]);
            $place->update(['due_at' => $at]);

            return ['patient' => $patient->id, 'visit' => $place->visit_id, 'bill' => null, 'words' => "{$patient->name()} has number {$place->number}"];
        }

        $people = $this->diary->people();
        $person = $said['person'] === null ? $people->first() : $people->firstWhere('id', $said['person']);
        $person ?? throw new Refusal($people->isEmpty() ? 'Invite a doctor or nurse first.' : 'This person no longer works here. Put the patient in by hand.');
        $visit = Visit::create(['patient_id' => $patient->id, 'staff_member_id' => $person->id, 'service_id' => $service->id, 'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes($service->minutes), 'state' => VisitState::Arrived, 'arrived_at' => $at, 'walk_in' => true, 'key' => $said['key'], 'booked_by' => $by->id]);

        return ['patient' => $patient->id, 'visit' => $visit->id, 'bill' => null, 'words' => "{$patient->name()} is in the diary"];
    }

    /**
     * The money is in the drawer already. So nothing here changes the amount: either it fits, or a person looks.
     *
     * @param  Said  $said
     * @return Result
     */
    private function cash(array $said, Centre $centre, Country $country, StaffMember $by): array
    {
        $by->may(Ability::MakeBills) || throw new Refusal('You may not write down money any more. Ask the owner to do it, with the paper receipt.');
        $visit = $said['on'] === null ? null : Visit::query()->with('patient')->findOrFail($this->visitOf($said));
        $patient = $visit === null ? $this->person($said, $by) : $visit->patient;
        $bill = $visit?->bill_id === null ? null : Bill::query()->find($visit->bill_id);

        if ($bill !== null) {
            throw new Refusal("There is a bill for this visit already: number {$bill->number}. Write the cash down on that bill, then tap Solved by hand.");
        }

        $money = Money::text($said['expected'], $country->sign);
        $made = $this->bills->make(new BillDraft($patient->id, 'cash', $said['doctor'], $said['lines'], '', '', '', $said['expected'], self::part($said['key'], 'bill'), $visit?->id), $centre, $by);
        $made instanceof Bill || throw new Refusal('This bill needs a yes. Make it by hand.');
        $this->cash->receive($made, PayWay::Cash, $said['expected'], self::part($said['key'], 'payment'), $country, $by);

        return ['patient' => $patient->id, 'visit' => $visit?->id, 'bill' => $made->id, 'words' => "{$patient->name()} paid {$money}. Bill {$made->number}, paper {$said['paper']}"];
    }

    /**
     * Nobody can promise a time without internet. So it goes on the waiting list.
     *
     * @param  Said  $said
     * @return Result
     */
    private function wish(array $said, Country $country, StaffMember $by): array
    {
        $patient = $this->person($said, $by);
        $service = Service::query()->where('offered', true)->find($said['service']) ?? throw new Refusal('This service is no longer offered. Book it by hand.');
        $until = max($said['until'] ?? '', $country->today()->toDateString());
        Waiting::query()->updateOrCreate(['patient_id' => $patient->id, 'service_id' => $service->id], ['staff_member_id' => $said['person'], 'until' => $until, 'part' => $said['part']]);

        return ['patient' => $patient->id, 'visit' => null, 'bill' => null, 'words' => "{$patient->name()} is on the waiting list. Call and give a time"];
    }

    /**
     * Who is it? A file number counts only with its birth date. Is there somebody alike, then a person says who it is.
     *
     * @param  Said  $said
     */
    private function person(array $said, StaffMember $by): Patient
    {
        if ($said['same'] !== null) {
            return Patient::query()->findOrFail($said['same']);
        }

        $who = $said['who'] ?? throw new Refusal('The name is missing. Write it down by hand.');
        $byNumber = $who['file'] === null ? null : Patient::query()->where('file_number', $who['file'])->first();

        if ($byNumber !== null && $byNumber->birth_date === $who['birth']) {
            return $byNumber;
        }

        if ($byNumber !== null && ! in_array($byNumber->id, $said['notSame'], true)) {
            throw new DoublesFound([['id' => $byNumber->id, 'number' => $byNumber->file_number, 'name' => $byNumber->name(), 'birthDate' => $byNumber->birth_date, 'why' => 'This file number, but another birth date', 'sure' => false]]);
        }

        return $this->patients->register(new PatientDetails($who['first'], $who['last'], $who['birth'], $who['sex'], 'none', null, $who['phone'], 'cash', null), $said['notSame'], null, $by);
    }

    /** @param  Said  $said */
    private function visitOf(array $said): string
    {
        $on = (string) $said['on'];
        $tap = DeskTap::query()->where('key', $on)->first();

        return match (true) {
            $tap === null => $on,
            $tap->visit_id !== null => $tap->visit_id,
            default => throw new Refusal('The arrival of this person was solved by hand. Do the same with this.'),
        };
    }

    /** A bill and a payment have keys of their own, always the same ones for this tap. */
    private static function part(string $key, string $what): string
    {
        return Uuid::uuid5($key, $what)->toString();
    }
}
