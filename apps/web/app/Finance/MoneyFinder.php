<?php

declare(strict_types=1);

namespace App\Finance;

use App\Bills\Bill;
use App\Bills\Drawer;
use App\Bills\Payment;
use App\Bills\PayWay;
use App\Bills\Safe;
use App\Bills\SafeMove;
use App\Buying\Order;
use App\Buying\OrderReturn;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Online\Refund;
use App\Prices\Money;
use Illuminate\Database\Eloquent\Builder as Many;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;
use stdClass;

/**
 * Looks at all money of a month and says what does not fit: how much, who can say something about it, and what to do next.
 * It only reads. Names of patients never come out of here.
 *
 * @phpstan-type Item array{target: string, title: string, text: string, cents: int, who: ?string, name: string, day: string, next: string, path: ?string, hard: bool}
 * @phpstan-type Found array{items: list<Item>, more: int, moreCents: int}
 */
final readonly class MoneyFinder
{
    /** The groups in which money goes back without another word, as in CashDesk::sameWay(). */
    private const string GROUP = "case way when 'cash' then 'cash' when 'card' then 'card' else 'transfer' end";

    public function __construct(private FinanceRules $rules, private Safe $safe, private StoreMoney $store, private Months $months) {}

    /**
     * @param  ?list<array{key: string, title: string, n: int, wrong: int}>  $sums  When they are calculated already
     * @return array<string, Found> By check
     */
    public function of(string $month, Centre $centre, Country $country, ?array $sums = null): array
    {
        $names = StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [$m->id => $m->name])->all();
        $today = $country->today();
        $end = min(Months::end($month), $today->toDateString());

        $files = BankFile::query()->get(['id', 'from_on', 'to_on', 'made_by']);
        $sums ??= $this->sums($month, $end, $country);

        return [
            'drawers' => $this->drawers($month, $end, $country, $names),
            'safe' => $this->safe($month, $end, $today, $country, $names),
            'bank' => $this->payments($month, $end, $files, $names),
            'lines' => $this->lines($month, $end, $today, $files, $names),
            'refunds' => $this->refunds($month, $end, $today, $names),
            'store' => $this->store($month, $end, $today, $centre, $country, $names),
            'sums' => ['items' => array_values(array_map(fn (array $p): array => $this->item("sum:{$p['key']}", $p['title'], "{$p['wrong']} of {$p['n']} do not add up.", 0, null, [], $end, 'Stop and call our help. A program made this mistake, not you.', null, true), array_filter($sums, fn (array $p): bool => $p['wrong'] > 0))), 'more' => 0, 'moreCents' => 0],
        ];
    }

    /** @param  array<string, string>  $names
     * @return Found */
    private function drawers(string $from, string $end, Country $country, array $names): array
    {
        $items = [];
        $today = $country->today()->toDateString();
        $dayOf = fn (Carbon $t): string => $t->copy()->setTimezone($country->timezone)->toDateString();

        foreach (Drawer::query()->with(['payments', 'deposits', 'moves'])->where('state', '<>', 'agreed')->orderBy('opened_at')->get() as $d) {
            $day = $dayOf($d->opened_at);

            // The drawer of today is still in use.
            if ($day > $end || $day < $from || ($day === $today && $d->state === 'open')) {
                continue;
            }

            $items[] = $this->item("drawer:{$d->id}", $d->state === 'open' ? 'A drawer was never counted' : 'A difference has no answer yet', $d->state === 'open' ? 'Cash can lie there, or be gone.' : 'Counted: '.$this->money((int) $d->counted_cents, $country).', and there should be '.$this->money($d->expected(), $country).'.', $d->state === 'open' ? $d->expected() : ($d->difference() ?? 0), $d->staff_member_id, $names, $day, $d->state === 'waiting' ? 'Somebody else says yes, or asks to count again.' : 'Count it and write the reason.', "/centre/cash/{$d->id}", true);
        }

        // Yesterday R500 for change, today R300: R200 went somewhere, and every count is still right.
        $last = [];

        foreach (Drawer::query()->where('by_itself', false)->where('opened_at', '>=', Carbon::parse($from)->subDays($this->rules->check['floatDays']))->orderBy('opened_at')->get() as $d) {
            $day = $dayOf($d->opened_at);
            $before = $last[$d->staff_member_id] ?? null;
            $last[$d->staff_member_id] = $d->float_cents;

            if ($before !== null && $before !== $d->float_cents && $day >= $from && $day <= $end) {
                $items[] = $this->item("float:{$d->id}", 'The cash for change is another amount', 'It was '.$this->money($before, $country).', and the next drawer began with '.$this->money($d->float_cents, $country).'.', $d->float_cents - $before, $d->staff_member_id, $names, $day, $d->float_cents < $before ? 'Ask where the rest is. Did it go into the safe? Write it down there.' : 'Ask where it came from. Did it come out of the safe? Write it down there.', "/centre/cash/{$d->id}", false);
            }
        }

        $loose = Payment::query()->where('way', PayWay::Cash)->whereNull('drawer_id')->whereBetween('day', [$from, $end])->whereNotIn('id', Matcher::never())->orderBy('number')->limit(1000)->get();
        $numbers = $this->numbers($loose->pluck('bill_id'));

        foreach ($loose as $p) {
            $items[] = $this->item("payment:{$p->id}", "Cash without a drawer, bill {$numbers[$p->bill_id]}", 'It is not in any count.', $p->amount_cents, $p->received_by, $names, $p->day, 'Ask where this cash is, and put it into the safe.', "/centre/bills/{$p->bill_id}", true);
        }

        return $this->cut($items);
    }

    /** @param  array<string, string>  $names
     * @return Found */
    private function safe(string $from, string $end, Carbon $today, Country $country, array $names): array
    {
        $items = [];
        $late = $today->copy()->subDays($this->rules->check['depositDays'])->toDateString();

        foreach (SafeMove::query()->where('kind', 'bank')->whereBetween('day', [$from, min($end, $late)])->whereDoesntHave('check')->whereNotIn('id', SafeMove::query()->whereNotNull('undoes_id')->select('undoes_id'))->orderBy('day')->get() as $m) {
            $items[] = $this->item("deposit:{$m->id}", 'A deposit was not seen at the bank', 'It left the safe, and nobody found it on the statement.', -$m->amount_cents, $m->moved_by, $names, $m->day, 'Somebody else looks for it on the bank statement. Not there? Ask for the slip.', '/centre/safe', true);
        }

        $there = $this->safe->balance();

        if ($end === $today->toDateString() && $there < 0) {
            $items[] = $this->item('safe:below', 'The safe is below zero', 'More went out than ever came in.', $there, null, $names, $end, 'Count the safe. Something was not written down.', '/centre/safe', true);
        }

        $counted = SafeMove::query()->where('kind', 'count')->whereBetween('day', [$from, $end])->exists();
        $used = SafeMove::query()->whereBetween('day', [$from, $end])->exists() || Drawer::query()->where('state', 'agreed')->whereBetween('closed_day', [$from, $end])->whereColumn('counted_cents', '<>', 'float_cents')->exists();

        if (! $counted && $used && $end >= Months::end($from)) {
            $items[] = $this->item("count:{$from}", 'Nobody counted the safe in this month', 'Without a count nobody knows if the cash is there.', 0, null, $names, $end, 'Count it now, best with two people.', '/centre/safe', false);
        }

        return $this->cut($items);
    }

    /** Payments that the bank should show by now, and does not.
     * @param  Collection<int, BankFile>  $files
     * @param  array<string, string>  $names
     * @return Found */
    private function payments(string $from, string $end, Collection $files, array $names): array
    {
        $rows = $this->notSeen($from, $end, $files);

        if ($rows === null) {
            return $this->cut([]);
        }

        $sum = (clone $rows)->toBase()->selectRaw('count(*) as n, coalesce(sum(amount_cents), 0) as cents')->first();
        $some = $rows->orderBy('day')->orderBy('number')->limit($this->rules->check['shown'])->get();
        $bills = Bill::query()->whereKey($some->pluck('bill_id')->unique())->pluck('number', 'id');
        $items = array_values($some->map(fn (Payment $p): array => $this->item("payment:{$p->id}", ($p->amount_cents < 0 ? 'Money back' : $p->way->label()).", bill {$bills[$p->bill_id]}", $p->amount_cents < 0 ? 'Written down as given back. The bank does not show it.' : 'Written down as paid. The bank does not show it.', $p->amount_cents, $p->received_by, $names, $p->day, match (true) {
            $p->amount_cents < 0 => 'Look if it went out another day. Was it never sent? Send it now.',
            $p->way === PayWay::Card => 'Look at the slip of the card machine. Was it refused? Undo the payment on the bill.',
            $p->way === PayWay::Online => 'Look on the page of your payment service if it was paid out.',
            $p->way === PayWay::MedicalAid => 'Look at the statement of the medical aid.',
            default => 'Ask the patient for the proof of payment. Was it never sent? Undo the payment on the bill.',
        }, "/centre/bills/{$p->bill_id}", true))->all());

        return ['items' => $items, 'more' => max(0, (int) ($sum->n ?? 0) - count($items)), 'moreCents' => (int) ($sum->cents ?? 0) - array_sum(array_column($items, 'cents'))];
    }

    /**
     * Only days that a file of the bank covers. For the others nobody can know it yet.
     *
     * @param  Collection<int, BankFile>  $files
     * @return ?Many<Payment>
     */
    private function notSeen(string $from, string $end, Collection $files): ?Many
    {
        if ($files->isEmpty()) {
            return null;
        }

        $until = min($end, Carbon::parse((string) $files->max('to_on'))->subDays($this->rules->check['bankDays'])->toDateString());

        return Payment::query()->where('way', '<>', PayWay::Cash)->whereBetween('day', [max($from, (string) $files->min('from_on')), $until])->whereNotIn('id', Matcher::seen())->whereNotIn('id', Matcher::never())
            // Undone on a later day, and the bank shows neither: together they are nothing.
            ->whereNotExists(fn (Builder $q) => $q->from('payments as other')->whereRaw('(other.undoes_id = payments.id or other.id = payments.undoes_id)')->whereNotIn('other.id', Matcher::seen()));
    }

    /** @param  Collection<int, BankFile>  $files
     * @param  array<string, string>  $names
     * @return Found */
    private function lines(string $from, string $end, Carbon $today, Collection $files, array $names): array
    {
        $items = [];
        $last = $files->max('to_on');
        $want = min($end, $today->copy()->subDays($this->rules->check['fileDays'])->toDateString());

        // A practice without any payment at the bank needs no file.
        if ($want >= $from && ($last === null || $last < $want) && Payment::query()->where('way', '<>', PayWay::Cash)->whereBetween('day', [$from, $want])->exists()) {
            $items[] = $this->item("file:{$from}", $last === null || $last < $from ? 'No file of the bank for this month' : 'The file of the bank is too old', $last === null ? 'Nobody compared the bank with your payments yet.' : 'It ends on '.Carbon::parse((string) $last)->format('j M').'. For later days nobody knows if the money came.', 0, null, $names, $want, 'Download a new file at your bank and read it here.', '/centre/finance/bank', false);
        }

        $readers = $files->pluck('made_by', 'id');
        $rows = BankLine::query()->whereBetween('day', [$from, $end])->whereNotIn('id', BankMatch::query()->whereNull('undone_at')->select('line_id'));
        $sum = (clone $rows)->toBase()->selectRaw('count(*) as n, coalesce(sum(cents), 0) as cents')->first();
        $some = $rows->orderBy('day')->orderBy('id')->limit($this->rules->check['shown'])->get();

        foreach ($some as $l) {
            // The words of the bank can hold the name of a patient. They stay on the page of the bank.
            $items[] = [...$this->item("line:{$l->id}", $l->cents < 0 ? 'Money went out, and nobody wrote down why' : 'Money came in, and nobody wrote down from whom', 'It stands on the bank statement only.', $l->cents, null, $names, $l->day, $l->cents < 0 ? 'Match it with a cost, or make a new one.' : 'Match it with payments, or find the open bill.', '/centre/finance/bank', true), 'name' => 'File read by '.($names[(string) ($readers[$l->file_id] ?? '')] ?? '')];
        }

        return ['items' => $items, 'more' => max(0, (int) ($sum->n ?? 0) - $some->count()), 'moreCents' => (int) ($sum->cents ?? 0) - (int) $some->sum('cents')];
    }

    /** @param  array<string, string>  $names
     * @return Found */
    private function refunds(string $from, string $end, Carbon $today, array $names): array
    {
        $items = [];
        // More was paid than the bill is. That needs a credit note, or money that came online by itself: by hand nobody can write more than is open. It stays here until the money went back, whatever month it is of.
        $over = DB::select(<<<'SQL'
            select b.id, b.number, b.total_cents + coalesce(c.total_cents, 0) - p.cents as open, p.last_day, p.last_by
            from bills b left join bills c on c.corrects_id = b.id
            join lateral (select sum(amount_cents) as cents, max(day) as last_day, (array_agg(received_by order by number desc))[1] as last_by from payments where bill_id = b.id) p on p.cents is not null
            where b.id in (select corrects_id from bills where corrects_id is not null union select bill_id from payments where way = 'online') and b.corrects_id is null and b.total_cents + coalesce(c.total_cents, 0) < p.cents and p.last_day <= ? order by b.number limit 200
            SQL, [$end]);

        $all = Refund::query()->whereIn('state', ['waiting', 'sent'])->oldest()->get();
        $running = $all->pluck('bill_id')->all();

        foreach ($over as $b) {
            $coming = in_array($b->id, $running, true);
            $items[] = $this->item("bill:{$b->id}", "Bill {$b->number}: more was paid than it costs", $coming ? 'A part is on its way back online.' : 'This money belongs to the patient or the medical aid.', (int) $b->open, $b->last_by, $names, (string) $b->last_day, $coming ? 'Wait until the payment service has sent it.' : 'Give it back the way it came, and write it down on the bill.', "/centre/bills/{$b->id}", true);
        }

        $old = $today->copy()->subDays($this->rules->check['refundDays'])->startOfDay();

        $slow = $all->filter(fn (Refund $r): bool => $r->created_at->lt($old));
        $numbers = $this->numbers($slow->pluck('bill_id'));

        foreach ($slow as $r) {
            $items[] = $this->item("refund:{$r->id}", "Bill {$numbers[$r->bill_id]}: a refund takes long", $r->state === 'waiting' ? 'Nobody said yes or no.' : 'The payment service has not sent it yet.', -$r->amount_cents, $r->asked_by, $names, $r->created_at->toDateString(), $r->state === 'waiting' ? 'Say yes or no on the page of the bills.' : 'Call your payment service.', $r->state === 'waiting' ? '/centre/bills' : "/centre/bills/{$r->bill_id}", true);
        }

        // Paid by card, back in cash: allowed with a reason, and the oldest trick to take money out of a drawer.
        $other = Payment::query()->toBase()->whereIn('bill_id', Payment::query()->where('amount_cents', '<', 0)->whereBetween('day', [$from, $end])->select('bill_id'))
            ->selectRaw('bill_id, '.self::GROUP.' as kind, sum(amount_cents) as cents, max(day) as last_day, (array_agg(received_by order by number desc))[1] as last_by')->groupByRaw('bill_id, '.self::GROUP)->havingRaw('sum(amount_cents) < 0')->get();

        $numbers = $this->numbers($other->pluck('bill_id'));

        foreach ($other as $o) {
            $items[] = $this->item("other:{$o->bill_id}:{$o->kind}", "Bill {$numbers[(string) $o->bill_id]}: given back another way than paid", ['cash' => 'It went back in cash.', 'card' => 'It went back to a card.', 'transfer' => 'It went back by bank transfer.'][(string) $o->kind], (int) $o->cents, $o->last_by, $names, (string) $o->last_day, 'Somebody else asks why, and calls the patient if it is not clear.', "/centre/bills/{$o->bill_id}", false);
        }

        return $this->cut($items);
    }

    /** @param  array<string, string>  $names
     * @return Found */
    private function store(string $from, string $end, Carbon $today, Centre $centre, Country $country, array $names): array
    {
        $items = [];
        $day = fn (?Carbon $t): string => ($t ?? now())->copy()->setTimezone($country->timezone)->toDateString();

        foreach (OrderReturn::query()->with('order.vendor')->whereHas('order', fn ($q) => $q->where('for_centre_id', $centre->id))->where(['wants' => 'money', 'off' => false])->whereIn('stage', ['agreed', 'settled', 'referee'])->oldest()->get() as $r) {
            if ($day($r->created_at) > $end) {
                continue;
            }

            $said = $r->stage === 'settled';
            $items[] = [...$this->item("return:{$r->id}", "Order {$r->order->number}: {$r->order->vendor->name} ".($said ? 'says the money is back' : 'has to give money back'), $said ? 'Nobody has looked yet if it came.' : ($r->reason === 'cancelled' ? 'The order was paid and then cancelled.' : 'Goods went back.'), $r->amount_cents, null, $names, $day($r->created_at), $said ? 'Look at the bank. Is it there? Tap "Solved" on the order.' : 'Call the vendor. After the last day you can ask HQ to decide.', "/centre/store/orders/{$r->order_id}", true), 'name' => $r->order->vendor->name];
        }

        $costs = CentreCost::query()->whereNull('ended')->whereNotNull('approved_by')->whereNotNull('order_id')->whereBetween('day', [$from, $end])->get()->keyBy('order_id');

        foreach (Order::ofCentre($centre->id)->whereKey($costs->keys())->with('vendor')->orderBy('number')->get() as $o) {
            $c = $costs->get($o->id) ?? throw new LogicException('This order has no cost.');

            if ($c->paid_on !== null && $o->pay_state === 'open') {
                $items[] = $this->item("told:{$o->id}", "Order {$o->number} is paid, and {$o->vendor->name} does not know it", 'The costs say paid. The order says open.', $c->cents, $c->made_by, $names, $c->paid_on, 'Tap "We have paid" on the order. Else the vendor asks for it again.', "/centre/store/orders/{$o->id}", false);
            } elseif ($c->paid_on === null && $o->pay_state === 'paid') {
                $items[] = $this->item("open:{$o->id}", "{$o->vendor->name} has the money of order {$o->number}, and the costs say open", 'Somebody could pay it a second time.', $c->cents, $c->made_by, $names, $c->day, 'Match it at the bank, or mark the cost as paid.', '/centre/finance/costs?month='.Months::of($c->day), true);
            }
        }

        $late = CentreCost::query()->whereNull('ended')->whereNotNull('approved_by')->whereNull('paid_on')->where('cents', '>', 0)->where('due_on', '<', $today->toDateString())->whereBetween('day', [$from, $end])->orderBy('due_on')->get();
        $parts = CentreCost::parts(array_values($late->modelKeys()));

        foreach ($late as $c) {
            $items[] = $this->item("late:{$c->id}", "{$c->about['name']} is late", 'To pay until '.Carbon::parse($c->due_on)->format('j M').($parts[$c->id] === 0 ? '.' : ', and only '.$this->money($parts[$c->id], $country).' is paid.'), $c->cents - $parts[$c->id], $c->made_by, $names, $c->due_on, 'Pay it at your bank, then match the line.', '/centre/finance/costs?month='.Months::of($c->day), false);
        }

        foreach ($this->store->back($centre) as $r) {
            $items[] = $this->item("credit:{$r->id}", "Goods of order {$r->order->number} went back, and the costs are too high", 'The money back is not in the costs.', $r->amount_cents, null, $names, $day($r->updated_at), 'Put it in with one tap.', '/centre/finance/costs', false);
        }

        foreach ($this->twice($from, $end) as [$first, $second]) {
            $items[] = $this->item("twice:{$second->id}", 'Paid twice?', 'The bank shows the same amount to the same name on '.Carbon::parse($first->day)->format('j M').' too.', $second->cents, null, $names, $second->day, 'Look at both. Was it a mistake? Ask for the money back.', '/centre/finance/bank', true);
        }

        return $this->cut($items);
    }

    /**
     * The same amount to the same name within a few days. When each belongs to a cost of its own, it is right.
     *
     * @return list<array{BankLine, BankLine}>
     */
    private function twice(string $from, string $end): array
    {
        $days = $this->rules->check['twiceDays'];
        $lines = BankLine::query()->where('cents', '<', 0)->whereBetween('day', [Carbon::parse($from)->subDays($days)->toDateString(), $end])->orderBy('day')->orderBy('id')->limit(2000)->get()->groupBy('cents')->filter(fn (Collection $of): bool => $of->count() > 1);
        $matched = BankMatch::query()->whereNull('undone_at')->whereIn('line_id', $lines->flatten()->pluck('id'))->pluck('kind', 'line_id');
        $found = [];

        foreach ($lines as $same) {
            $before = [];

            foreach ($same as $l) {
                $name = self::plain($l->words);
                $first = $before[$name] ?? null;
                $before[$name] = $l;

                if ($name !== '' && $first !== null && $l->day >= $from && Carbon::parse($first->day)->diffInDays(Carbon::parse($l->day)) <= $days && ! ($matched->has($first->id) && $matched->has($l->id))) {
                    $found[] = [$first, $l];
                }
            }
        }

        return $found;
    }

    /**
     * What a program has to get right. It is looked at again each time, not believed.
     *
     * @return list<array{key: string, title: string, n: int, wrong: int}>
     */
    public function sums(string $from, string $end, Country $country): array
    {
        // One question for all of them: this runs on the page of the month too.
        $rows = DB::select(<<<'SQL'
            select 'bills' as key, count(*) as n, count(*) filter (where b.total_cents <> l.cents or b.vat_cents <> l.vat) as wrong
            from bills b join lateral (select coalesce(sum(amount_cents), 0) as cents, coalesce(sum(vat_cents), 0) as vat from bill_lines where bill_id = b.id) l on true where b.day between :a1 and :b1
            union all select 'undone', count(*), count(*) filter (where p.amount_cents <> -f.amount_cents or p.way <> f.way or p.bill_id <> f.bill_id)
            from payments p join payments f on f.id = p.undoes_id where p.day between :a2 and :b2
            union all select 'numbers', count(*), coalesce(max(number) - min(number) + 1 - count(*), 0) from payments
            union all select 'drawers', count(*), count(*) filter (where d.expected_cents <> d.float_cents + coalesce((select sum(amount_cents) from drawer_moves where drawer_id = d.id), 0) + coalesce((select sum(amount_cents) from payments where drawer_id = d.id and way = 'cash'), 0))
            from drawers d where d.state = 'agreed' and d.closed_day between :a3 and :b3
            union all select 'lines', count(*), count(*) filter (where l.cents <> m.cents)
            from bank_lines l join lateral (select sum(cents) as cents from bank_matches where line_id = l.id and undone_at is null) m on m.cents is not null where l.day between :a4 and :b4
            SQL, ['a1' => $from, 'b1' => $end, 'a2' => $from, 'b2' => $end, 'a3' => $from, 'b3' => $end, 'a4' => $from, 'b4' => $end]);
        $titles = ['bills' => 'Every bill is the sum of its lines', 'undone' => 'Every undone payment is exactly the opposite', 'numbers' => 'No receipt number is missing', 'drawers' => 'No cash went in or out after a drawer was finished', 'lines' => 'Every matched line of the bank is the sum of what belongs to it'];
        $closed = $this->closedSheet($from, $country);

        return [
            ...array_values(array_map(fn (stdClass $r): array => ['key' => (string) $r->key, 'title' => $titles[$r->key], 'n' => (int) $r->n, 'wrong' => (int) $r->wrong], $rows)),
            ...($closed === null ? [] : [['key' => 'closed', 'title' => 'A closed month still has the numbers of the day it was closed', 'n' => 1, 'wrong' => $closed ? 0 : 1]]),
        ];
    }

    private function closedSheet(string $month, Country $country): ?bool
    {
        $newest = ClosedMonth::query()->where('month', $month)->orderByDesc('id')->first();

        if ($newest?->kind !== 'closed') {
            return null;
        }

        $now = $this->months->sheet($month, $country);

        return collect(['received', 'billed', 'credited', 'costs', 'vatOut', 'vatIn'])->every(fn (string $k): bool => (int) $newest->body['sheet'][$k] === (int) $now[$k]);
    }

    /** @param  array<string, string>  $names
     * @return Item */
    private function item(string $target, string $title, string $text, int $cents, ?string $who, array $names, string $day, string $next, ?string $path, bool $hard): array
    {
        return ['target' => $target, 'title' => $title, 'text' => $text, 'cents' => $cents, 'who' => $who, 'name' => $names[$who ?? ''] ?? '', 'day' => $day, 'next' => $next, 'path' => $path, 'hard' => $hard];
    }

    /** @param  list<Item>  $items
     * @return Found */
    private function cut(array $items): array
    {
        $some = array_slice($items, 0, $this->rules->check['shown']);
        $rest = array_slice($items, count($some));

        return ['items' => $some, 'more' => count($rest), 'moreCents' => array_sum(array_column($rest, 'cents'))];
    }

    /**
     * @param  Collection<int, mixed>  $billIds
     * @return array<string, int>
     */
    private function numbers(Collection $billIds): array
    {
        return $billIds->isEmpty() ? [] : Bill::query()->whereIn('id', $billIds->unique())->pluck('number', 'id')->all();
    }

    private function money(int $cents, Country $country): string
    {
        return ($cents < 0 ? 'minus ' : '').Money::text(abs($cents), $country->sign);
    }

    /** Only the letters: the bank puts another number behind each line. */
    private static function plain(string $words): string
    {
        return trim((string) preg_replace('/[^\p{L}]+/u', ' ', mb_strtolower($words)));
    }
}
