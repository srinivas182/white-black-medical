<?php

declare(strict_types=1);

namespace App\Demo;

use App\Buying\Order;
use App\Buying\Returns;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Delivery\CrewMember;
use App\Machines\CentreMachine;
use App\Machines\MachineBook;
use App\Quotes\Quote;
use App\Quotes\QuoteDesk;
use App\Service\LoanDesk;
use App\Service\ServiceDesk;
use App\Service\ServiceJob;
use App\Shop\Branch;
use App\Shop\Vendor;
use App\Shop\VendorMember;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Updates\Updates;
use Closure;
use Illuminate\Support\Facades\DB;

/** Machines, repairs, a loan, goods that come back and prices. Every step goes through the same rules as a real one. */
final readonly class DemoAfterSale
{
    private const array DOOR = ['address' => "12 Vilakazi Street\nOrlando West, Soweto", 'person' => 'Nomsa Dlamini', 'phone' => '+27821234568', 'note' => 'Back door'];

    private const array CHECKS = ['whole' => 'ok', 'power' => 'ok', 'works' => 'ok', 'alarms' => 'not', 'measures' => 'not', 'manual' => 'ok', 'shown' => 'ok'];

    public function __construct(private Updates $updates, private CentreContext $context, private MachineBook $machines, private ServiceDesk $service, private LoanDesk $loans, private QuoteDesk $quotes, private Returns $returns) {}

    public function fill(Vendor $vendor, Branch $branch, CrewMember $me, VendorMember $by, Centre $centre): void
    {
        $this->on([ServiceDesk::UPDATE => $vendor->id, MachineBook::UPDATE => $centre->id, QuoteDesk::UPDATE => $centre->id]);
        $day = fn (int $ahead): string => now(Country::zone())->addDays($ahead)->toDateString();
        $owner = fn (): StaffMember => StaffMember::query()->get()->firstOrFail(fn (StaffMember $s): bool => $s->isOwner());
        $add = fn (string $name, string $serial, string $place, ?int $service, array $more = []): CentreMachine => $this->inside($centre, fn (): CentreMachine => $this->machines->add(['name' => $name, 'serial' => $serial, 'place' => $place, 'vendor_id' => $vendor->id, 'service_months' => 12, 'service_on' => $service === null ? null : $day($service), 'warranty_until' => $day(200), ...$more], $owner()));
        $ask = fn (CentreMachine $m, string $kind, string $words, bool $stop): ServiceJob => $this->inside($centre, fn (): ServiceJob => $this->service->ask($m, $kind, $words, self::DOOR, $stop, $centre, $owner()));

        $finished = function (CentreMachine $m, string $kind, string $asked, string $done, int $ago) use ($ask, $by, $me, $day): void {
            $job = $ask($m, $kind, $asked, false);
            $this->service->price($job, 0, 'In the warranty', $by);
            $this->service->plan($job, $me, $day(0), $by);
            $this->service->finish($job, ['key' => (string) str()->uuid(), 'at' => null, 'late' => false, 'serial' => $m->serial, 'checks' => self::CHECKS, 'reading' => '', 'words' => $done, 'next_on' => $day(365 - $ago), 'name' => 'Nomsa Dlamini', 'code' => 'x', 'away' => false, 'erased' => false, 'clean' => false], true, null, $me);
            $job->refresh()->forceFill(['ended_at' => now()->subDays($ago), 'signed_at' => now()->subDays($ago)])->save();
        };

        $ecg = $add('Heart monitor with paper', 'HM-2041', 'Room 1', -4, ['check_months' => 12, 'check_on' => $day(80)]);
        $scale = $add('Baby scale', 'BS-77', 'Room 2', null, ['service_months' => 0, 'check_months' => 12, 'check_on' => $day(18)]);
        $fridge = $add('Vaccine fridge 130 litres', 'PF-9912', 'Nurse room', 140);
        $steriliser = $add('Steriliser 23 litres', 'VS-5530', 'Clean room', 210);
        $light = $add('Examination light', 'EL-12', 'Room 1', 300);
        $finished($ecg, 'service', 'Yearly service please', 'Cleaned, new cable, paper changed', 52);
        $finished($fridge, 'repair', 'It is too warm inside', 'New fan, runs at 4 degrees', 38);
        $finished($scale, 'check', 'Yearly test', 'Compared with tested weights, right', 24);
        $finished($light, 'repair', 'The arm falls down', 'New spring', 17);
        $finished($steriliser, 'service', 'Yearly service', 'New seal, one full run', 9);
        $this->inside($centre, fn () => CentreMachine::query()->findOrFail($ecg->id)->update(['service_on' => $day(-4)]));

        // Broken, with a loan machine on offer; and one with a price that waits.
        $broken = $ask($steriliser, 'repair', 'It does not get hot. Error 4 on the screen', true);
        $this->service->price($broken, 0, 'It was serviced a few days ago', $by);
        $this->service->plan($broken, $me, $day(0), $by);
        $own = $this->loans->save(null, $branch, ['name' => 'Steriliser 12 litres', 'serial' => 'LN-201', 'value_cents' => 1_800_000, 'good_until' => $day(120), 'keeps_data' => false], $by);
        $this->loans->save(null, $branch, ['name' => 'Heart monitor, small', 'serial' => 'LN-202', 'value_cents' => 950_000, 'good_until' => $day(200), 'keeps_data' => true], $by);
        $loan = $this->loans->offer($broken, $own, $day(14), $by);
        $this->inside($centre, fn () => $this->loans->yes($loan, $owner()));
        $this->loans->plan($loan, $me, $day(0), $by);
        $priced = $ask($ecg, 'service', 'The service is late, please come soon', false);
        $this->service->price($priced, 145_000, 'The way, one hour, new cable and paper', $by);
        // The vendor has not answered this one.
        $ask($fridge, 'repair', 'The alarm rings each night', false);

        // Goods that go back.
        $order = Order::query()->with(['lines', 'vendor'])->where(['vendor_id' => $vendor->id, 'for_centre_id' => $centre->id, 'stage' => 'received'])->orderByDesc('number')->firstOrFail();
        $line = $order->lines->firstOrFail()->id;
        $this->inside($centre, fn () => $this->returns->ask($order, 'broken', 'The screen has a crack', 'new', [$line => 1], $owner()));

        // One price is there, and one question is new.
        $delivery = self::DOOR;
        $gloves = $vendor->products()->where('name', 'ilike', '%Nitrile%')->firstOrFail();
        $ultrasound = $vendor->products()->where('name', 'ilike', '%Ultrasound%')->firstOrFail();
        $first = $this->inside($centre, fn (): string => $this->quotes->ask('Gloves for half a year: 40 boxes, in two parts', [$vendor->id], [$gloves->id => 40], $delivery, $centre, $owner()));
        $this->quotes->answer(Quote::query()->where('ask_id', $first)->firstOrFail(), [['product' => $gloves->id, 'amount' => 40, 'price' => 9_900]], 3, $day(14), 'With the way there, in two parts', $by);
        $this->inside($centre, fn (): string => $this->quotes->ask('Ultrasound for pregnancy care, with training for two nurses', [$vendor->id], [$ultrasound->id => 1], $delivery, $centre, $owner()));
    }

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $work
     * @return TResult
     */
    private function inside(Centre $centre, Closure $work): mixed
    {
        return $this->context->run($centre->id, $work);
    }

    /** @param  array<string, string>  $keys  Who gets it first */
    private function on(array $keys): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");

        foreach ($keys as $key => $id) {
            $row = Update::query()->firstOrNew(['key' => $key], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
            $row->fill(['state' => 'running', 'first' => [...$row->first, $id]])->save();
        }

        $this->updates->forget();
    }
}
