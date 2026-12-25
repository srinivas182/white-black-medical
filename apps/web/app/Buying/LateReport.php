<?php

declare(strict_types=1);

namespace App\Buying;

use App\Country\Country;
use App\Shop\Branch;
use App\Shop\StockBook;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Late orders for HQ. Orders that are in time do not stand here. */
final readonly class LateReport
{
    private const int WEEKS = 8;

    public function __construct(private OrderReport $orders, private LateDesk $desk, private StockBook $stock) {}

    public function waiting(): int
    {
        return $this->late()->count();
    }

    /** @return array<string, mixed> */
    public function page(): array
    {
        $country = Country::of(config()->string('platform.country'));
        $late = $this->late()->with(['vendor', 'branch', 'returns', 'offers.vendor'])->withCount('lines')->limit(200)->get()->toBase();
        $weeks = array_map(fn (int $back): Carbon => now($country->timezone)->startOfWeek()->subWeeks($back), range(self::WEEKS - 1, 0));
        $asked = Order::query()->where('created_at', '>=', $weeks[0])->get(['id', 'stage', 'answer_by', 'accepted_at', 'ended_at', 'created_at'])->toBase();
        $done = $asked->filter(fn (Order $o): bool => $o->stage !== 'sent' || $o->answer_by->isPast());
        $inTime = fn (Collection $of): int => $of->filter(fn (Order $o): bool => ($o->accepted_at ?? ($o->stage === 'sent' ? null : $o->ended_at))?->lte($o->answer_by) ?? false)->count();
        $offers = OrderOffer::query()->where('created_at', '>=', now()->subDays(30))->get()->countBy('stage');

        return [
            'orders' => array_values($late->map(function (Order $o): array {
                $offer = $o->offers->first();

                return [...$this->orders->row($o, 'hq'), 'days' => $this->days($o), 'phone' => $o->vendor->phone, 'branch' => $o->branch?->name, 'offer' => $offer === null ? null : ['vendor' => $offer->vendor->name, 'stage' => $offer->stage === 'open' && ! $offer->isOpen() ? 'ended' : $offer->stage]];
            })->sortByDesc('days')->all()),
            'numbers' => ['answer' => $late->where('stage', 'sent')->count(), 'goods' => $late->where('stage', '<>', 'sent')->count(), 'inTime' => $done->isEmpty() ? null : (int) round(100 * $inTime($done) / $done->count()), 'offers' => $offers->sum(), 'taken' => $offers->get('taken', 0)],
            'weeks' => ['labels' => array_map(fn (Carbon $w): string => $w->format('j M'), $weeks), 'values' => array_map(function (Carbon $w) use ($done, $inTime): int {
                $of = $done->filter(fn (Order $o): bool => $o->created_at->betweenIncluded($w, $w->copy()->endOfWeek()));

                return $of->count() - $inTime($of);
            }, $weeks)],
            'slow' => array_values($late->countBy(fn (Order $o): string => $o->vendor->name)->sortDesc()->take(8)->map(fn (int $n, string $name): array => ['name' => $name, 'value' => $n])->all()),
        ];
    }

    /** @return array<string, mixed> */
    public function file(Order $o): array
    {
        $late = $this->desk->isLate($o);
        $may = $late && $o->stage !== 'on_way' && $o->offers->doesntContain(fn (OrderOffer $f): bool => $f->isOpen());

        return [
            'order' => $this->orders->file($o, null), 'late' => $late, 'days' => $this->days($o),
            'branches' => $late && $o->stage === 'sent' ? array_values($o->vendor->branches()->where('open', true)->get()->map(fn (Branch $b): array => ['id' => $b->id, 'name' => $b->name, 'town' => $b->town, 'able' => $this->stock->hasAll($b, $o), 'here' => $b->id === $o->branch_id])->all()) : [],
            'others' => $may ? $this->desk->others($o) : [], 'mayOffer' => $may,
        ];
    }

    /** @return Builder<Order> */
    public function late(): Builder
    {
        $today = Country::of(config()->string('platform.country'))->today()->toDateString();

        return Order::query()->where(fn ($q) => $q->where(fn ($a) => $a->where('stage', 'sent')->where('answer_by', '<', now()))->orWhere(fn ($g) => $g->whereIn('stage', ['accepted', 'on_way'])->where('deliver_by', '<', $today)));
    }

    /** How many days late. Today is 0. */
    private function days(Order $o): int
    {
        return max(0, (int) ($o->stage === 'sent' ? $o->answer_by : Carbon::parse((string) $o->deliver_by)->endOfDay())->diffInDays(now()));
    }
}
