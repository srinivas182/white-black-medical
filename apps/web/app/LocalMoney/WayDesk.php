<?php

declare(strict_types=1);

namespace App\LocalMoney;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Bills\Bill;
use App\Bills\CashDesk;
use App\Bills\Drawers;
use App\Bills\Payment;
use App\Bills\PayWay;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Messages\Messenger;
use App\Refusal;
use App\Safety\MoneyChanges;
use App\Tenancy\CentreContext;
use App\Updates\Updates;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The own number of a centre at a local way to pay, and what came in there. We hold no money and are connected to nothing.
 * Another number needs a second person and a waiting time, the same rule as for the bank account: this is a common fraud.
 */
final readonly class WayDesk
{
    public function __construct(private Updates $updates, private ActivityLog $log, private Messenger $messenger, private CashDesk $cash, private Drawers $drawers) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(LocalMoney::UPDATE, $centre);
    }

    /** @return Collection<string, CentreWay> By way. Only what counts now */
    public function numbers(): Collection
    {
        // The newest that has begun. When somebody has ended it, the older ones do not come back.
        return CentreWay::query()->where('state', 'agreed')->where('starts_at', '<=', now())->orderBy('starts_at')->orderBy('created_at')->get()->toBase()->keyBy('way_id')->filter(fn (CentreWay $w): bool => $w->ended_at === null);
    }

    /** @return list<array{id: string, title: string, numberName: string, number: string, name: string, codeName: string}> For a bill */
    public function ready(Centre $centre): array
    {
        if (! $this->on($centre)) {
            return [];
        }

        $numbers = $this->numbers();

        return $numbers->isEmpty() ? [] : array_values(CountryWay::inUse($centre->country)->whereIn('id', $numbers->keys()->all())->get()->map(fn (CountryWay $w): array => ['id' => $w->id, 'title' => $w->title, 'numberName' => $w->number_name, ...$numbers[$w->id]->body, 'codeName' => $w->code_name])->all());
    }

    public function ask(string $wayId, string $number, string $name, Centre $centre, StaffMember $by): CentreWay
    {
        $way = CountryWay::inUse($centre->country)->findOrFail($wayId);
        $this->oneAtATime();
        $this->coming($wayId) === null || throw new Refusal('A new number is on its way already. Stop that one first.');
        $now = $this->numbers()->get($wayId);
        $now === null || $now->body !== ['number' => $number, 'name' => $name] || throw new Refusal('This is your number already.');
        // No money goes anywhere yet, so the very first number starts at once.
        $first = ! CentreWay::query()->where('way_id', $wayId)->whereNotNull('starts_at')->exists();
        $others = $this->others($by);
        $new = CentreWay::create(['way_id' => $wayId, 'body' => ['number' => $number, 'name' => $name], 'state' => $first || $others->isEmpty() ? 'agreed' : 'waiting', 'asked_by' => $by->id, 'starts_at' => $first ? now() : ($others->isEmpty() ? now()->addHours(MoneyChanges::HOURS_ALONE) : null)]);
        $this->log->centre($by, 'localway.asked', ['title' => $way->title]);

        if (! $first) {
            foreach ($others->push($by) as $person) {
                $this->messenger->toStaff('money_change', ['centre' => $centre->name, 'link' => route('centre.localmoney')], $person->phone);
            }
        }

        return $new;
    }

    public function agree(string $id, StaffMember $by): void
    {
        $this->oneAtATime();
        $w = CentreWay::query()->lockForUpdate()->findOrFail($id);
        $w->state === 'waiting' || throw new Refusal('Somebody else has answered already.');
        $w->asked_by !== $by->id || throw new Refusal('Somebody else has to say yes to your change.');
        $w->update(['state' => 'agreed', 'agreed_by' => $by->id, 'starts_at' => now()->addHours(MoneyChanges::HOURS)]);
        $this->log->centre($by, 'localway.agreed', ['title' => CountryWay::query()->findOrFail($w->way_id)->title]);
    }

    /** Stops a number that is on its way, or takes the one in use off the bills. */
    public function stop(string $id, StaffMember $by): void
    {
        $this->oneAtATime();
        $w = CentreWay::query()->lockForUpdate()->findOrFail($id);
        $comes = $w->state === 'waiting' || ($w->state === 'agreed' && $w->starts_at?->isFuture() === true);
        $comes || $this->numbers()->get($w->way_id)?->id === $w->id || throw new Refusal('This number is not used any more already.');
        $comes || $by->may(Ability::SetBills) || abort(403);
        $w->update($comes ? ['state' => 'stopped', 'starts_at' => null] : ['ended_at' => now()]);
        $this->log->centre($by, $comes ? 'localway.stopped' : 'localway.ended', ['title' => CountryWay::query()->findOrFail($w->way_id)->title]);
    }

    public function coming(string $wayId): ?CentreWay
    {
        return CentreWay::query()->where('way_id', $wayId)->where(fn ($q) => $q->where('state', 'waiting')->orWhere(fn ($a) => $a->where('state', 'agreed')->where('starts_at', '>', now())))->first();
    }

    /** Money that has arrived at the own number. The same code never counts twice: showing an old message again is an easy trick. */
    public function receive(Bill $bill, string $wayId, string $code, int $cents, string $key, Centre $centre, StaffMember $by): Payment
    {
        $this->drawers->oneAtATime();
        $known = Payment::query()->where('key', $key)->first();

        if ($known !== null) {
            return $known;
        }

        $way = CountryWay::inUse($centre->country)->findOrFail($wayId);
        $this->numbers()->has($wayId) || throw new Refusal("You have no number at {$way->title}. The owner types it under Money of your country.");
        $code = mb_strtoupper((string) preg_replace('/[\s-]+/', '', $code));
        mb_strlen($code) >= 4 || throw ValidationException::withMessages(['code' => 'Type the whole code of the message.']);
        $mark = hash_hmac('sha256', "way:{$centre->id}:{$wayId}:{$code}", config()->string('app.key'));
        $twice = LocalPayment::query()->where(['way_id' => $wayId, 'code_mark' => $mark])->whereNotIn('payment_id', Payment::query()->whereNotNull('undoes_id')->select('undoes_id'))->first();

        if ($twice !== null) {
            $of = Payment::query()->findOrFail($twice->payment_id);
            throw ValidationException::withMessages(['code' => 'This code stands on bill '.Bill::query()->findOrFail($of->bill_id)->number." already, since {$of->day}. Look at the list of the service, not at the phone of the patient."]);
        }

        $payment = $this->cash->receive($bill, PayWay::BankTransfer, $cents, $key, Country::of($centre->country), $by);
        LocalPayment::create(['payment_id' => $payment->id, 'way_id' => $wayId, 'title' => $way->title, 'code' => $code, 'code_mark' => $mark]);

        return $payment;
    }

    public function compare(string $wayId, string $day, int $there, string $words, Centre $centre, StaffMember $by): bool
    {
        $way = CountryWay::query()->where('country', $centre->country)->findOrFail($wayId);
        $same = $this->sums($day, $day)[$wayId][$day]['cents'] ?? 0;
        $same === $there || mb_strlen($words) >= 3 || throw ValidationException::withMessages(['words' => 'It is not the same. Write what you have found, or that you are still looking.']);
        WayDay::create(['way_id' => $wayId, 'day' => $day, 'there_cents' => $there, 'words' => $words === '' ? null : $words, 'made_by' => $by->id]);
        $this->log->centre($by, 'localway.compared', ['title' => $way->title, 'day' => $day]);

        return $same === $there;
    }

    /** @return array<string, array<string, array{cents: int, count: int}>> By way and day, with undone ones taken off */
    public function sums(string $from, string $until): array
    {
        $out = [];

        foreach (DB::table('payments')->join('local_payments', fn ($j) => $j->on('local_payments.payment_id', '=', 'payments.id')->orOn('local_payments.payment_id', '=', 'payments.undoes_id'))->whereBetween('payments.day', [$from, $until])->groupBy('local_payments.way_id', 'payments.day')
            ->selectRaw('local_payments.way_id, payments.day, sum(payments.amount_cents) as cents, count(*) filter (where payments.undoes_id is null) as n')->get() as $r) {
            $out[$r->way_id][(string) $r->day] = ['cents' => (int) $r->cents, 'count' => (int) $r->n];
        }

        return $out;
    }

    /** @return Collection<int, StaffMember> */
    private function others(StaffMember $by): Collection
    {
        return StaffMember::query()->where('status', 'active')->whereKeyNot($by->id)->get()->toBase()->filter(fn (StaffMember $m): bool => $m->may(Ability::AgreeToMoneyChange))->values();
    }

    private function oneAtATime(): void
    {
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['centre-ways:'.app(CentreContext::class)->requireCentreId()]);
    }
}
