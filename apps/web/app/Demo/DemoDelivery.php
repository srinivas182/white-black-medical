<?php

declare(strict_types=1);

namespace App\Demo;

use App\Buying\BuyDesk;
use App\Buying\Order;
use App\Buying\OrderDesk;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Delivery\CrewMember;
use App\Delivery\CrewReport;
use App\Delivery\Delivery;
use App\Delivery\DeliveryItem;
use App\Delivery\Packing;
use App\Delivery\Route;
use App\Delivery\SetupDesk;
use App\Delivery\SetupJob;
use App\Identity\Account;
use App\Identity\Phone;
use App\Shop\Branch;
use App\Shop\Vendor;
use App\Shop\VendorMember;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** A branch at work with the delivery app. Every step goes through the same rules as a real one. */
final readonly class DemoDelivery
{
    public function __construct(private Updates $updates, private BuyDesk $buying, private OrderDesk $orders, private Packing $packing, private Route $route, private SetupDesk $setup, private CentreContext $context) {}

    public function open(Vendor $vendor, Branch $branch, string $phone): CrewMember
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => CrewReport::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->fill(['state' => 'running', 'first' => [...$row->first, $vendor->id]])->save();
        $this->updates->forget();

        return CrewMember::create(['vendor_id' => $vendor->id, 'branch_id' => $branch->id, 'account_id' => Account::forPhone(Phone::from($phone))->id, 'name' => 'Thandi Nkosi', 'phone' => (string) Phone::from($phone), 'duties' => ['warehouse', 'driver', 'technician'], 'status' => 'active', 'invited_at' => now()]);
    }

    public function fill(Vendor $vendor, Branch $branch, CrewMember $me, VendorMember $by, Centre $centre): void
    {
        // Weeks that are over, for the charts.
        foreach ([50, 45, 44, 38, 36, 31, 30, 24, 23, 17, 16, 15, 10, 9, 8, 3, 2] as $i => $ago) {
            $order = $this->order($vendor, $branch, $by, $centre, ['Digital thermometer, fast' => 1], 'later');
            $this->pack($order, $me);
            $delivery = $this->drive($order, $me);
            $ended = now()->subDays($ago);
            $delivery->items()->update(['given' => 1]);
            $delivery->update(['stage' => 'done', 'ended_at' => $ended, 'heard_at' => $ended, 'left_at' => $ended->copy()->subHour(), 'packed_at' => $ended->copy()->subHours(3), 'proof' => $i % 6 === 0 ? 'centre' : 'code', 'receiver' => 'Nomsa Dlamini', 'code' => null, 'trips' => $i % 5 === 1 ? 2 : 1, 'why' => $i % 5 === 1 ? ['nobody', 'nobody', 'address', 'refused'][intdiv($i, 5)] : null]);
            $order->forceFill(['stage' => 'received', 'received_at' => $ended, 'sent_at' => $ended->copy()->subHour(), 'created_at' => $ended->copy()->subDays(2), 'pay_state' => 'paid', 'deliver_by' => $ended->copy()->setTimezone(Country::zone())->toDateString()])->save();
        }

        // Machines first: one planned for today, one without a day.
        $machine = $this->order($vendor, $branch, $by, $centre, ['Steriliser 18 litres' => 2], 'later');
        $this->pack($machine, $me);
        $this->give($this->drive($machine, $me), $me);
        $job = SetupJob::query()->where('order_id', $machine->id)->orderBy('number')->firstOrFail();
        $this->setup->plan($job, $me, now(Country::zone())->toDateString(), $by);

        // On the road, one of them to be paid at the door.
        foreach ([[['Nitrile gloves, powder free' => 4, 'Digital thermometer, fast' => 2], 'later'], [['Stethoscope, two sides' => 1], 'delivery']] as [$goods, $way]) {
            $order = $this->order($vendor, $branch, $by, $centre, $goods, $way);
            $this->pack($order, $me);
            $this->drive($order, $me);
        }

        // Came back, packed, and to pack.
        $back = $this->order($vendor, $branch, $by, $centre, ['Nitrile gloves, powder free' => 1], 'later');
        $this->pack($back, $me);
        $this->route->bringBack($this->drive($back, $me), ['key' => (string) str()->uuid(), 'at' => null, 'late' => false, 'why' => 'nobody', 'words' => 'The gate was closed'], null, $me);
        $this->pack($this->order($vendor, $branch, $by, $centre, ['Nitrile gloves, powder free' => 6], 'later'), $me);
        $this->order($vendor, $branch, $by, $centre, ['Nitrile gloves, powder free' => 20, 'Digital thermometer, fast' => 3], 'later');
        $this->order($vendor, $branch, $by, $centre, ['Syringe 5 ml with needle' => 5], 'later');
    }

    /** @param  array<string, int>  $goods */
    private function order(Vendor $vendor, Branch $branch, VendorMember $by, Centre $centre, array $goods, string $way): Order
    {
        $order = $this->context->run($centre->id, function () use ($vendor, $centre, $goods, $way): Order {
            $owner = StaffMember::query()->get()->firstOrFail(fn (StaffMember $s): bool => $s->isOwner());
            $products = $vendor->products()->whereIn('name', array_keys($goods))->get();

            foreach ($products as $p) {
                $this->buying->put($p->id, $goods[$p->name], $owner);
            }

            $asked = $this->buying->ask('', ['address' => "12 Vilakazi Street\nOrlando West, Soweto", 'person' => 'Nomsa Dlamini', 'phone' => '+27821234568', 'note' => 'Back door'], $centre, $owner);

            return $this->buying->approve($asked, [], [$vendor->id => $way], (int) $products->sum(fn ($p): int => $p->price_cents * $goods[$p->name]), $centre, $owner)[0];
        });
        $order->refresh();
        // Fixed on this branch: the other ones would take some of it.
        $order->update(['branch_id' => $branch->id, 'branch_by' => null]);
        $this->orders->accept($order, now(Country::zone())->addDays(2)->toDateString(), null, $by);

        return $order->refresh();
    }

    private function pack(Order $order, CrewMember $me): void
    {
        $delivery = $this->packing->open($order, $me);

        foreach ($delivery->items as $i => $item) {
            foreach ($item->machine ? range(1, $item->amount) : [0] as $n) {
                $this->packing->scan($delivery, $item->id, $item->machine ? sprintf('VP-%d-%02d%d', $order->number, $i, $n) : $item->batch, null);
            }
        }

        $this->packing->pack($delivery->refresh(), $delivery->items()->get()->sum(fn (DeliveryItem $i): int => $i->machine ? $i->amount : 1), null, $me);
    }

    private function drive(Order $order, CrewMember $me): Delivery
    {
        $delivery = Delivery::query()->with(['order.vendor', 'order.lines'])->where('order_id', $order->id)->sole();
        $this->route->load($delivery, null, $me);
        $this->route->leave($delivery, $me);

        return $delivery->refresh();
    }

    private function give(Delivery $delivery, CrewMember $me): void
    {
        $this->route->handOver($delivery, ['key' => (string) str()->uuid(), 'at' => null, 'late' => false, 'code' => 'x', 'name' => 'Nomsa Dlamini', 'given' => [], 'faults' => [], 'paid' => null, 'degrees' => null, 'spot' => null, 'words' => ''], true, null, $me);
    }
}
