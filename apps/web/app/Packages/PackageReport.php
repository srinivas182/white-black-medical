<?php

declare(strict_types=1);

namespace App\Packages;

use App\Access\RoleBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Shop\Vendor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Packages and invoices in the shape that screens need, for HQ and for the centre. */
final readonly class PackageReport
{
    public function __construct(private Overdue $overdue, private PriceBook $prices, private RoleBook $book, private Invoices $invoices, private HqMoney $money, private VendorPlan $plan, private VendorInvoices $vendors) {}

    /**
     * What HQ sells.
     *
     * @return array<string, mixed>
     */
    public function shop(Country $country): array
    {
        $today = $country->today()->toDateString();
        $perPackage = Centre::query()->whereNull('practice_of')->whereNotIn('status', ['trying', 'retired'])->toBase()->selectRaw('package, count(*) as n')->groupBy('package')->pluck('n', 'package');
        $perAddon = DB::table('centre_addons')->where(fn ($q) => $q->whereNull('until_day')->orWhere('until_day', '>=', $today))->selectRaw('module, count(*) as n')->groupBy('module')->pluck('n', 'module');
        $price = fn (string $item): array => [...$this->prices->price($item, $today), 'next' => $this->prices->next($item, $today), 'item' => $item, 'earliest' => $this->prices->earliest($item, $country->today())->toDateString()];

        return [
            'packages' => array_map(fn (array $p): array => ['key' => $p['key'], 'title' => $p['title'], 'per' => $p['per'], 'price' => $price("package:{$p['key']}"), 'modules' => $this->prices->modulesOf($p['key']), 'centres' => (int) ($perPackage[$p['key']] ?? 0)], $this->book->packages()),
            'vendors' => array_values(array_map(fn (array $i): array => ['key' => $i['key'], 'title' => $i['title'], 'what' => $i['what'], 'per' => $i['unit'], 'price' => $price("vendor:{$i['key']}")], $this->plan->items)), 'shops' => Vendor::query()->where('stage', 'active')->count(),
            'modules' => array_map(fn (array $m): array => ['key' => $m['key'], 'title' => $m['title'], 'what' => $m['what'], 'built' => $m['built'], 'always' => $m['always'], 'price' => $m['built'] && ! $m['always'] ? $price("module:{$m['key']}") : null, 'centres' => (int) ($perAddon[$m['key']] ?? 0)], $this->book->modules()),
        ];
    }

    /**
     * What one centre has and could have.
     *
     * @return array<string, mixed>
     */
    public function ofCentre(Centre $centre, ?StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $next = $today->copy()->startOfMonth()->addMonth();
        $inside = $this->prices->modulesOf($centre->package);
        $rows = DB::table('centre_addons')->where('for_centre_id', $centre->id)->where(fn ($q) => $q->whereNull('until_day')->orWhere('until_day', '>=', $today->toDateString()))->get()->keyBy('module');
        $wishes = $me === null ? collect() : DB::table('addon_wishes')->where('centre_id', $centre->id)->pluck('asked_by', 'module');
        $account = DB::table('centre_accounts')->where('for_centre_id', $centre->id)->first();
        $closed = $this->overdue->isClosed($centre);
        $sum = $this->invoices->sum($centre, $next->toDateString());

        return [
            'package' => ['key' => $centre->package, 'title' => $this->book->packageTitle($centre->package), 'per' => $this->book->package($centre->package)['per']],
            'modules' => array_map(function (array $m) use ($inside, $rows, $wishes, $today, $closed): array {
                $row = $rows->get($m['key']);

                return [
                    'key' => $m['key'], 'title' => $m['title'], 'what' => $m['what'],
                    'state' => match (true) {
                        $m['always'] || in_array($m['key'], $inside, true) => 'inside', ! $m['built'] => 'coming', $row === null => 'closed', $closed => 'paused', $row->until_day !== null => 'ending', default => 'addon'
                    },
                    'until' => $row?->until_day, 'price' => $m['built'] && ! $m['always'] ? $this->prices->price("module:{$m['key']}", $today->toDateString()) : null,
                    'wishedBy' => $wishes->has($m['key']) ? StaffMember::query()->whereKey($wishes[$m['key']])->first()?->name : null,
                ];
            }, $this->book->modules()),
            'next' => [...$sum, 'from' => $next->toDateString(), 'billed' => $account?->billed_from !== null && $account->billed_from <= $next->toDateString()],
            'late' => $this->overdue->of($centre),
            'account' => ['billedFrom' => $account?->billed_from, 'beds' => $account?->beds, 'name' => $account->name ?? '', 'address' => $account->address ?? '', 'vat' => $account->vat_number ?? ''],
            'invoices' => Invoice::query()->where('for_centre_id', $centre->id)->whereNull('corrects_id')->with(['payments', 'creditNote'])->orderByDesc('number')->limit(24)->get()->map(fn (Invoice $i): array => $this->line($i, $today->toDateString()))->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function invoices(Country $country, bool $onlyOpen): array
    {
        $today = $country->today();
        $months = array_map(fn (int $i): Carbon => $today->copy()->startOfMonth()->subMonths(5 - $i), range(0, 5));
        // Paid and then taken back: we owe it, so it stays under "open" however old it is.
        $paid = 'coalesce((select sum(p.amount_cents) from hq_invoice_payments p where p.invoice_id = hq_invoices.id), 0)';
        $shown = Invoice::query()->whereNull('corrects_id')->with(['payments', 'creditNote'])->when($onlyOpen, fn ($q) => $q->whereRaw("total_cents + coalesce((select c.total_cents from hq_invoices c where c.corrects_id = hq_invoices.id), 0) <> {$paid}"))->orderByDesc('number')->limit(50)->get();
        $day = $today->toDateString();
        $names = Centre::query()->whereIn('id', $shown->pluck('for_centre_id')->filter())->pluck('name', 'id')->union(Vendor::query()->whereIn('id', $shown->pluck('vendor_id')->filter())->pluck('name', 'id'));
        $sums = $this->money->months(array_map(fn (Carbon $m): string => $m->toDateString(), $months));
        $company = DB::table('hq_company')->first();

        return [
            'invoices' => $shown->map(fn (Invoice $i): array => [...$this->line($i, $day), 'centre' => $names[$i->for_centre_id ?? $i->vendor_id] ?? '', 'vendor' => $i->vendor_id !== null])->values()->all(),
            'numbers' => [...$this->money->numbers($country), 'billing' => DB::table('centre_accounts')->whereNotNull('billed_from')->count(), 'shops' => DB::table('vendor_terms')->whereNotNull('billed_from')->count()],
            // Open shops: who pays, and from when. Who does not pay yet stands first.
            'shops' => array_values(DB::table('vendors as v')->leftJoin('vendor_terms as t', 't.vendor_id', '=', 'v.id')->where('v.stage', 'active')->orderByRaw('t.billed_from is not null')->orderBy('v.name')->limit(100)->get(['v.id', 'v.name', 'v.town', 't.billed_from'])->all()),
            'months' => ['labels' => array_map(fn (Carbon $m): string => $m->format('M'), $months), ...$sums],
            'company' => $company === null ? null : ['name' => $company->name, 'address' => $company->address, 'vat' => $company->vat_number ?? '', 'bank' => $company->bank_details],
        ];
    }

    /** @return array<string, mixed> What one vendor pays, for HQ and for the vendor */
    public function ofVendor(Vendor $vendor): array
    {
        $country = Country::of($vendor->country);
        $today = $country->today();
        $terms = DB::table('vendor_terms')->where('vendor_id', $vendor->id)->first();
        $next = $today->copy()->startOfMonth()->addMonth();
        $from = $terms?->billed_from;

        return [
            'next' => [...$this->vendors->sum($vendor, $next->toDateString()), 'from' => $next->toDateString(), 'billed' => $from !== null && $from <= $next->toDateString()],
            'account' => ['billedFrom' => $from, 'name' => $vendor->company, 'address' => $terms->address ?? '', 'vat' => $vendor->vat_number ?? ''],
            'prices' => array_values(array_map(fn (array $i): array => ['title' => $i['title'], 'what' => $i['what'], 'unit' => $i['unit'], ...$this->prices->price("vendor:{$i['key']}", $today->toDateString()), 'next' => $this->prices->next("vendor:{$i['key']}", $today->toDateString())], $this->plan->items)),
            'invoices' => Invoice::query()->where('vendor_id', $vendor->id)->whereNull('corrects_id')->with(['payments', 'creditNote'])->orderByDesc('number')->limit(24)->get()->map(fn (Invoice $i): array => $this->line($i, $today->toDateString()))->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function invoice(Invoice $i, string $today): array
    {
        $undone = $i->payments->pluck('undoes_id')->filter()->all();
        $corrects = $i->corrects_id === null ? null : Invoice::query()->findOrFail($i->corrects_id);

        return [...$this->line($i, $today), 'vat' => $i->vat_cents, 'details' => [...$i->details, 'vatRate' => $i->details['vatRate'] / 100],
            'payments' => $i->payments->map(fn (InvoicePayment $p): array => ['id' => $p->id, 'amount' => $p->amount_cents, 'day' => $p->day, 'note' => $p->note, 'by' => $p->written_by, 'undoes' => $p->undoes_id !== null, 'undone' => in_array($p->id, $undone, true)])->all(),
            'creditNote' => $i->creditNote === null ? null : ['id' => $i->creditNote->id, 'number' => $i->creditNote->number, 'reason' => $i->creditNote->details['reason'] ?? ''],
            'corrects' => $corrects === null ? null : ['id' => $corrects->id, 'number' => $corrects->number]];
    }

    /** @return array<string, mixed> */
    private function line(Invoice $i, string $today): array
    {
        return ['id' => $i->id, 'number' => $i->number, 'month' => Carbon::parse($i->month)->format('F Y'), 'day' => $i->day, 'due' => $i->due_day, 'total' => $i->total_cents, 'open' => $i->open(), 'state' => $i->state($today)];
    }
}
