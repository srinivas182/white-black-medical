<?php

declare(strict_types=1);

namespace App\Finance;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Buying\BuySettings;
use App\Buying\Order;
use App\Buying\OrderReturn;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Delivery\Proofs;
use App\Prices\Money;
use App\Prices\VatSettings;
use App\Refusal;
use Illuminate\Support\Carbon;

/** What the centre has to pay. We write it down. The centre pays at its own bank. */
final readonly class Costs
{
    public function __construct(private ActivityLog $log, private Months $months, private FinanceRules $rules, private Proofs $proofs, private StoreMoney $store) {}

    /** @param  array{kind: string, name: string, from: string, words: string, cents: int, vat: int, day: string, due: string, repeats: bool, key: string}  $said */
    public function add(array $said, ?string $photo, Country $country, StaffMember $by, ?string $paidOn = null): CentreCost
    {
        $this->months->alone();
        $known = CentreCost::query()->where('key', $said['key'])->first();

        if ($known !== null) {
            return $known;
        }

        $this->months->mustBeOpen($said['day']);

        if (abs($said['vat']) >= abs($said['cents']) || ($said['vat'] !== 0 && ($said['vat'] < 0) !== ($said['cents'] < 0))) {
            throw new Refusal('The VAT has to be less than the amount.');
        }

        $repeat = null;

        if ($said['repeats']) {
            CostRepeat::query()->whereNull('until')->count() < $this->rules->mostRepeats || throw new Refusal('There are enough costs that repeat. Stop one first.');
            $repeat = CostRepeat::create(['kind' => $said['kind'], 'about' => ['name' => $said['name'], 'from' => $said['from']], 'cents' => $said['cents'], 'vat_cents' => $said['vat'], 'day_of_month' => (int) substr($said['day'], 8), 'from_month' => Months::of($said['day']), 'made_by' => $by->id]);
        }

        $jpg = $photo === null ? null : $this->proofs->draw($photo);
        $cost = CentreCost::create([
            'kind' => $said['kind'], 'about' => ['name' => $said['name'], 'from' => $said['from'], 'words' => $said['words']], 'cents' => $said['cents'], 'vat_cents' => $said['vat'], 'day' => $said['day'], 'due_on' => $said['due'], 'paid_on' => $paidOn,
            'photo' => $jpg !== null, 'made_by' => $by->id, 'repeat_id' => $repeat?->id, 'repeat_month' => $repeat?->from_month, 'key' => $said['key'],
        ]);
        $jpg === null || $this->proofs->keepAt($cost->path(), $jpg);
        $this->log->centre($by, 'cost.written', $this->facts($cost, $country));
        $this->mayApprove($cost, $by) && $this->yes($cost, $country, $by);

        return $cost;
    }

    /** The owner says yes to everything, a practice manager up to the limit for buying, and nobody else to what they wrote themselves. */
    public function mayApprove(CentreCost $cost, StaffMember $by): bool
    {
        return $by->isOwner() || ($by->may(Ability::ApproveCosts) && $cost->made_by !== $by->id && abs($cost->cents) <= BuySettings::current()->manager_limit_cents);
    }

    public function answer(string $id, bool $yes, string $why, Country $country, StaffMember $by): CentreCost
    {
        $cost = $this->fresh($id);
        $cost->ended === null && $cost->approved_by === null || throw new Refusal('Somebody has answered this already.');
        $this->mayApprove($cost, $by) || throw new Refusal($cost->made_by === $by->id ? 'Somebody else has to say yes to what you wrote.' : 'This is above your limit. The owner has to say yes.');

        if ($yes) {
            $this->yes($cost, $country, $by);

            return $cost;
        }

        $why !== '' || throw new Refusal('Write a few words why not.');
        $cost->update(['ended' => 'refused', 'ended_because' => $why]);
        $this->endRepeat($cost);
        $this->log->centre($by, 'cost.refused', [...$this->facts($cost, $country), 'why' => $why]);

        return $cost;
    }

    public function paid(string $id, ?string $day, Country $country, StaffMember $by): CentreCost
    {
        $cost = $this->fresh($id);
        $cost->ended === null && $cost->approved_by !== null || throw new Refusal('First somebody has to say yes to this cost.');

        if ($day === null) {
            $this->matched($cost) && throw new Refusal('A line of the bank belongs to this cost. Undo it at the bank first.');
        } else {
            $cost->paid_on === null || throw new Refusal('This is paid already.');
        }

        $cost->update(['paid_on' => $day]);
        $this->log->centre($by, $day === null ? 'cost.unpaid' : 'cost.paid', $this->facts($cost, $country));

        return $cost;
    }

    public function takeOut(string $id, string $why, Country $country, StaffMember $by): void
    {
        $cost = $this->fresh($id);
        $cost->ended === null || throw new Refusal('This is out already.');
        ! $this->months->isClosed($cost->day) || throw new Refusal(Months::title(Months::of($cost->day)).' is closed. Write the same amount as "money back" with a day in an open month.');
        ! $this->matched($cost) || throw new Refusal('A line of the bank belongs to this cost. Undo it at the bank first.');
        $cost->made_by === $by->id || $this->mayApprove($cost, $by) || throw new Refusal('Only who wrote it, or who may say yes, can take it out.');
        $cost->update(['ended' => 'cancelled', 'ended_because' => $why]);
        $this->log->centre($by, 'cost.out', [...$this->facts($cost, $country), 'why' => $why]);
    }

    /** An order from the store: it was agreed when it was bought. */
    public function fromStore(string $orderId, Centre $centre, StaffMember $by): CentreCost
    {
        $this->months->alone();
        $country = Country::of($centre->country);
        $order = $this->months->storeOrders($centre)->with(['vendor', 'returns'])->find($orderId) ?? throw new Refusal('This order is in the costs already.');
        $came = $order->received_at?->copy()->setTimezone($country->timezone) ?? throw new Refusal('This order did not come yet.');
        // Is its month closed, then it counts today.
        $day = $this->months->isClosed($came->toDateString()) ? $country->today()->toDateString() : $came->toDateString();
        // Goods that went back before anything was paid are off this amount already.
        $less = $order->returns->filter(fn (OrderReturn $r): bool => $r->off && in_array($r->stage, StoreMoney::AGREED, true));
        $off = min($order->total_cents, (int) $less->sum('amount_cents'));
        $cost = CentreCost::create([
            'kind' => 'stock', 'about' => ['name' => "Order {$order->number}", 'from' => $order->vendor->name, 'words' => $order->invoice ?? ''], 'cents' => $order->total_cents - $off, 'vat_cents' => ($order->vat_cents ?? 0) - StoreMoney::vatOf($order, $off), 'less' => $less->isEmpty() ? null : array_values($less->modelKeys()), 'day' => $day,
            'due_on' => $came->copy()->addDays($order->pay_way === 'later' ? $order->pay_days : 0)->toDateString(), 'paid_on' => $order->pay_state === 'paid' ? $day : null, 'approved_by' => $by->id, 'approved_at' => now(), 'made_by' => $by->id, 'order_id' => $order->id, 'key' => (string) str()->uuid(),
        ]);
        $this->log->centre($by, 'cost.written', $this->facts($cost, $country));

        return $cost;
    }

    /** Goods went back after the order was a cost. So a cost with a minus stands next to it. */
    public function fromReturn(string $returnId, Centre $centre, StaffMember $by): CentreCost
    {
        $this->months->alone();
        $country = Country::of($centre->country);
        $return = $this->store->back($centre)->firstWhere('id', $returnId) ?? throw new Refusal('This is in the costs already.');
        $order = $return->order;
        $today = $country->today()->toDateString();
        $cost = CentreCost::create([
            'kind' => 'stock', 'about' => ['name' => "Money back, order {$order->number}", 'from' => $order->vendor->name, 'words' => $return->credit_note === null ? '' : "Credit note {$return->credit_note}"], 'cents' => -$return->amount_cents, 'vat_cents' => -StoreMoney::vatOf($order, $return->amount_cents),
            'day' => $today, 'due_on' => $today, 'approved_by' => $by->id, 'approved_at' => now(), 'made_by' => $by->id, 'return_id' => $return->id, 'key' => (string) str()->uuid(),
        ]);
        $this->log->centre($by, 'cost.written', $this->facts($cost, $country));

        return $cost;
    }

    public function stopRepeat(string $id, Country $country, StaffMember $by): void
    {
        $repeat = CostRepeat::query()->whereNull('until')->findOrFail($id);
        $repeat->update(['until' => $country->today()->toDateString()]);
        $this->log->centre($by, 'cost.repeat_off', ['what' => $repeat->about['name']]);
    }

    /** Writes what is due by today. The yes to the first one counts for all of the same amount. */
    public function bringRepeats(Country $country): int
    {
        $this->months->alone();
        $today = $country->today();
        $closed = $this->months->closed();
        $n = 0;

        foreach (CostRepeat::query()->whereNotNull('approved_by')->whereNull('until')->get() as $repeat) {
            $there = CentreCost::query()->where('repeat_id', $repeat->id)->pluck('repeat_month')->map(strval(...))->all();

            for ($month = Carbon::parse($repeat->from_month); $month->toDateString() <= $today->toDateString(); $month->addMonthNoOverflow()) {
                $day = $month->copy()->setDay(min($repeat->day_of_month, $month->daysInMonth))->toDateString();

                if ($day > $today->toDateString() || in_array($month->toDateString(), $there, true) || in_array($month->toDateString(), $closed, true)) {
                    continue;
                }

                CentreCost::create([
                    'kind' => $repeat->kind, 'about' => [...$repeat->about, 'words' => ''], 'cents' => $repeat->cents, 'vat_cents' => $repeat->vat_cents, 'day' => $day, 'due_on' => $day, 'made_by' => $repeat->made_by,
                    'approved_by' => $repeat->approved_by, 'approved_at' => now(), 'repeat_id' => $repeat->id, 'repeat_month' => $month->toDateString(), 'key' => (string) str()->uuid(),
                ]);
                $n++;
            }
        }

        return $n;
    }

    /** @return array<string, mixed> */
    public function page(string $month, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today()->toDateString();
        $closed = $this->months->closed();
        // What is not finished stays on the page, whatever month it is of.
        $rows = CentreCost::query()->where(fn ($q) => $q->whereBetween('day', [$month, Months::end($month)])->orWhere(fn ($q) => $q->whereNull('ended')->where(fn ($q) => $q->whereNull('approved_by')->orWhereNull('paid_on'))))->orderByDesc('day')->orderByDesc('id')->limit(300)->get();
        $repeats = CostRepeat::query()->whereNull('until')->get();
        $names = StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [$m->id => $m->name]);
        $orders = Order::ofCentre($centre->id)->whereKey($rows->pluck('order_id')->filter())->pluck('number', 'id');
        $live = $repeats->pluck('id');
        $parts = CentreCost::parts(array_values($rows->modelKeys()));
        $counts = $rows->filter(fn (CentreCost $c): bool => Months::of($c->day) === $month && $c->ended === null && $c->approved_by !== null);
        $open = $rows->filter(fn (CentreCost $c): bool => in_array($c->state($today), ['open', 'late'], true));

        return [
            'costs' => array_values($rows->map(fn (CentreCost $c): array => [
                'id' => $c->id, 'kind' => $c->kind, 'name' => $c->about['name'], 'from' => $c->about['from'], 'cents' => $c->cents, 'part' => $c->paid_on === null ? $parts[$c->id] : 0, 'vat' => $c->vat_cents, 'day' => $c->day, 'due' => $c->due_on, 'state' => $c->state($today), 'paid' => $c->paid_on,
                'by' => $names[$c->made_by] ?? '', 'yes' => $c->approved_by === null ? null : ($names[$c->approved_by] ?? ''), 'photo' => $c->photo, 'words' => implode('. ', array_filter([$c->about['words'], $c->ended_because ?? ''])), 'mine' => $c->approved_by === null && $c->ended === null && $this->mayApprove($c, $me),
                'repeats' => $c->repeat_id !== null && $live->contains($c->repeat_id), 'store' => $c->order_id === null ? null : ($orders[$c->order_id] ?? null), 'locked' => in_array(Months::of($c->day), $closed, true),
            ])->all()),
            'month' => $month, 'months' => $this->months->choices($country),
            'repeats' => array_values($repeats->map(fn (CostRepeat $r): array => ['id' => $r->id, 'kind' => $r->kind, 'name' => $r->about['name'], 'from' => $r->about['from'], 'cents' => $r->cents, 'dayOfMonth' => $r->day_of_month, 'until' => $r->until])->all()),
            'store' => array_values($this->months->storeOrders($centre)->with('vendor')->orderByDesc('received_at')->limit(20)->get()->map(fn (Order $o): array => ['id' => $o->id, 'number' => $o->number, 'vendor' => $o->vendor->name, 'cents' => $o->total_cents, 'day' => (string) $o->received_at?->copy()->setTimezone($country->timezone)->toDateString()])->all()),
            'back' => array_map(fn (OrderReturn $r): array => ['id' => $r->id, 'number' => $r->order->number, 'vendor' => $r->order->vendor->name, 'cents' => $r->amount_cents, 'day' => $r->updated_at->copy()->setTimezone($country->timezone)->toDateString()], array_values($this->store->back($centre)->all())),
            'total' => (int) $counts->sum('cents'), 'toPay' => (int) $open->sum(fn (CentreCost $c): int => $c->cents - $parts[$c->id]), 'late' => $open->filter(fn (CentreCost $c): bool => $c->due_on < $today)->count(), 'asks' => $rows->filter(fn (CentreCost $c): bool => $c->state($today) === 'asked')->count(),
            'kinds' => array_values($counts->groupBy('kind')->map(fn ($of, string $kind): array => ['name' => $this->rules->kinds[$kind] ?? $kind, 'value' => (int) $of->sum('cents')])->sortByDesc('value')->all()),
            'mayApprove' => $me->may(Ability::ApproveCosts), 'vat' => VatSettings::current()->registered,
        ];
    }

    private function yes(CentreCost $cost, Country $country, StaffMember $by): void
    {
        $cost->update(['approved_by' => $by->id, 'approved_at' => now()]);
        $cost->repeat_id === null || CostRepeat::query()->whereKey($cost->repeat_id)->update(['approved_by' => $by->id]);
        $this->log->centre($by, 'cost.yes', $this->facts($cost, $country));
    }

    private function endRepeat(CentreCost $cost): void
    {
        $cost->repeat_id === null || CostRepeat::query()->whereKey($cost->repeat_id)->whereNull('until')->update(['until' => $cost->day]);
    }

    private function matched(CentreCost $cost): bool
    {
        return BankMatch::query()->whereIn('kind', ['cost', 'fee'])->where('target_id', $cost->id)->whereNull('undone_at')->exists();
    }

    private function fresh(string $id): CentreCost
    {
        $this->months->alone();

        return CentreCost::query()->findOrFail($id);
    }

    /** @return array{what: string, amount: string} */
    private function facts(CentreCost $cost, Country $country): array
    {
        return ['what' => $cost->about['name'], 'amount' => ($cost->cents < 0 ? 'minus ' : '').Money::text(abs($cost->cents), $country->sign)];
    }
}
