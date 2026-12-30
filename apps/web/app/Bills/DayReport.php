<?php

declare(strict_types=1);

namespace App\Bills;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\LocalMoney\LocalPayment;
use App\Look\Looks;
use App\Wards\StayMoney;
use Illuminate\Support\Carbon;

/** The cash-up of one day on paper: every drawer, all money by way, and what went to the bank. */
final readonly class DayReport
{
    public function __construct(private DrawerReport $drawers, private Looks $looks) {}

    /** @return array<string, mixed> */
    public function paper(Centre $centre, string $day, StaffMember $by): array
    {
        $country = Country::of($centre->country);
        $names = StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [$m->id => $m->name]);
        $closed = Drawer::query()->with(['payments', 'deposits', 'moves', 'counts'])->where('closed_day', $day)->whereIn('state', ['counted', 'waiting', 'agreed'])->oldest('opened_at')->get();
        $payments = Payment::query()->where('day', $day)->get();
        // Deposits before a stay are money of patients too. When one becomes the payment of a bill, it goes out here and in there.
        $deposits = StayMoney::query()->where('day', $day)->get();
        $sum = fn (?PayWay $way): int => (int) ($way === null ? $payments : $payments->where('way', $way))->sum('amount_cents') + (int) ($way === null ? $deposits : $deposits->where('way', $way))->sum('amount_cents');

        return [
            'centre' => $centre->name, 'look' => $this->looks->of($centre)->front(), 'address' => BillSettings::current()->address, 'day' => $day, 'made' => now($country->timezone)->format('Y-m-d H:i'), 'by' => $by->name,
            'drawers' => $closed->map(fn (Drawer $d): array => [
                'id' => $d->id, 'person' => $names[$d->staff_member_id] ?? '', 'state' => $d->state, 'float' => $d->float_cents, 'cash' => $d->cash(), 'moves' => (int) $d->moves->sum('amount_cents'),
                'expected' => $d->expected(), 'counted' => $d->counted_cents, 'difference' => $d->difference(), 'reason' => $d->reason, 'decidedBy' => $d->decided_by === null ? null : $names[$d->decided_by] ?? '', 'toSafe' => $this->drawers->toSafe($d),
            ])->all(),
            'stillOpen' => Drawer::query()->where('state', 'open')->where('opened_at', '<', Carbon::parse($day, $country->timezone)->addDay())->get()->map(fn (Drawer $d): string => $names[$d->staff_member_id] ?? '')->values()->all(),
            'ways' => array_map(fn (PayWay $w): array => ['name' => $w->label(), 'value' => $sum($w), 'count' => $payments->where('way', $w)->count() + $deposits->where('way', $w)->whereNull('payment_id')->count()], PayWay::cases()),
            'local' => array_values(LocalPayment::query()->whereIn('payment_id', $payments->map(fn (Payment $p): string => $p->undoes_id ?? $p->id)->all())->get()->groupBy('title')->map(fn ($of, string $title): array => ['name' => $title, 'value' => (int) $payments->filter(fn (Payment $p): bool => $of->contains('payment_id', $p->undoes_id ?? $p->id))->sum('amount_cents')])->all()),
            'received' => $sum(null), 'deposits' => (int) $deposits->sum('amount_cents'), 'billed' => (int) Bill::query()->where('day', $day)->sum('total_cents'),
            'toSafe' => (int) $closed->whereIn('state', ['waiting', 'agreed'])->sum($this->drawers->toSafe(...)),
            'banked' => SafeMove::query()->where(['day' => $day, 'kind' => 'bank'])->whereNotIn('id', SafeMove::query()->whereNotNull('undoes_id')->select('undoes_id'))->get()->map(fn (SafeMove $m): array => ['id' => $m->id, 'amount' => -$m->amount_cents, 'slip' => $m->note, 'by' => $names[$m->moved_by] ?? ''])->all(),
        ];
    }
}
