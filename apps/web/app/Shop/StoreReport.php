<?php

declare(strict_types=1);

namespace App\Shop;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** The store as HQ sees it. */
final readonly class StoreReport
{
    private const string ZONE = 'Africa/Johannesburg';

    public function __construct(private Catalogue $catalogue, private VendorReport $vendors, private StoreRules $rules, private VendorLog $log, private Products $products) {}

    /** How many things wait for an answer of HQ. */
    public function waiting(): int
    {
        return Vendor::query()->where('stage', 'new')->count() + Licence::query()->where('stage', 'waiting')->count() + $this->waitingProducts()->count();
    }

    /** @return array<string, mixed> */
    public function overview(string $find): array
    {
        $today = Carbon::today(self::ZONE);
        $soon = Licence::query()->with('vendor')->where('stage', 'approved')->where('ends_on', '<=', $today->copy()->addDays(60)->toDateString())->whereHas('vendor', fn ($q) => $q->where('stage', 'active'))
            ->whereRaw("not exists (select 1 from vendor_licences n where n.vendor_id = vendor_licences.vendor_id and n.kind = vendor_licences.kind and n.stage = 'approved' and n.ends_on > vendor_licences.ends_on)")->orderBy('ends_on')->orderBy('id')->limit(50)->get();
        $groups = $this->catalogue->open()->toBase()->selectRaw('"group", count(*) as n')->groupBy('group')->pluck('n', 'group');
        $weeks = array_map(fn (int $back): Carbon => now(self::ZONE)->startOfWeek()->subWeeks($back), range(7, 0));
        $new = Product::query()->where('approved_at', '>=', $weeks[0])->pluck('approved_at');

        return [
            'find' => $find,
            'numbers' => ['vendors' => Vendor::query()->where('stage', 'active')->count(), 'waiting' => $this->waiting(), 'products' => (int) $groups->sum(), 'ending' => $soon->count()],
            'asking' => array_values(Vendor::query()->where('stage', 'new')->oldest()->orderBy('id')->limit(50)->get()->map(fn (Vendor $v): array => [...$this->vendorLine($v), 'checks' => count($v->checks)])->all()),
            'licences' => array_values(Licence::query()->with('vendor')->where('stage', 'waiting')->oldest()->orderBy('id')->limit(50)->get()->map($this->licenceLine(...))->all()),
            'products' => array_values($this->waitingProducts()->with('vendor')->orderBy('sent_at')->orderBy('id')->limit(50)->get()->map(fn (Product $p): array => ['id' => $p->id, 'number' => $p->number, 'name' => $p->wanted['name'], 'photo' => isset($p->wanted['photos'][0]) ? $this->catalogue->address($p->wanted['photos'][0]) : null, 'vendor' => $p->vendor->name, 'group' => $p->wanted['group'], 'change' => $p->shown !== null, 'sent' => $this->day($p->sent_at)])->all()),
            'ending' => array_values($soon->map($this->licenceLine(...))->all()),
            'vendors' => array_values(Vendor::query()->where('stage', '<>', 'new')->when($find !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'ilike', '%'.addcslashes($find, '%_\\').'%')->orWhere('company_number', $find)))->orderBy('name')->orderBy('id')->limit(50)->get()->map(fn (Vendor $v): array => [...$this->vendorLine($v), 'products' => $this->catalogue->open()->where('vendor_id', $v->id)->count()])->all()),
            'groups' => array_map(fn (string $g): array => ['name' => $this->rules->groupTitle($g), 'value' => (int) ($groups[$g] ?? 0)], $this->rules->groups()),
            'weeks' => ['labels' => array_map(fn (Carbon $w): string => $w->format('j M'), $weeks), 'values' => array_map(fn (Carbon $w): int => $new->filter(fn (?Carbon $at): bool => $at !== null && $at->betweenIncluded($w, $w->copy()->endOfWeek()))->count(), $weeks)],
        ];
    }

    /** @return array<string, mixed> */
    public function vendor(Vendor $v): array
    {
        $admin = $v->members()->where('role', VendorMember::ADMIN)->first();

        return [
            ...$this->vendorLine($v), ...$this->vendors->company($v), 'done' => $v->checks, 'reason' => $v->reason, 'person' => $admin === null ? null : ['name' => $admin->name, 'phone' => $admin->phone], 'people' => $v->members()->where('status', 'active')->count(),
            'licences' => array_map(fn (array $l): array => [...$l, 'check' => array_column($this->rules->licences(), 'check', 'key')[$l['kind']] ?? ''], $this->vendors->licences($v)), 'products' => $this->vendors->lines($v),
            'sameName' => Vendor::query()->whereRaw('lower(name) = lower(?)', [$v->name])->whereKeyNot($v->id)->exists(), 'log' => $this->log->latest($v->id),
        ];
    }

    /** @return array<string, mixed> */
    public function product(Product $p): array
    {
        return [
            'id' => $p->id, 'stage' => $p->stage, 'reason' => $p->reason, 'seen' => $this->products->mark($p), 'words' => $p->wanted['words'], 'radiation' => $p->wanted['radiation'], 'vendorStage' => $p->vendor->stage,
            'now' => $this->catalogue->full($p, $p->wanted), 'before' => $p->shown === null || $p->shown == $p->wanted ? null : $this->catalogue->full($p, $p->shown),
            'needs' => $this->vendors->needed($p->vendor, $this->rules->needs($p->wanted['kind'], $p->wanted['radiation'])),
        ];
    }

    /** @return Builder<Product> */
    private function waitingProducts(): Builder
    {
        return Product::query()->where('stage', 'waiting');
    }

    /** @return array{id: string, number: int, name: string, town: string, stage: string, asked: string} */
    private function vendorLine(Vendor $v): array
    {
        return ['id' => $v->id, 'number' => $v->number, 'name' => $v->name, 'town' => $v->town, 'stage' => $v->stage, 'asked' => $this->day($v->created_at)];
    }

    /** @return array<string, mixed> */
    private function licenceLine(Licence $l): array
    {
        return ['id' => $l->id, 'title' => $this->rules->licenceTitle($l->kind), 'number' => $l->number, 'ends' => $l->ends_on, 'left' => (int) Carbon::parse(Carbon::today(self::ZONE)->toDateString())->diffInDays(Carbon::parse($l->ends_on), false), 'vendor' => ['id' => $l->vendor->id, 'name' => $l->vendor->name]];
    }

    private function day(?Carbon $at): string
    {
        return $at?->copy()->setTimezone(self::ZONE)->format('j M Y') ?? '';
    }
}
