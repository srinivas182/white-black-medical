<?php

declare(strict_types=1);

namespace App\Shop;

use App\Buying\Order;
use App\Country\Country;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Carbon;

/** Target and earnings of a branch. The vendor types both. The money goes between the two, and HQ takes no part of it. */
final readonly class BranchAims
{
    public const string UPDATE = 'branch-aims';

    private const int MONTHS = 6;

    public function __construct(private Updates $updates, private VendorLog $log) {}

    public function on(Vendor $v): bool
    {
        return $this->updates->has(self::UPDATE, $v);
    }

    public function set(Branch $b, string $month, int $fee, int $target, VendorMember $by): void
    {
        $month < Country::of($b->vendor->country)->today()->startOfMonth()->toDateString() && throw new Refusal('A month that is over does not change.');
        BranchAim::create(['branch_id' => $b->id, 'from_month' => $month, 'fee_cents' => $fee, 'target' => $target, 'made_by' => $by->name]);
        $this->log->add($b->vendor_id, $by, 'branch.aim', ['branch' => $b->name, 'month' => Carbon::parse($month)->format('F Y')]);
    }

    /** @return array<string, mixed> */
    public function page(Branch $b): array
    {
        $zone = Country::of($b->vendor->country)->timezone;
        $months = array_map(fn (int $back): Carbon => now($zone)->startOfMonth()->subMonths($back), range(self::MONTHS - 1, 0));
        $aims = BranchAim::query()->where('branch_id', $b->id)->orderBy('from_month')->orderBy('created_at')->orderBy('id')->get()->all();
        $arrived = Order::ofVendor($b->vendor_id)->toBase()->where(['branch_id' => $b->id, 'stage' => 'received'])->where('received_at', '>=', $months[0])
            ->selectRaw("to_char(received_at at time zone ?, 'YYYY-MM') as month, count(*) as n, sum(total_cents) as cents", [$zone])->groupByRaw('1')->get()->keyBy('month');
        $rows = array_map(function (Carbon $m) use ($aims, $arrived): array {
            $aim = null;

            foreach ($aims as $a) {
                $a->from_month <= $m->toDateString() && $aim = $a;
            }

            $n = (int) ($arrived->get($m->format('Y-m'))->n ?? 0);

            return ['month' => $m->toDateString(), 'orders' => $n, 'worth' => (int) ($arrived->get($m->format('Y-m'))->cents ?? 0), 'target' => $aim === null ? null : $aim->target, 'fee' => $aim === null ? null : $aim->fee_cents, 'earned' => $aim === null ? null : $n * $aim->fee_cents];
        }, $months);
        $today = now($zone);

        return ['branch' => ['id' => $b->id, 'name' => $b->name, 'town' => $b->town], 'months' => $rows, 'left' => (int) $today->copy()->startOfDay()->diffInDays($today->copy()->endOfMonth()->startOfDay()), 'first' => $today->format('Y-m'),
            'waiting' => Order::ofVendor($b->vendor_id)->where('branch_id', $b->id)->whereIn('stage', Order::RUNNING)->count(),
            'aims' => array_map(fn (BranchAim $a): array => ['id' => $a->id, 'from' => $a->from_month, 'fee' => $a->fee_cents, 'target' => $a->target, 'by' => $a->made_by], array_reverse(array_slice($aims, -12)))];
    }
}
