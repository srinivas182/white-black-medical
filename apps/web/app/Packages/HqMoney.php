<?php

declare(strict_types=1);

namespace App\Packages;

use App\Country\Country;
use App\Files\Table;
use App\Finance\MoneyCheck;
use App\Updates\Updates;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use stdClass;

/** The money of HQ: only packages and add-ons. Is every invoice made, right and paid? It reads, and changes nothing. */
final readonly class HqMoney
{
    private const int SHOWN = 30;

    private const int TWICE_DAYS = 10;

    /** What an invoice still is, after its credit note and its payments. */
    private const string OPEN = 'i.total_cents + coalesce((select c.total_cents from hq_invoices c where c.corrects_id = i.id), 0) - coalesce((select sum(p.amount_cents) from hq_invoice_payments p where p.invoice_id = i.id), 0)';

    /** Who an invoice is for: a centre or a vendor. */
    private const string WHO = '(select id, name from centres union all select id, name from vendors) c';

    public function __construct(private Updates $updates) {}

    /** It belongs to HQ and to no centre, so it works as soon as the first centres have it. */
    public function on(): bool
    {
        return $this->updates->out()->has(MoneyCheck::UPDATE) || $this->updates->rows()->get(MoneyCheck::UPDATE)?->state === 'done';
    }

    /**
     * All invoices, not only the ones on the screen.
     *
     * @return array{billed: int, count: int, open: int, late: int, lateCount: int, owed: int}
     */
    public function numbers(Country $country): array
    {
        $today = $country->today();
        $row = DB::selectOne('select coalesce(sum(total_cents) filter (where live and month = ?), 0) as billed, count(*) filter (where live and month = ?) as n, coalesce(sum(open) filter (where live and open > 0), 0) as open,
            coalesce(sum(open) filter (where live and open > 0 and due_day < ?), 0) as late, count(*) filter (where live and open > 0 and due_day < ?) as late_n, coalesce(-sum(open) filter (where open < 0), 0) as owed
            from (select i.*, not exists (select 1 from hq_invoices c where c.corrects_id = i.id) as live, '.self::OPEN.' as open from hq_invoices i where i.corrects_id is null) x', [$first = $today->copy()->startOfMonth()->toDateString(), $first, $today->toDateString(), $today->toDateString()]);

        return ['billed' => (int) $row->billed, 'count' => (int) $row->n, 'open' => (int) $row->open, 'late' => (int) $row->late, 'lateCount' => (int) $row->late_n, 'owed' => (int) $row->owed];
    }

    /**
     * @param  non-empty-list<string>  $months  First days
     * @return array{billed: list<int>, paid: list<int>} Per month of the invoice
     */
    public function months(array $months): array
    {
        $rows = collect(DB::select('select month, sum(total_cents) as billed, sum(total_cents - open) as paid from (select i.*, '.self::OPEN.' as open from hq_invoices i where i.corrects_id is null and i.month >= ? and not exists (select 1 from hq_invoices c where c.corrects_id = i.id)) x group by month', [min($months)]))->keyBy('month');

        return ['billed' => array_map(fn (string $m): int => (int) ($rows->get($m)->billed ?? 0), $months), 'paid' => array_map(fn (string $m): int => (int) ($rows->get($m)->paid ?? 0), $months)];
    }

    /** @return array<string, mixed> */
    public function page(Country $country): array
    {
        $today = $country->today();
        $parts = [$this->notBilled($today), $this->giveBack(), $this->twice(), $this->late($today), $this->sums()];
        $numbers = $this->numbers($country);
        $ages = $this->ages($today);

        return ['parts' => $parts, 'open' => (int) array_sum(array_column($parts, 'count')), 'numbers' => $numbers, 'ages' => $ages, 'months' => $this->tax($today), 'day' => $today->toDateString()];
    }

    /** @return list<list<string>> */
    public function table(Country $country): array
    {
        $from = $country->today()->startOfMonth()->subMonthsNoOverflow(11)->toDateString();
        $names = DB::table(DB::raw(self::WHO))->pluck('name', 'id');
        $rows = [['Invoices of HQ', "From {$from}", "Amounts in {$country->currency}"], [], ['Kind', 'Day', 'Number', 'Centre or vendor', 'Amount with VAT', 'VAT in it']];

        foreach (Invoice::query()->toBase()->where('day', '>=', $from)->orderBy('number')->get(['number', 'day', 'corrects_id', 'for_centre_id', 'vendor_id', 'total_cents', 'vat_cents']) as $i) {
            $rows[] = [$i->corrects_id === null ? 'Invoice' : 'Credit note', (string) $i->day, (string) $i->number, (string) ($names[$i->for_centre_id ?? $i->vendor_id] ?? ''), Table::money((int) $i->total_cents), Table::money((int) $i->vat_cents)];
        }

        foreach (DB::table('hq_invoice_payments as p')->join('hq_invoices as i', 'i.id', '=', 'p.invoice_id')->where('p.day', '>=', $from)->orderBy('p.day')->orderBy('p.created_at')->get(['p.day', 'p.amount_cents', 'i.number', 'i.for_centre_id', 'i.vendor_id']) as $p) {
            $rows[] = [$p->amount_cents < 0 ? 'Money back' : 'Payment', (string) $p->day, (string) $p->number, (string) ($names[$p->for_centre_id ?? $p->vendor_id] ?? ''), Table::money((int) $p->amount_cents), ''];
        }

        return $rows;
    }

    /**
     * Invoices and credit notes by their own day, as the tax office wants it. Payments by the day they came.
     *
     * @return list<array{month: string, title: string, billed: int, credited: int, vat: int, paid: int}> The newest first
     */
    private function tax(Carbon $today): array
    {
        $first = $today->copy()->startOfMonth()->subMonthsNoOverflow(11);
        $made = Invoice::query()->toBase()->where('day', '>=', $first->toDateString())->selectRaw("to_char(day, 'YYYY-MM-01') as month, coalesce(sum(total_cents) filter (where corrects_id is null), 0) as billed, coalesce(-sum(total_cents) filter (where corrects_id is not null), 0) as credited, sum(vat_cents) as vat")->groupByRaw('1')->get()->keyBy('month');
        $paid = InvoicePayment::query()->toBase()->where('day', '>=', $first->toDateString())->selectRaw("to_char(day, 'YYYY-MM-01') as month, sum(amount_cents) as cents")->groupBy('month')->pluck('cents', 'month');

        return array_map(function (int $ago) use ($today, $made, $paid): array {
            $m = $today->copy()->startOfMonth()->subMonthsNoOverflow($ago);
            $key = $m->toDateString();
            $row = $made->get($key);

            return ['month' => $key, 'title' => $m->format('M Y'), 'billed' => (int) ($row->billed ?? 0), 'credited' => (int) ($row->credited ?? 0), 'vat' => (int) ($row->vat ?? 0), 'paid' => (int) ($paid[$key] ?? 0)];
        }, range(0, 11));
    }

    /** @return list<array{name: string, value: int}> */
    private function ages(Carbon $today): array
    {
        $day = $today->toDateString();
        $row = DB::selectOne('select coalesce(sum(open) filter (where late <= 0), 0) as a, coalesce(sum(open) filter (where late between 1 and 30), 0) as b, coalesce(sum(open) filter (where late between 31 and 60), 0) as c, coalesce(sum(open) filter (where late > 60), 0) as d
            from (select ?::date - i.due_day as late, '.self::OPEN.' as open from hq_invoices i where i.corrects_id is null) x where open > 0', [$day]);

        return [['name' => 'Not late yet', 'value' => (int) $row->a], ['name' => '1 to 30 days late', 'value' => (int) $row->b], ['name' => '31 to 60 days late', 'value' => (int) $row->c], ['name' => 'More than 60 days late', 'value' => (int) $row->d]];
    }

    /** @return array<string, mixed> */
    private function notBilled(Carbon $today): array
    {
        $first = $today->copy()->startOfMonth()->toDateString();
        $rows = DB::select("select c.id, c.name from centre_accounts a join centres c on c.id = a.for_centre_id where c.status = 'active' and c.practice_of is null and a.billed_from <= ? and not exists (select 1 from hq_invoices i where i.for_centre_id = c.id and i.month = ? and i.corrects_id is null and not exists (select 1 from hq_invoices n where n.corrects_id = i.id)) order by c.name", [$first, $first]);
        $vendors = DB::select("select v.id, v.name from vendor_terms t join vendors v on v.id = t.vendor_id where v.stage = 'active' and t.billed_from <= ? and v.decided_at < ? and not exists (select 1 from hq_invoices i where i.vendor_id = v.id and i.month = ? and i.corrects_id is null and not exists (select 1 from hq_invoices n where n.corrects_id = i.id)) order by v.name", [$first, $today->copy()->startOfMonth()->utc(), $first]);

        return $this->part('billed', 'Invoices of this month', 'Every centre and every vendor that pays has one', [...$this->each($rows, fn (stdClass $c): array => $this->row($c->id, (string) $c->name, 'No invoice for '.$today->format('F').'.', 0, 'Tap "Make invoices now". Is something missing, such as the beds? It says so.', "/hq/centres/{$c->id}")), ...$this->each($vendors, fn (stdClass $v): array => $this->row($v->id, (string) $v->name, 'No invoice for '.$today->format('F').'.', 0, 'Tap "Make invoices now".', "/hq/invoices/vendors/{$v->id}"))]);
    }

    /** @return array<string, mixed> */
    private function giveBack(): array
    {
        $rows = DB::select('select x.id, x.number, x.open, c.name from (select i.id, i.number, i.for_centre_id, i.vendor_id, '.self::OPEN.' as open from hq_invoices i where i.corrects_id is null) x join '.self::WHO.' on c.id = coalesce(x.for_centre_id, x.vendor_id) where x.open < 0 order by x.number');

        return $this->part('back', 'Money to give back', 'Paid more than the invoice, or paid and then taken back', $this->each($rows, fn (stdClass $i): array => $this->row($i->id, "{$i->name}, invoice {$i->number}", 'We hold money that is not ours.', (int) $i->open, 'Send it back at the bank, then write it down on the invoice.', "/hq/invoices/{$i->id}")));
    }

    /** @return array<string, mixed> */
    private function twice(): array
    {
        $rows = DB::select('select p.id, p.amount_cents, p.day, p.written_by, i.id as invoice, i.number, c.name from hq_invoice_payments p join hq_invoices i on i.id = p.invoice_id join '.self::WHO.' on c.id = coalesce(i.for_centre_id, i.vendor_id)
            where p.amount_cents > 0 and not exists (select 1 from hq_invoice_payments u where u.undoes_id = p.id)
            and exists (select 1 from hq_invoice_payments o where o.invoice_id = p.invoice_id and o.amount_cents = p.amount_cents and (o.created_at, o.id) < (p.created_at, p.id) and p.day - o.day between -'.self::TWICE_DAYS.' and '.self::TWICE_DAYS.' and not exists (select 1 from hq_invoice_payments u where u.undoes_id = o.id))
            order by p.day desc limit 200');

        return $this->part('twice', 'Written down twice', 'The same amount on the same invoice within '.self::TWICE_DAYS.' days', $this->each($rows, fn (stdClass $p): array => $this->row($p->id, "{$p->name}, invoice {$p->number}", "Written down by {$p->written_by}.", (int) $p->amount_cents, 'Look at our bank statement. Is it there once? Undo one.', "/hq/invoices/{$p->invoice}")));
    }

    /** @return array<string, mixed> */
    private function late(Carbon $today): array
    {
        $rows = DB::select('select x.id, x.number, x.due_day, x.open, c.name from (select i.*, '.self::OPEN.' as open from hq_invoices i where i.corrects_id is null) x join '.self::WHO.' on c.id = coalesce(x.for_centre_id, x.vendor_id) where x.open > 0 and x.due_day < ? order by x.due_day, x.number', [$today->toDateString()]);

        return $this->part('late', 'Late invoices', 'Add-ons of a centre close after a warning. Patient files and shops never do by themselves', $this->each($rows, fn (stdClass $i): array => $this->row($i->id, "{$i->name}, invoice {$i->number}", 'To pay until '.Carbon::parse($i->due_day)->format('j M').'.', (int) $i->open, 'Call them. You can give a centre more time on its page.', "/hq/invoices/{$i->id}")));
    }

    /** @return array<string, mixed> */
    private function sums(): array
    {
        $rows = [];
        $gap = DB::selectOne('select coalesce(max(number) - min(number) + 1 - count(*), 0) as n from hq_invoices');
        (int) $gap->n === 0 || $rows[] = $this->row('numbers', "{$gap->n} invoice numbers are missing", 'The tax office wants numbers without holes.', 0, 'Call the developers. Nobody can delete an invoice here.', null);

        foreach (DB::select('select c.id, c.number from hq_invoices c join hq_invoices i on i.id = c.corrects_id where c.total_cents <> -i.total_cents or c.vat_cents <> -i.vat_cents limit 30') as $n) {
            $rows[] = $this->row($n->id, "Credit note {$n->number} is not the opposite of its invoice", 'It has to be the same amount.', 0, 'Call the developers.', "/hq/invoices/{$n->id}");
        }

        // The lines are locked, so they are opened here. The newest hundred are enough: the older ones cannot change.
        foreach (Invoice::query()->orderByDesc('number')->limit(100)->get() as $i) {
            $lines = array_sum(array_column($i->details['lines'], 'amount'));
            abs($i->total_cents) === $lines || $rows[] = $this->row($i->id, "Invoice {$i->number} is not the sum of its lines", 'A program made this mistake.', $i->total_cents, 'Call the developers.', "/hq/invoices/{$i->id}");
        }

        return $this->part('sums', 'The sums', 'Numbers without holes, lines that add up', $rows);
    }

    /** @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed> */
    private function part(string $key, string $title, string $what, array $rows): array
    {
        return ['key' => $key, 'title' => $title, 'what' => $what, 'count' => count($rows), 'cents' => (int) array_sum(array_column($rows, 'cents')), 'rows' => array_slice($rows, 0, self::SHOWN)];
    }

    /**
     * @param  array<array-key, stdClass>  $rows
     * @param  Closure(stdClass): array<string, mixed>  $make
     * @return list<array<string, mixed>>
     */
    private function each(array $rows, Closure $make): array
    {
        return array_values(array_map($make, $rows));
    }

    /** @return array{id: string, title: string, text: string, cents: int, next: string, path: ?string} */
    private function row(string $id, string $title, string $text, int $cents, string $next, ?string $path): array
    {
        return ['id' => $id, 'title' => $title, 'text' => $text, 'cents' => $cents, 'next' => $next, 'path' => $path];
    }
}
