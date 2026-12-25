<?php

declare(strict_types=1);

namespace App\Shop;

use App\Country\Country;
use App\Prices\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** What centres see. Only what HQ approved, of vendors that are open, with licences that are good today. */
final readonly class Catalogue
{
    private const int PAGE = 24;

    public function __construct(private StoreRules $rules) {}

    /** @return Builder<Product> */
    public function open(): Builder
    {
        $today = now('Africa/Johannesburg')->toDateString();

        return Product::query()->whereNotNull('shown')->where('off', false)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('vendors')->whereColumn('vendors.id', 'products.vendor_id')->where('vendors.stage', 'active')->where('vendors.country', config()->string('platform.country')))
            ->whereRaw("not exists (select 1 from jsonb_array_elements_text(products.needs) n where not exists (select 1 from vendor_licences l where l.vendor_id = products.vendor_id and l.kind = n and l.stage = 'approved' and l.ends_on >= ?))", [$today]);
    }

    /**
     * @param  array{find?: ?string, group?: ?string, vendor?: ?string, here?: bool, sort?: ?string, page?: ?int}  $ask
     * @return array<string, mixed>
     */
    public function page(array $ask): array
    {
        $find = Str::squish($ask['find'] ?? '');
        $sort = $ask['sort'] ?? 'new';
        $page = max(1, $ask['page'] ?? 1);
        $wide = $this->words($this->open(), $find)->when($ask['vendor'] ?? null, fn ($q, string $id) => $q->where('vendor_id', $id))->when($ask['here'] ?? false, fn ($q) => $q->where('stock', 'here'));
        $counts = (clone $wide)->toBase()->selectRaw('"group", count(*) as n')->groupBy('group')->pluck('n', 'group');
        $group = $ask['group'] ?? null;
        $list = $wide->when($group, fn ($q, string $g) => $q->where('group', $g));
        $found = $group === null || $group === '' ? (int) $counts->sum() : (int) ($counts[$group] ?? 0);
        [$by, $way] = match ($sort) {
            'low' => ['price_cents', 'asc'], 'high' => ['price_cents', 'desc'], 'name' => ['name', 'asc'], default => ['approved_at', 'desc'],
        };
        $all = $this->open()->toBase()->selectRaw("count(*) as products, count(distinct vendor_id) as vendors, count(*) filter (where stock = 'here') as here, count(*) filter (where approved_at >= ?) as newest", [now()->subDays(30)])->first();
        $vendor = ($ask['vendor'] ?? null) === null ? null : Vendor::query()->where('stage', 'active')->find($ask['vendor'], ['id', 'name']);

        return [
            'groups' => array_values(array_filter(array_map(fn (string $g): array => ['key' => $g, 'count' => (int) ($counts[$g] ?? 0)], $this->rules->groups()), fn (array $g): bool => $g['count'] > 0)),
            'products' => $list->with('vendor')->orderBy($by, $way)->orderBy('id')->forPage($page, self::PAGE)->get()->map($this->line(...))->values()->all(),
            'found' => $found, 'page' => $page, 'pages' => max(1, (int) ceil($found / self::PAGE)),
            'vendor' => $vendor === null ? null : ['id' => $vendor->id, 'name' => $vendor->name],
            'filters' => ['find' => $find, 'group' => $group ?? '', 'vendor' => $ask['vendor'] ?? '', 'here' => $ask['here'] ?? false, 'sort' => $sort],
            'numbers' => ['products' => (int) ($all->products ?? 0), 'vendors' => (int) ($all->vendors ?? 0), 'here' => (int) ($all->here ?? 0), 'newest' => (int) ($all->newest ?? 0)],
        ];
    }

    /**
     * Up to three products next to each other, in the order that was asked for.
     *
     * @param  list<string>  $ids
     * @return list<array<string, mixed>>
     */
    public function compare(array $ids): array
    {
        $found = $this->open()->with('vendor')->whereKey(array_slice($ids, 0, 3))->get()->keyBy('id');

        return array_values(array_map(fn (string $id): array => $this->full($found[$id], $found[$id]->shown ?? []), array_filter($ids, fn (string $id): bool => $found->has($id))));
    }

    /**
     * For each thing on a list: the best three that somebody can buy. In stock comes first, then the price.
     *
     * @param  list<array{title: string, find: list<string>, group: ?string}>  $items
     * @return list<array{title: string, products: list<array<string, mixed>>}>
     */
    public function forNeed(array $items): array
    {
        return array_map(fn (array $item): array => ['title' => $item['title'], 'products' => array_values($this->open()->with('vendor')->when($item['group'], fn ($q, string $g) => $q->where('group', $g))
            ->where(function ($any) use ($item): void {
                foreach ($item['find'] as $words) {
                    $any->orWhere(fn ($q) => $this->words($q, $words, "name || ' ' || coalesce(shown->>'words', '')"));
                }
            })->orderByRaw("stock = 'here' desc")->orderBy('price_cents')->orderBy('id')->limit(3)->get()->map($this->line(...))->all())], $items);
    }

    /** @return array<string, mixed> */
    public function product(string $id): array
    {
        $p = $this->open()->with('vendor')->findOrFail($id);
        // Who looked is not kept, only how often.
        DB::table('product_views')->upsert(['product_id' => $p->id, 'day' => now('Africa/Johannesburg')->toDateString(), 'views' => 1], ['product_id', 'day'], ['views' => DB::raw('product_views.views + 1')]);

        return [...$this->full($p, $p->shown ?? abort(404)), 'similar' => $this->open()->with('vendor')->where('group', $p->group)->whereKeyNot($p->id)->orderByRaw('abs(price_cents - ?)', [$p->price_cents])->orderBy('id')->limit(4)->get()->map($this->line(...))->values()->all()];
    }

    /**
     * A product as a centre sees it. HQ and the vendor use it to look at a face that is not open yet.
     *
     * @param  array<string, mixed>  $face
     * @return array<string, mixed>
     */
    public function full(Product $p, array $face): array
    {
        $v = $p->vendor;
        $country = Country::of($v->country);
        $licences = Licence::query()->where(['vendor_id' => $v->id, 'stage' => 'approved'])->whereIn('kind', $this->rules->needs($face['kind'], $face['radiation']))->where('ends_on', '>=', $country->today()->toDateString())->orderByDesc('ends_on')->get()->unique('kind');

        return [
            ...$this->face($p, $face),
            'number' => $p->number, 'code' => $face['code'], 'about' => $face['about'], 'photos' => array_map($this->address(...), $face['photos']), 'facts' => $face['facts'],
            'sterile' => $face['sterile'], 'setup' => $face['setup'], 'warranty' => $face['warranty'], 'vat' => $v->vat_number === null ? null : Money::vatInside($p->price_cents, $country->vatRateOn($country->today()->toDateString())),
            'kind' => $this->rules->kindTitle($face['kind']), 'licences' => $licences->map(fn (Licence $l): array => ['title' => $this->rules->licenceTitle($l->kind), 'number' => $l->number, 'ends' => $l->ends_on])->values()->all(),
            'checked' => $p->approved_at?->copy()->setTimezone($country->timezone)->toDateString() ?? '', 'returnDays' => $v->return_days, 'about_vendor' => $v->about, 'town' => $v->town, 'similar' => [],
        ];
    }

    /** @return array<string, mixed> */
    public function line(Product $p): array
    {
        return $this->face($p, $p->shown ?? $p->wanted);
    }

    public function address(string $photo): string
    {
        return "/shop/photos/{$photo}.jpg";
    }

    /**
     * @param  array<string, mixed>  $face
     * @return array<string, mixed>
     */
    private function face(Product $p, array $face): array
    {
        return ['id' => $p->id, 'name' => $face['name'], 'brand' => $face['brand'], 'unit' => $face['unit'], 'group' => $face['group'], 'price' => $p->price_cents, 'photo' => isset($face['photos'][0]) ? $this->address($face['photos'][0]) : null, 'vendor' => ['id' => $p->vendor->id, 'name' => $p->vendor->name], 'stock' => $p->stock, 'days' => $p->days];
    }

    /**
     * Every typed word has to start a word of the product: "glov nit" finds nitrile gloves.
     *
     * @param  Builder<Product>  $q
     * @param  literal-string  $in  The whole search text knows the group too, so "blood pressure" finds a thermometer. A list for a job looks only at the product.
     * @return Builder<Product>
     */
    private function words(Builder $q, string $find, string $in = 'search'): Builder
    {
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower(mb_substr($find, 0, 80)), $words);

        return $words[0] === [] ? $q : $q->whereRaw("to_tsvector('simple', {$in}) @@ to_tsquery('simple', ?)", [implode(' & ', array_map(fn (string $w): string => "{$w}:*", $words[0]))]);
    }
}
