<?php

declare(strict_types=1);

namespace App\Finance;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Bills\Bill;
use App\Bills\Drawer;
use App\Bills\Payment;
use App\Bills\PayWay;
use App\Bills\SafeMove;
use App\Buying\Order;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Files\Table;
use App\Prices\Money;
use App\Refusal;
use App\Tenancy\CentreContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Closes a month, so its numbers never move again. The database refuses a line with a day in a closed month too. */
final readonly class Months
{
    public const string UPDATE = 'finance';

    public function __construct(private ActivityLog $log, private CentreContext $context, private Shares $shares, private FinanceRules $rules) {}

    public static function of(string $day): string
    {
        return substr($day, 0, 7).'-01';
    }

    public static function title(string $month): string
    {
        return Carbon::parse($month)->format('F Y');
    }

    public static function end(string $month): string
    {
        return Carbon::parse($month)->endOfMonth()->toDateString();
    }

    /** @return list<string> */
    public function closed(): array
    {
        return array_values(ClosedMonth::query()->selectRaw('distinct on (month) month, kind')->orderBy('month')->orderByDesc('id')->get()->where('kind', 'closed')->map(fn (ClosedMonth $m): string => $m->month)->all());
    }

    public function isClosed(string $day): bool
    {
        return in_array(self::of($day), $this->closed(), true);
    }

    public function mustBeOpen(string $day): void
    {
        ! $this->isClosed($day) || throw new Refusal(self::title(self::of($day)).' is closed. Use a day in an open month, and write the real day in the words.');
    }

    /** Bills, payments and the pages of finance follow each other here. So nothing slips in while a month closes. */
    public function alone(): void
    {
        foreach (['bills', 'payments', 'finance'] as $what) {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["{$what}:".$this->context->requireCentreId()]);
        }
    }

    /** @return list<array{month: string, title: string, closed: bool}> The newest first */
    public function choices(Country $country): array
    {
        $closed = $this->closed();
        $now = $country->today()->startOfMonth();

        return array_map(function (int $i) use ($closed, $now): array {
            $month = $now->copy()->subMonthsNoOverflow($i)->toDateString();

            return ['month' => $month, 'title' => self::title($month), 'closed' => in_array($month, $closed, true)];
        }, range(0, $this->rules->months));
    }

    /** @return array<string, mixed> Everything that counts in this month. Bills and costs by their day, money by the day it came */
    public function sheet(string $month, Country $country): array
    {
        $days = [$month, self::end($month)];
        $bills = Bill::query()->toBase()->whereBetween('day', $days)->selectRaw('coalesce(sum(total_cents) filter (where corrects_id is null), 0) as billed, coalesce(sum(total_cents) filter (where corrects_id is not null), 0) as credited, coalesce(sum(vat_cents), 0) as vat, count(*) filter (where corrects_id is null) as n')->first();
        $ways = Payment::query()->toBase()->whereBetween('day', $days)->selectRaw('way, sum(amount_cents) as cents')->groupBy('way')->pluck('cents', 'way');
        $costs = CentreCost::query()->toBase()->whereNull('ended')->whereNotNull('approved_by')->whereBetween('day', $days)->selectRaw('kind, sum(cents) as cents, sum(vat_cents) as vat')->groupBy('kind')->get();
        $doctors = $this->doctors($month, $country);
        $received = (int) $ways->sum();
        $spent = (int) $costs->sum('cents');
        $shares = (int) array_sum(array_column($doctors, 'value'));

        return [
            'received' => $received, 'ways' => array_map(fn (PayWay $w): array => ['name' => $w->label(), 'value' => (int) ($ways[$w->value] ?? 0)], PayWay::cases()),
            'billed' => (int) ($bills->billed ?? 0), 'credited' => -(int) ($bills->credited ?? 0), 'vatOut' => (int) ($bills->vat ?? 0), 'vatIn' => (int) $costs->sum('vat'), 'bills' => (int) ($bills->n ?? 0),
            'costs' => $spent, 'kinds' => array_values($costs->sortByDesc('cents')->map(fn (object $c): array => ['name' => $this->rules->kinds[(string) $c->kind] ?? (string) $c->kind, 'value' => (int) $c->cents])->all()),
            'shares' => $shares, 'doctors' => $doctors, 'left' => $received - $spent - $shares,
        ];
    }

    /** @return array{month: string, title: string, months: list<array{month: string, title: string, closed: bool}>, ended: bool, closed: ?array{by: string, at: string}, sheet: array<string, mixed>, checks: list<array{title: string, text: string, must: bool, path: ?string}>, history: list<array{kind: string, by: string, at: string, words: string}>, mayOpen: bool, mayClose: bool, why: string} */
    public function page(string $month, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $history = ClosedMonth::query()->where('month', $month)->orderByDesc('id')->get();
        $names = StaffMember::query()->whereKey($history->pluck('made_by'))->get()->mapWithKeys(fn (StaffMember $m): array => [$m->id => $m->name]);
        $at = fn (Carbon $t): string => $t->copy()->setTimezone($country->timezone)->format('j M Y, H:i');
        $newest = $history->first();
        $closed = $newest?->kind === 'closed' ? $newest : null;
        $ended = $month < Months::of($country->today()->toDateString());
        $sheet = $closed === null ? $this->sheet($month, $country) : $closed->body['sheet'];
        $sees = $me->may(Ability::SeeShares);

        if (! $sees) {
            $sheet = [...$sheet, 'shares' => null, 'left' => null, 'doctors' => []];
        }

        $checks = $closed === null && $ended ? $this->checks($month, $centre, $country) : [];
        $must = array_filter($checks, fn (array $c): bool => $c['must']) !== [];

        return [
            'month' => $month, 'title' => self::title($month), 'months' => $this->choices($country), 'ended' => $ended, 'closed' => $closed === null ? null : ['by' => $names[$closed->made_by] ?? '', 'at' => $at($closed->created_at)],
            'sheet' => $sheet, 'checks' => $checks,
            'history' => array_values($history->map(fn (ClosedMonth $h): array => ['kind' => $h->kind, 'by' => $names[$h->made_by] ?? '', 'at' => $at($h->created_at), 'words' => (string) ($h->body['words'] ?? '')])->all()),
            'mayOpen' => $closed !== null && $me->may(Ability::OpenMonths), 'mayClose' => $closed === null && $ended && ! $must && $sees,
            'why' => match (true) {
                $closed !== null => '', ! $ended => 'The month goes on. You can close it from the first day of the next one.', ! $sees => 'The owner or finance closes the month.', $must => 'First finish what is marked with "First".', default => '',
            },
        ];
    }

    public function close(string $month, Centre $centre, StaffMember $by): void
    {
        $this->alone();
        $country = Country::of($centre->country);
        $page = $this->page($month, $centre, $by);
        $page['closed'] === null || throw new Refusal('This month is closed already.');
        $page['mayClose'] || throw new Refusal($page['why']);
        ClosedMonth::create(['month' => $month, 'kind' => 'closed', 'body' => ['sheet' => $page['sheet']], 'made_by' => $by->id]);
        $this->log->centre($by, 'month.closed', ['month' => self::title($month), 'amount' => Money::text(max(0, (int) $page['sheet']['received']), $country->sign)]);
    }

    public function open(string $month, string $why, StaffMember $by): void
    {
        $this->alone();
        $this->isClosed($month) || throw new Refusal('This month is open already.');
        ClosedMonth::create(['month' => $month, 'kind' => 'opened', 'body' => ['words' => $why], 'made_by' => $by->id]);
        $this->log->centre($by, 'month.opened', ['month' => self::title($month), 'why' => $why]);
    }

    /** @return list<list<string>> Line by line for the accountant. Without names of patients. */
    public function table(string $month, Centre $centre): array
    {
        $country = Country::of($centre->country);
        $days = [$month, self::end($month)];
        $rows = [[$centre->name, self::title($month), $this->isClosed($month) ? 'Closed' : 'Not closed: numbers can still change'], ['Amounts in', $country->currency], [], ['Kind', 'Day', 'Number', 'What', 'Way or payer', 'Amount with VAT', 'VAT in it']];

        foreach (Bill::query()->toBase()->whereBetween('day', $days)->orderBy('number')->get(['number', 'day', 'corrects_id', 'payer', 'total_cents', 'vat_cents']) as $b) {
            $rows[] = [$b->corrects_id === null ? 'Bill' : 'Credit note', (string) $b->day, (string) $b->number, '', $b->payer === 'medical_aid' ? 'Medical aid' : 'Patient', Table::money((int) $b->total_cents), Table::money((int) $b->vat_cents)];
        }

        foreach (DB::table('payments as p')->join('bills as b', 'b.id', '=', 'p.bill_id')->whereBetween('p.day', $days)->orderBy('p.number')->get(['p.number', 'p.day', 'p.way', 'p.amount_cents', 'b.number as bill']) as $p) {
            $rows[] = [$p->amount_cents < 0 ? 'Money back' : 'Payment', (string) $p->day, (string) $p->number, "For bill {$p->bill}", PayWay::from((string) $p->way)->label(), Table::money((int) $p->amount_cents), ''];
        }

        foreach (CentreCost::query()->whereNull('ended')->whereNotNull('approved_by')->whereBetween('day', $days)->orderBy('day')->orderBy('id')->get() as $c) {
            $rows[] = ['Cost', $c->day, '', ($this->rules->kinds[$c->kind] ?? $c->kind).': '.implode(', ', array_filter([$c->about['name'], $c->about['from']])), $c->paid_on === null ? 'Not paid yet' : "Paid {$c->paid_on}", Table::money(-$c->cents), Table::money(-$c->vat_cents)];
        }

        foreach ($this->doctors($month, $country) as $d) {
            $rows[] = ['Share of a doctor', $days[1], '', $d['name'], '', Table::money(-$d['value']), ''];
        }

        return $rows;
    }

    /** @return list<array{name: string, value: int}> The statement when there is one, else as it is now */
    private function doctors(string $month, Country $country): array
    {
        $sent = DoctorStatement::newest()->where('month', $month)->get()->keyBy('staff_member_id');
        $names = StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [$m->id => $m->name]);
        $rows = [];

        foreach ($this->shares->people() as $id) {
            $total = $sent->get($id)?->total() ?? $this->shares->month($id, $month, $country)['total'];
            $total === 0 || $rows[] = ['name' => $names[$id] ?? '', 'value' => $total];
        }

        usort($rows, fn (array $a, array $b): int => $b['value'] <=> $a['value']);

        return $rows;
    }

    /** @return list<array{title: string, text: string, must: bool, path: ?string}> What is still open. "Must" has to be finished first */
    private function checks(string $month, Centre $centre, Country $country): array
    {
        $days = [$month, self::end($month)];
        $list = [];
        $say = function (int $n, string $one, string $many, string $text, bool $must, ?string $path) use (&$list): void {
            $n === 0 || $list[] = ['title' => $n === 1 ? $one : sprintf($many, $n), 'text' => $text, 'must' => $must, 'path' => $path];
        };
        $say(Drawer::query()->where('state', '<>', 'agreed')->whereRaw('(opened_at at time zone ?)::date <= ?', [$country->timezone, $days[1]])->count(), 'A cash drawer is not finished', '%d cash drawers are not finished', 'Count them, and say yes to the difference.', true, '/centre/cash');
        $say(CentreCost::query()->whereNull('ended')->whereNull('approved_by')->whereBetween('day', $days)->count(), 'A cost waits for a yes', '%d costs wait for a yes', 'Say yes or no. Without a yes it does not count.', true, "/centre/finance/costs?month={$month}");

        $sent = DoctorStatement::newest()->where('month', $month)->get()->keyBy('staff_member_id');
        [$missing, $asks, $quiet] = [0, 0, 0];

        foreach ($this->shares->people() as $id) {
            $state = $sent->get($id)?->state;
            $now = $state === null ? $this->shares->month($id, $month, $country) : null;
            $missing += $now !== null && ($now['lines'] !== [] || $now['total'] !== 0) ? 1 : 0;
            $asks += $state === 'asked' ? 1 : 0;
            $quiet += $state === 'sent' ? 1 : 0;
        }

        $path = "/centre/finance/doctors?month={$month}";
        $say($missing, 'A doctor has no statement yet', '%d doctors have no statement yet', 'After closing it cannot be made any more.', true, $path);
        $say($asks, 'A doctor asks about the statement', '%d doctors ask about their statement', 'Answer, and send a new one when something changed.', true, $path);
        $say($quiet, 'A doctor has not answered', '%d doctors have not answered', 'You can close. A change goes into the next month.', false, $path);

        $files = BankFile::query()->where('from_on', '<=', $days[1])->where('to_on', '>=', $days[0])->exists();
        $files || $say(1, 'No file of the bank for this month', '', 'You can close. But nobody compared the bank with your payments.', false, '/centre/finance/bank');
        $say(BankLine::query()->whereBetween('day', $days)->whereNotIn('id', BankMatch::query()->whereNull('undone_at')->select('line_id'))->count(), 'A line of the bank has no match', '%d lines of the bank have no match', 'Look at them. A payment that nobody wrote down can hide there.', false, '/centre/finance/bank');
        $say(SafeMove::query()->where('kind', 'bank')->whereBetween('day', $days)->whereDoesntHave('check')->whereNotIn('id', SafeMove::query()->whereNotNull('undoes_id')->select('undoes_id'))->count(), 'A deposit was not seen at the bank', '%d deposits were not seen at the bank', 'Somebody has to find them on the statement.', false, '/centre/safe');
        $say($this->storeOrders($centre)->whereRaw('(received_at at time zone ?)::date between ? and ?', [$country->timezone, ...$days])->count(), 'An order from the store is not in the costs', '%d orders from the store are not in the costs', 'Put them in with one tap.', false, "/centre/finance/costs?month={$month}");

        return $list;
    }

    /** @return Builder<Order> Goods that came and are not in the costs yet */
    public function storeOrders(Centre $centre): Builder
    {
        return Order::ofCentre($centre->id)->where('stage', 'received')->whereNotNull('received_at')->whereNotIn('id', CentreCost::query()->whereNotNull('order_id')->select('order_id'));
    }
}
