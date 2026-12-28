<?php

declare(strict_types=1);

namespace App\Shop;

use App\Access\RoleBook;
use App\Buying\Order;
use App\Country\Country;
use App\Packages\Invoice;
use App\Packages\VendorInvoices;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** The pages of a vendor. */
final readonly class VendorReport
{
    private const int DAYS = 14;

    public function __construct(private Catalogue $catalogue, private Products $products, private StoreRules $rules, private VendorLog $log, private RoleBook $roles, private VendorMoney $money, private Updates $updates) {}

    /** @return array<string, mixed> */
    public function frame(VendorMember $me): array
    {
        $v = $me->vendor;

        return ['new' => $this->news($v, $me), 'shop' => ['id' => $v->id, 'name' => $v->name, 'stage' => $v->stage, 'reason' => $v->reason], 'me' => ['id' => $me->id, 'name' => $me->name, 'role' => $this->roles->title($me->role), 'key' => $me->role, 'admin' => $me->isAdmin(), 'branch' => $me->branch === null ? null : ['id' => $me->branch->id, 'name' => $me->branch->name]]];
    }

    /** @return list<string> Who has an invoice keeps the page for it, also when the function goes back */
    private function news(Vendor $v, VendorMember $me): array
    {
        $new = $this->updates->of($v);

        return $me->isAdmin() && ! in_array(VendorInvoices::UPDATE, $new, true) && Invoice::query()->where('vendor_id', $v->id)->exists() ? [...$new, VendorInvoices::UPDATE] : $new;
    }

    /** @return array<string, mixed> */
    public function home(Vendor $v): array
    {
        $first = Carbon::today(Country::zone())->subDays(self::DAYS - 1);
        $mine = $v->products()->select('id');
        $days = DB::table('product_views')->whereIn('product_id', clone $mine)->where('day', '>=', $first->toDateString())->selectRaw('day, sum(views) as n')->groupBy('day')->pluck('n', 'day');
        $month = DB::table('product_views')->whereIn('product_id', clone $mine)->where('day', '>', Carbon::today(Country::zone())->subDays(30)->toDateString())->selectRaw('product_id, sum(views) as n')->groupBy('product_id')->orderByDesc('n')->orderBy('product_id')->get();
        $names = $v->products()->pluck('name', 'id');
        $lines = $this->lines($v);
        $dates = array_map(fn (int $i): Carbon => $first->copy()->addDays($i), range(0, self::DAYS - 1));

        return [
            'numbers' => [
                'open' => count(array_filter($lines, fn (array $l): bool => $l['state'] === 'open')), 'waiting' => count(array_filter($lines, fn (array $l): bool => $l['stage'] === 'waiting')), 'all' => count($lines),
                'views' => (int) $month->sum('n'), 'back' => count(array_filter($lines, fn (array $l): bool => $l['stage'] === 'refused')),
            ],
            'steps' => ['company' => true, 'licence' => $v->licences()->where('stage', '<>', 'refused')->exists(), 'product' => $lines !== [], 'sent' => count(array_filter($lines, fn (array $l): bool => $l['stage'] !== 'draft')) > 0, 'answer' => $v->stage === 'active'],
            'days' => ['labels' => array_map(fn (Carbon $d): string => $d->format('j M'), $dates), 'values' => array_map(fn (Carbon $d): int => (int) ($days[$d->toDateString()] ?? 0), $dates)],
            'most' => $month->take(6)->map(fn (object $m): array => ['name' => (string) ($names[$m->product_id] ?? ''), 'value' => (int) $m->n])->values()->all(),
            'canBuy' => $this->money->ways($v) !== [], 'orders' => ['answer' => Order::ofVendor($v->id)->where('stage', 'sent')->count(), 'send' => Order::ofVendor($v->id)->where('stage', 'accepted')->count()],
            'todo' => array_values(array_filter($lines, fn (array $l): bool => $l['stage'] === 'refused' || $l['state'] === 'licence')),
            'licences' => array_values(array_filter($this->licences($v), fn (array $l): bool => $l['state'] === 'soon' || $l['state'] === 'ended')),
            'log' => $this->log->latest($v->id, 8),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function lines(Vendor $v): array
    {
        $open = $this->catalogue->open()->where('vendor_id', $v->id)->pluck('id')->flip();

        return array_values($v->products()->with('vendor')->orderByDesc('updated_at')->orderBy('id')->limit(500)->get()->map(fn (Product $p): array => [
            ...$this->catalogue->line($p), 'number' => $p->number, 'name' => $p->wanted['name'], 'stage' => $p->stage, 'reason' => $p->reason,
            // Why centres do or do not see it.
            'state' => match (true) {
                $open->has($p->id) => 'open', $p->shown === null => 'new', $p->off => 'off', $v->stage !== 'active' => 'closed', default => 'licence',
            },
        ])->all());
    }

    /** @return array<string, mixed> */
    public function product(Product $p): array
    {
        $line = array_column($this->lines($p->vendor), null, 'id')[$p->id] ?? abort(404);

        return [
            ...$line, 'words' => $p->wanted, 'photos' => array_map(fn (string $id): array => ['id' => $id, 'address' => $this->catalogue->address($id)], $p->wanted['photos']), 'needs' => $this->needed($p->vendor, $this->rules->needs($p->wanted['kind'], $p->wanted['radiation'])),
            'views' => (int) DB::table('product_views')->where('product_id', $p->id)->where('day', '>', Carbon::today(Country::zone())->subDays(30)->toDateString())->sum('views'), 'changed' => $p->shown !== null && $p->shown != $p->wanted,
            'seen' => $this->products->mark($p),
        ];
    }

    /**
     * @param  list<string>  $kinds
     * @return list<array{title: string, state: string}>
     */
    public function needed(Vendor $v, array $kinds): array
    {
        $all = $this->licences($v);

        return array_map(function (string $kind) use ($all): array {
            $states = array_column(array_filter($all, fn (array $l): bool => $l['kind'] === $kind), 'state');

            return ['title' => $this->rules->licenceTitle($kind), 'state' => array_intersect($states, ['good', 'soon']) !== [] ? 'good' : (in_array('waiting', $states, true) ? 'waiting' : 'missing')];
        }, $kinds);
    }

    /** @return list<array{id: string, kind: string, title: string, number: string, ends: string, left: int, state: string, reason: ?string}> */
    public function licences(Vendor $v): array
    {
        $today = Carbon::today(Country::zone())->toDateString();
        $all = $v->licences()->orderByDesc('ends_on')->orderByDesc('id')->get();

        return array_values($all->map(function (Licence $l) use ($today, $all): array {
            $left = (int) Carbon::parse($today)->diffInDays(Carbon::parse($l->ends_on), false);
            $newer = $all->contains(fn (Licence $o): bool => $o->kind === $l->kind && $o->stage === 'approved' && $o->ends_on > $l->ends_on);

            return [
                'id' => $l->id, 'kind' => $l->kind, 'title' => $this->rules->licenceTitle($l->kind), 'number' => $l->number, 'ends' => $l->ends_on, 'left' => $left, 'reason' => $l->reason,
                'state' => match (true) {
                    $l->stage !== 'approved' => $l->stage, $newer => 'old', $left < 0 => 'ended', $left <= max(Licences::REMIND) => 'soon', default => 'good',
                },
            ];
        })->all());
    }

    /** @return array<string, mixed> */
    public function company(Vendor $v): array
    {
        return ['name' => $v->name, 'company' => $v->company, 'company_number' => $v->company_number, 'vat_number' => $v->vat_number ?? '', 'town' => $v->town, 'phone' => $v->phone, 'about' => $v->about, 'return_days' => $v->return_days, 'fixed' => in_array($v->stage, ['active', 'paused'], true)];
    }

    /** @return list<array<string, mixed>> */
    public function team(Vendor $v): array
    {
        return array_values($v->members()->with('branch')->get()->map(fn (VendorMember $m): array => [
            'id' => $m->id, 'name' => $m->name, 'phone' => $m->phone, 'role' => $this->roles->title($m->role), 'key' => $m->role, 'admin' => $m->isAdmin(), 'branch' => $m->branch === null ? null : ['id' => $m->branch->id, 'name' => $m->branch->name], 'status' => $m->status === 'invited' && ! $m->mayEnter() ? 'late' : $m->status,
        ])->all());
    }
}
