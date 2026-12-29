<?php

declare(strict_types=1);

namespace App\AfterCare;

use App\Activity\ActivityLog;
use App\Bills\Bill;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\FirstHour\Arrival;
use App\FirstHour\ArrivalBook;
use App\Look\Looks;
use App\Matching\LetGoDesk;
use App\Messages\Messenger;
use App\OwnPart\OwnMoney;
use App\Patients\Patient;
use App\Prices\Service;
use App\Refusal;
use App\Tenancy\CentreContext;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** The steps after an emergency. The care team says what was done, the billing person who pays. Nothing is billed by itself. */
final readonly class AfterCareDesk
{
    public function __construct(private AfterCareRules $rules, private ArrivalBook $arrivals, private ActivityLog $log, private Messenger $messenger, private Looks $looks, private OwnMoney $money, private CentreContext $context) {}

    public function calm(string $arrivalId, StaffMember $me): void
    {
        $this->with($arrivalId, function (Arrival $a, AfterCare $c) use ($me): void {
            AfterCare::calm($a, $c) && throw new Refusal('This is written already.');
            $c->update(['calm_at' => now(), 'calm_by' => $me->id]);
            $this->line($c, 'calm', [], $me);
        });
    }

    /** @param  array<string, int>  $done  Service and how often. Empty: nothing that costs money */
    public function done(string $arrivalId, array $done, bool $emergency, StaffMember $me): void
    {
        $this->with($arrivalId, function (Arrival $a, AfterCare $c) use ($done, $emergency, $me): void {
            $this->open($a, $c);
            $names = Service::query()->whereIn('id', array_keys($done))->where('offered', true)->pluck('name', 'id');
            count($names) === count($done) || throw new Refusal('One of these services is not offered any more. Load the page again.');
            $c->update(['done' => $done, 'emergency' => $emergency, 'done_by' => $me->id, 'done_at' => now()]);
            $this->line($c, 'done', ['words' => implode(', ', array_map(fn (string $id, int $n): string => "{$n} x {$names[$id]}", array_keys($done), $done))], $me);
        });
    }

    /** The name came later. Everything of the first hour moves into the file with it. */
    public function file(string $arrivalId, int $number, string $born, StaffMember $me): Patient
    {
        return $this->with($arrivalId, function (Arrival $a, AfterCare $c) use ($number, $born, $me): Patient {
            $this->open($a, $c);
            $patient = $this->arrivals->fileLater($a->id, $number, $born, $me);
            $this->line($c, 'file', ['words' => "File {$number}"], $me);

            return $patient;
        });
    }

    public function payer(string $arrivalId, string $payer, StaffMember $me): void
    {
        $this->with($arrivalId, function (Arrival $a, AfterCare $c) use ($payer, $me): void {
            $this->ready($a, $c);
            $payer === 'aid' && Patient::query()->findOrFail($a->patient_id)->medical_aid === null && throw new Refusal('First write the medical aid into the file.');
            // Asked somewhere already: first write down what they said. Else two sides are asked for the same money.
            $c->given_on !== null && throw new Refusal('Somebody was asked already. First write down what they said.');
            $c->update(['payer' => $payer]);
            $this->line($c, 'payer', ['words' => $this->rules->payers[$payer]['title']], $me);
        });
    }

    /** Handed in on a form of somebody else. We only write it down. */
    public function given(string $arrivalId, string $on, string $reference, Centre $centre, StaffMember $me): void
    {
        $this->with($arrivalId, function (Arrival $a, AfterCare $c) use ($on, $reference, $centre, $me): void {
            $this->ready($a, $c);
            $this->rules->outside($c->payer) && $c->given_on === null || throw new Refusal('This was written down already, or a bill from here is the way.');
            $on > Country::of($centre->country)->today()->toDateString() && throw new Refusal('This day has not come yet.');
            $c->update(['given_on' => $on, 'reference' => $reference]);
            $this->line($c, 'given', ['words' => trim("{$this->rules->payers[(string) $c->payer]['title']}, ".Carbon::parse($on)->format('j M Y').". {$reference}", ' .')], $me);
        });
    }

    /** @param  bool  $paid  False: they said no. Then somebody chooses again who pays */
    public function answered(string $arrivalId, bool $paid, string $words, StaffMember $me): void
    {
        $this->with($arrivalId, function (Arrival $a, AfterCare $c) use ($paid, $words, $me): void {
            $this->open($a, $c);
            $c->given_on === null && throw new Refusal('Nobody outside was asked.');
            $c->update($paid ? ['settled_at' => now(), 'settled_by' => $me->id, 'watch_on' => null, 'watch_words' => null] : ['payer' => null, 'given_on' => null, 'reference' => null]);
            $this->line($c, $paid ? 'settled' : 'no', ['words' => $words], $me);
        });
    }

    /** A day of the hospital, with a reason. The program knows no last day of anybody. */
    public function watch(string $arrivalId, ?string $on, string $words, Centre $centre, StaffMember $me): void
    {
        $this->with($arrivalId, function (Arrival $a, AfterCare $c) use ($on, $words, $centre, $me): void {
            $c->off_at !== null || $c->settled_at !== null ? throw new Refusal('This is finished. Nothing has to be watched.') : null;
            $today = Country::of($centre->country)->today();
            $on !== null && ($on < $today->toDateString() || $on > $today->addDays($this->rules->number('watchDays'))->toDateString()) && throw new Refusal('Choose a day from today on.');
            $c->update(['watch_on' => $on, 'watch_words' => $on === null ? null : $words]);
            $this->line($c, 'watch', ['words' => $on === null ? 'Nothing to watch any more' : Carbon::parse($on)->format('j M Y').": {$words}"], $me);
        });
    }

    public function askOff(string $arrivalId, string $why, StaffMember $me): void
    {
        $this->with($arrivalId, function (Arrival $a, AfterCare $c) use ($why, $me): void {
            $this->open($a, $c);
            AfterCare::calm($a, $c) || throw new Refusal('The emergency is not over yet.');
            $c->off_asked_at !== null && throw new Refusal('Somebody has asked for this already.');
            $c->given_on !== null && throw new Refusal('Somebody was asked for the money. First write down what they said.');
            $c->update(['off_why' => $why, 'off_asked_by' => $me->id, 'off_asked_at' => now()]);
            $this->line($c, 'asks', ['words' => $why], $me);
        });
    }

    public function sayOff(string $arrivalId, bool $yes, StaffMember $me): void
    {
        $this->with($arrivalId, function (Arrival $a, AfterCare $c) use ($yes, $me): void {
            $this->open($a, $c);
            $c->off_asked_at === null && throw new Refusal('Nobody has asked for this.');
            $alone = $c->off_asked_by === $me->id;
            $yes && $alone && ! LetGoDesk::alone($me) && throw new Refusal('You asked for it yourself. Somebody else has to say yes.');

            if (! $yes) {
                $c->update(['off_why' => null, 'off_asked_by' => null, 'off_asked_at' => null]);
                $this->line($c, 'back', [], $me);

                return;
            }

            $c->update(['off_at' => now(), 'off_by' => $me->id, 'off_alone' => $alone, 'bill_id' => null, 'watch_on' => null, 'watch_words' => null]);
            $this->line($c, 'off', [], $me);
            $this->log->centre($me, 'after.off', ['number' => (string) $a->number], patientId: $a->patient_id);
        });
    }

    /** One kind message, once. Never to the phone of somebody who has died, and never with an amount. */
    public function tell(string $arrivalId, Centre $centre, StaffMember $me): void
    {
        $this->with($arrivalId, function (Arrival $a, AfterCare $c) use ($centre, $me): void {
            $a->ended_why === 'died' && throw new Refusal('This person has died. Speak with the family, and send nothing.');
            $c->told_at !== null && throw new Refusal('The message went out already. It goes out once.');
            $bill = $this->bill($c);
            $bill !== null && AfterCare::counts($bill) || throw new Refusal('First make the bill.');
            $this->money->due($bill) > 0 || throw new Refusal('The patient has nothing to pay now.');
            app(CareFirst::class)->stop($bill->patient_id);
            $this->messenger->toPatient('after_care_bill', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('me.money')], Patient::query()->findOrFail($bill->patient_id));
            $c->update(['told_at' => now()]);
            $this->line($c, 'told', [], $me);
        });
    }

    /** Asked before a bill is made, and again when it is written. */
    public function mayBill(string $arrivalId, string $patientId): AfterCare
    {
        $a = Arrival::query()->lockForUpdate()->findOrFail($arrivalId);
        $a->patient_id !== null && in_array($a->patient_id, CareBook::filesOf($patientId), true) || throw new Refusal('This emergency lies in the file of somebody else.');
        $c = $this->of($a);
        AfterCare::counts($this->bill($c)) && throw new Refusal('There is a bill for this emergency already. Nobody pays twice.');
        $this->ready($a, $c);
        $c->off_asked_at !== null && throw new Refusal('Somebody has asked not to charge for this. Wait for the answer.');
        $this->rules->outside($c->payer) && throw new Refusal('Somebody outside pays for this. Write down first that they said no.');

        return $c;
    }

    public function billed(AfterCare $c, Bill $bill, StaffMember $me): void
    {
        $c->update(['bill_id' => $bill->id, 'payer' => $bill->payer->value === 'medical_aid' ? 'aid' : 'self']);
        $this->line($c, 'billed', ['words' => "Bill {$bill->number}"], $me);
    }

    public function bill(?AfterCare $c): ?Bill
    {
        return $c?->bill_id === null ? null : Bill::query()->with(['payments', 'creditNote'])->find($c->bill_id);
    }

    private function open(Arrival $a, AfterCare $c): void
    {
        ($c->off_at !== null || $c->settled_at !== null) && throw new Refusal('This is finished already.');
        AfterCare::counts($this->bill($c)) && throw new Refusal('There is a bill already. Change it there.');
    }

    /** Care has ended, somebody knows who it is, and the care team has written what was done. */
    private function ready(Arrival $a, AfterCare $c): void
    {
        $this->open($a, $c);
        AfterCare::calm($a, $c) || throw new Refusal('The emergency is not over yet. Care comes first.');
        $a->patient_id === null && throw new Refusal('Nobody knows yet who this is. First put it into a file.');
        $c->done === null && throw new Refusal('The care team has not written yet what was done.');
    }

    private function of(Arrival $a): AfterCare
    {
        return AfterCare::query()->where('arrival_id', $a->id)->lockForUpdate()->first() ?? AfterCare::create(['arrival_id' => $a->id])->refresh();
    }

    /** @param  array<string, string>  $body */
    private function line(AfterCare $c, string $kind, array $body, StaffMember $me): void
    {
        AfterCareLine::create(['after_care_id' => $c->id, 'kind' => $kind, 'body' => $body, 'made_by' => $me->id]);
    }

    /**
     * @template T
     *
     * @param  Closure(Arrival, AfterCare): T  $work
     * @return T
     */
    private function with(string $arrivalId, Closure $work): mixed
    {
        return DB::transaction(function () use ($arrivalId, $work): mixed {
            // The same lock as in the first hour, so nothing changes under our hands.
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["arrivals:{$this->context->requireCentreId()}"]);
            $a = Arrival::query()->lockForUpdate()->findOrFail($arrivalId);
            $a->state === 'on' && throw new Refusal('This person is in the emergency department now. Care comes first.');
            $a->ended_why === 'wrong' && abort(404);

            return $work($a, $this->of($a));
        });
    }
}
