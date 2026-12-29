<?php

declare(strict_types=1);

namespace App\Matching;

use App\Activity\ActivityLog;
use App\AfterCare\CareFirst;
use App\Bills\Bill;
use App\Bills\Payment;
use App\Bills\PayWay;
use App\Bills\Sum;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\OwnPart\OwnMoney;
use App\Patients\Patient;
use App\Prices\Money;
use App\Refusal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * A patient pays in parts. No interest and no fee, ever: then it stays a promise between two people.
 * It counts when the patient has said yes. When a day is missed, a person calls. The program never threatens and tells nobody else.
 *
 * @phpstan-type Day array{due: string, cents: int, paid: int, state: string}
 * @phpstan-type Stand array{paid: int, state: string, days: list<Day>, next: ?Day, missed: int}
 */
final readonly class PlanDesk
{
    public function __construct(private MatchRules $rules, private OwnMoney $money, private ActivityLog $log, private CareFirst $first) {}

    /** @return Collection<int, Bill> Bills on which this patient has something to pay now */
    public function owed(Patient $patient): Collection
    {
        $bills = Bill::query()->whereIn('patient_id', CareBook::files($patient))->whereNull('corrects_id')->with(['payments', 'creditNote'])->orderBy('day')->orderBy('number')->limit(200)->get()->toBase();
        $shares = $this->money->shares($bills);

        return $bills->filter(fn (Bill $b): bool => $shares[$b->id]['due'] > 0)->values();
    }

    /** @param  array{first: string, times: int, paper: bool, key: string}  $said */
    public function make(string $patientId, array $said, Centre $centre, StaffMember $me): PayPlan
    {
        $known = PayPlan::query()->where('key', $said['key'])->first();

        if ($known !== null) {
            return $known;
        }

        $patient = Patient::query()->findOrFail($patientId);
        $this->first->stop($patient->id);
        $files = CareBook::files($patient);
        ! PayPlan::query()->whereIn('patient_id', $files)->whereIn('state', ['offered', 'agreed'])->exists() || throw new Refusal('There is a plan already. End it first.');
        $bills = $this->owed($patient);
        $shares = $this->money->shares($bills);
        $cents = (int) $bills->sum(fn (Bill $b): int => $shares[$b->id]['due']);
        $cents > 0 || throw new Refusal('This patient has nothing to pay now.');
        intdiv($cents, $said['times']) >= $this->rules->plan['leastCents'] || $said['times'] === 1 || throw ValidationException::withMessages(['times' => 'Then each part is less than '.Money::text($this->rules->plan['leastCents']).'. Choose fewer.']);
        $plan = PayPlan::create(['patient_id' => $patient->id, 'cents' => $cents, 'state' => $said['paper'] ? 'agreed' : 'offered', 'way' => $said['paper'] ? 'paper' : '', 'said_at' => $said['paper'] ? now() : null, 'made_by' => $me->id, 'key' => $said['key']]);

        foreach ($bills as $b) {
            PayPlanBill::create(['plan_id' => $plan->id, 'bill_id' => $b->id, 'cents' => $shares[$b->id]['due']]);
        }

        foreach (Sum::spread($cents, array_fill(0, $said['times'], 1)) as $i => $part) {
            PayPlanDay::create(['plan_id' => $plan->id, 'due_on' => Carbon::parse($said['first'])->addMonthsNoOverflow((int) $i)->toDateString(), 'cents' => $part]);
        }

        $this->log->centre($me, 'payplan.made', ['amount' => Money::text($cents), 'times' => (string) $said['times']], patientId: $patient->id);

        return $plan;
    }

    /** The patient said yes or no, in the account or on paper. */
    public function agree(PayPlan $plan, bool $yes, string $way): void
    {
        $plan = PayPlan::query()->lockForUpdate()->findOrFail($plan->id);
        $plan->state === 'offered' || throw new Refusal('This plan was answered already.');
        $plan->update(['state' => $yes ? 'agreed' : 'no', 'way' => $way, 'said_at' => now()]);
    }

    public function end(string $id, string $why, StaffMember $me): void
    {
        $plan = PayPlan::query()->lockForUpdate()->findOrFail($id);
        in_array($plan->state, ['offered', 'agreed'], true) || throw new Refusal('This plan is over already.');
        $plan->update(['state' => 'ended', 'why' => $why, 'ended_at' => now()]);
        $this->log->centre($me, 'payplan.ended', ['why' => $why], patientId: $plan->patient_id);
    }

    /**
     * What came since the plan was made fills one day after the other. Money of a medical aid does not count: it was not promised by the patient.
     *
     * @param  Collection<int, PayPlan>  $plans  With days and bills
     * @return array<string, Stand>
     */
    public function stand(Collection $plans, Country $country): array
    {
        $today = $country->today();
        $late = $today->copy()->subDays($this->rules->plan['graceDays'])->toDateString();
        $ids = $plans->flatMap(fn (PayPlan $p): array => $p->bills->map(fn (PayPlanBill $b): string => $b->bill_id)->all())->unique()->values()->all();
        $payments = Payment::query()->whereIn('bill_id', $ids)->whereNot('way', PayWay::MedicalAid)->get()->groupBy('bill_id');
        $bills = Bill::query()->whereKey($ids)->with(['payments', 'creditNote'])->get()->keyBy('id');
        $out = [];

        foreach ($plans as $p) {
            $paid = 0;

            foreach ($p->bills as $b) {
                $came = (int) ($payments->get($b->bill_id) ?? collect())->filter(fn (Payment $x): bool => $x->created_at->gte($p->created_at))->sum('amount_cents');
                // A bill that is paid, or let go, needs nothing more.
                $paid += $bills->get($b->bill_id)?->open() <= 0 ? $b->cents : max(0, min($b->cents, $came));
            }

            [$rest, $days, $next, $missed] = [$paid, [], null, 0];

            foreach ($p->days as $d) {
                $part = min($rest, $d->cents);
                $rest -= $part;
                $state = match (true) {
                    $part >= $d->cents => 'paid', $d->due_on < $late => 'late', $d->due_on <= $today->toDateString() => 'now', default => 'later',
                };
                $missed += (int) ($state === 'late');
                $days[] = $day = ['due' => $d->due_on, 'cents' => $d->cents, 'paid' => $part, 'state' => $state];
                $next ??= $state === 'paid' ? null : $day;
            }

            $out[$p->id] = ['paid' => $paid, 'days' => $days, 'next' => $next, 'missed' => $missed, 'state' => match (true) {
                $p->state !== 'agreed' => $p->state, $next === null => 'kept', $missed > 0 => 'broken', default => 'agreed',
            }];
        }

        return $out;
    }
}
