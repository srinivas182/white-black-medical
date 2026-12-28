<?php

declare(strict_types=1);

namespace App\Bills;

use App\Access\Ability;
use App\Centres\StaffMember;
use App\Country\Country;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Drawers in the shape that screens need, for website and app. */
final readonly class DrawerReport
{
    public function __construct(private Drawers $drawers) {}

    /** @return array<string, mixed> */
    public function overview(StaffMember $me, Country $country): array
    {
        $all = $me->may(Ability::SeeAllDrawers);
        $today = $country->today();
        $names = StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [$m->id => $m->name]);
        $seen = fn () => Drawer::query()->with(['payments', 'deposits', 'moves', 'counts'])->when(! $all, fn ($q) => $q->where('staff_member_id', $me->id));
        $busy = $seen()->where('state', '<>', 'agreed')->oldest('opened_at')->get();
        $month = $seen()->whereIn('state', ['waiting', 'agreed'])->where('closed_day', '>', $today->copy()->subDays(30)->toDateString())->latest('closed_day')->latest('opened_at')->limit(500)->get();
        $week = array_map(fn (int $i): Carbon => $today->copy()->subDays(6 - $i), range(0, 6));
        $line = fn (Drawer $d): array => $this->line($d, $names, $country);

        return [
            // One that needs a reason comes before one that is open.
            'mine' => ($found = $busy->where('staff_member_id', $me->id)->sortBy(fn (Drawer $d): int => (int) array_search($d->state, ['counted', 'open', 'waiting'], true))->first()) === null ? null : $line($found),
            'limit' => ['cents' => BillSettings::current()->small_difference_cents, 'maySet' => $me->may(Ability::SetBills)], 'mayPrint' => $me->may(Ability::SeeAllDrawers),
            'mayStart' => $me->may(Ability::MakeBills) && $this->drawers->openOf($me) === null,
            'lastFloat' => Drawer::query()->where(['staff_member_id' => $me->id, 'by_itself' => false])->latest('opened_at')->latest('id')->value('float_cents') ?? 0,
            'all' => $all,
            'waiting' => $busy->where('state', 'waiting')->map(fn (Drawer $d): array => [...$line($d), 'mayAnswer' => $this->drawers->mayAnswer($d, $me)])->values()->all(),
            'open' => $busy->whereIn('state', ['open', 'counted'])->where('staff_member_id', '<>', $me->id)->map($line)->values()->all(),
            'history' => $month->take(30)->map($line)->values()->all(),
            'numbers' => [
                'open' => $busy->where('state', 'open')->count(), 'waiting' => $busy->where('state', 'waiting')->count(),
                'toSafe' => (int) $month->where('closed_day', $today->toDateString())->sum($this->toSafe(...)),
                'closed' => $month->count(), 'right' => $month->filter($this->isRight(...))->count(), 'difference' => (int) $month->sum(fn (Drawer $d): int => $d->difference() ?? 0),
            ],
            'days' => ['labels' => array_map(fn (Carbon $d): string => $d->format('D'), $week), 'values' => array_map(fn (Carbon $d): int => (int) $month->where('closed_day', $d->toDateString())->sum($this->toSafe(...)), $week)],
            'people' => $month->toBase()->groupBy('staff_member_id')->map(fn (Collection $of, string $id): array => ['name' => $names[$id] ?? '', 'value' => (int) round(100 * $of->filter($this->isRight(...))->count() / $of->count()), 'note' => "{$of->count()} counted"])->sortBy('value')->values()->all(),
        ];
    }

    /**
     * Until the first count the expected amount is not given, also not in pieces: the person counts without knowing it.
     *
     * @return array<string, mixed>
     */
    public function full(Drawer $d, StaffMember $me, Country $country): array
    {
        $names = StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [$m->id => $m->name]);
        $counted = $d->counted_cents !== null;
        $bills = Bill::query()->whereIn('id', $d->payments->pluck('bill_id'))->get()->mapWithKeys(fn (Bill $b): array => [$b->id => $b->number]);
        $time = fn (Carbon $t): string => $t->copy()->setTimezone($country->timezone)->format('H:i');

        return [
            ...$this->line($d, $names, $country),
            'pieces' => $country->cash, 'note' => $d->note, 'byItself' => $d->by_itself,
            'may' => [
                'count' => in_array($d->state, ['open', 'counted'], true) && ($d->staff_member_id === $me->id || $me->may(Ability::AgreeToDrawers)),
                'finish' => $d->state === 'counted' && $this->drawers->isSmall($d, $country, $me),
                'move' => $d->state === 'open' && $d->staff_member_id === $me->id,
                'answer' => $d->state === 'waiting' && $this->drawers->mayAnswer($d, $me),
            ],
            'moves' => $d->moves->map(fn (DrawerMove $m): array => ['id' => $m->id, 'amount' => $m->amount_cents, 'reason' => $m->reason, 'time' => $time($m->created_at)])->all(),
            'counted' => ! $counted ? null : [
                'cash' => $d->cash(), 'expected' => $d->expected(), 'total' => $d->counted_cents, 'toSafe' => $this->toSafe($d),
                'ways' => array_values(array_filter(array_map(fn (PayWay $w): array => ['name' => $w->label(), 'value' => (int) $d->payments->where('way', $w)->sum('amount_cents') + (int) $d->deposits->where('way', $w)->sum('amount_cents')], PayWay::cases()), fn (array $w): bool => $w['value'] !== 0)),
                'deposits' => (int) $d->deposits->where('way', PayWay::Cash)->sum('amount_cents'),
                'payments' => $d->payments->where('way', PayWay::Cash)->map(fn (Payment $p): array => ['id' => $p->id, 'number' => $p->number, 'bill' => $p->bill_id, 'billNumber' => $bills[$p->bill_id] ?? null, 'amount' => $p->amount_cents, 'time' => $time($p->created_at)])->values()->all(),
                'counts' => $d->counts->map(fn (DrawerCount $c): array => ['id' => $c->id, 'total' => $c->total_cents, 'difference' => $c->total_cents - $c->expected_cents, 'by' => $names[$c->counted_by] ?? '', 'time' => $time($c->created_at), 'pieces' => collect($c->pieces)->sortKeysDesc()->map(fn (int $n, int $cents): array => ['cents' => $cents, 'n' => $n])->values()->all()])->all(),
            ],
            'decidedBy' => $d->decided_by === null ? null : $names[$d->decided_by] ?? '',
        ];
    }

    /**
     * @param  Collection<string, string>  $names
     * @return array<string, mixed>
     */
    private function line(Drawer $d, Collection $names, Country $country): array
    {
        $opened = $d->opened_at->copy()->setTimezone($country->timezone);

        return ['id' => $d->id, 'person' => $names[$d->staff_member_id] ?? '', 'state' => $d->state, 'float' => $d->float_cents, 'openedDay' => $opened->toDateString(), 'openedAt' => $opened->format('H:i'), 'day' => $d->closed_day, 'total' => $d->counted_cents, 'difference' => $d->difference(), 'reason' => $d->reason];
    }

    /** What goes to the safe or the bank when the cash for change stays in the drawer. */
    public function toSafe(Drawer $d): int
    {
        return max(0, ($d->counted_cents ?? 0) - $d->float_cents);
    }

    private function isRight(Drawer $d): bool
    {
        return $d->difference() === 0;
    }
}
