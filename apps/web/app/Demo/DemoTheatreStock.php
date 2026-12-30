<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Identity\Phone;
use App\Shelf\Pulls;
use App\Shelf\ShelfBook;
use App\Shelf\ShelfItem;
use App\Shelf\ShelfStock;
use App\Shop\Product;
use App\Shop\VendorMember;
use App\Theatre\TheatreCase;
use App\Theatre\TheatreLine;
use App\TheatreStock\TheatreStockDesk;
use App\TheatreStock\TheatreTimeRule;
use App\TheatreStock\TheatreUse;
use App\Updates\Update;
use App\Updates\Updates;
use App\Wards\StayItem;
use App\Wards\StayPlan;
use App\WardStock\ChargeLink;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Implants, times and goods of a vendor. Every name, batch and number is invented. After DemoTheatre. */
final readonly class DemoTheatreStock
{
    public function __construct(private Updates $updates, private Team $team, private ShelfBook $book, private TheatreStockDesk $desk, private Pulls $pulls) {}

    /** @param  string  $phone  Of the theatre manager, and of somebody of a vendor. Empty: made up */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $phone): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");

        // The phone of a member is locked, so it is compared here.
        $vendors = $phone === '' ? [] : VendorMember::query()->get()->filter(fn (VendorMember $m): bool => $m->phone === (string) Phone::from($phone))->pluck('vendor_id')->unique()->values()->all();

        foreach ([ShelfBook::UPDATE, TheatreStockDesk::UPDATE, 'used-goods'] as $key) {
            $row = Update::query()->firstOrNew(['key' => $key], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
            $who = $key === 'used-goods' ? $vendors : [$centre->id];
            $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, ...$who]])->save();
        }

        $this->updates->forget();
        $boss = $this->team->invite($phone === '' ? Phone::madeUp() : Phone::from($phone), 'Lerato Nkosi', ['theatre-manager'], $owner);
        $boss->update(['status' => 'active']);
        $people = StaffMember::query()->get();
        [$surgeon, $nurse] = [$people->firstOrFail('name', 'Dr Palesa Moloi'), $people->firstOrFail('name', 'Sister Zodwa Khumalo')];
        $product = Product::query()->whereIn('vendor_id', $vendors)->whereNotNull('approved_at')->orderBy('number')->first();
        $today = $country->today();
        $key = fn (): string => (string) str()->uuid();
        $item = fn (string $name, string $code, ?string $of = null): ShelfItem => ShelfItem::create(['name' => "Example: {$name}", 'strength' => '', 'unit' => 'pieces', 'schedule' => null, 'book' => false, 'least' => 2, 'code' => $code, 'product_id' => $of]);
        // Numbers that begin with 02 are for use inside a house. No maker has them.
        [$plate, $screw, $mesh, $thread] = [$item('plate, 6 holes', '02000001000014', $product?->id), $item('screw, 24 mm', '02000001000021'), $item('mesh, 10 by 15 cm', '02000001000038'), $item('thread', '02000001000045')];
        $before = Carbon::getTestNow();
        $now = Carbon::now();
        Carbon::setTestNow($now->copy()->subDays(12));

        foreach ([[$plate, 'PL-70', 700, 12], [$plate, 'PL-71', 900, 4], [$screw, 'SC-15', 800, 80], [$mesh, 'ME-2', 400, 6], [$thread, 'TH-9', 500, 60]] as [$what, $batch, $ends, $n]) {
            $this->book->put($what, 'Theatre 1', $batch, $today->copy()->addDays($ends)->toDateString(), $n, 'Demo Wholesaler, 1 Main Road, Demo Town', null, $key(), $country, $owner);
        }

        $lies = fn (string $batch): string => ShelfStock::query()->where('batch', $batch)->firstOrFail()->id;
        $write = fn (TheatreCase $c, array $more): null => $this->write($c, $more, $centre, $nurse);

        // The last days: each operation at its own time.
        foreach (TheatreCase::query()->whereNotNull('closed_at')->orderBy('created_at')->orderBy('id')->get() as $i => $c) {
            Carbon::setTestNow($c->created_at);
            $write($c, ['way' => 'stays', 'stock' => $lies('PL-70'), 'serial' => 'EX'.(4100 + $i), 'place' => 'Example: at the bone below the knee']);
            $write($c, ['way' => 'stays', 'stock' => $lies('SC-15'), 'amount' => 6, 'place' => 'Example: holds the plate']);
            $write($c, ['stock' => $lies('TH-9'), 'amount' => 3]);
            $i % 3 === 0 && $write($c, ['way' => 'opened', 'stock' => $lies('ME-2')]);
            $i === 4 && $write($c, ['way' => 'stays', 'name' => 'Example: long nail', 'batch' => 'LN-3', 'ends' => $today->copy()->addYear()->toDateString(), 'brought' => 'Demo Bones', 'serial' => 'LN88', 'place' => 'Example: in the upper leg', 'scanned' => false]);
        }

        Carbon::setTestNow($before);
        $here = TheatreCase::query()->whereNull('closed_at')->whereNull('off_at')->whereIn('id', TheatreLine::query()->where('moment', 'cut')->select('case_id'))->orderByDesc('created_at')->orderByDesc('id')->get();

        // Now in the theatre. Only times that are over already, also at night.
        foreach ($here as $c) {
            foreach (['room' => 95, 'cut' => 60] as $moment => $ago) {
                $this->desk->time($c->id, $moment, now()->subMinutes($ago)->setTimezone($country->timezone)->format('Y-m-d H:i'), $key(), $centre, $nurse);
            }
        }

        $first = $here->firstOrFail();
        $write($first, ['way' => 'stays', 'stock' => $lies('PL-71'), 'serial' => 'EX4201', 'place' => 'Example: at the hip']);
        $write($first, ['way' => 'stays', 'stock' => $lies('SC-15'), 'amount' => 4, 'place' => 'Example: holds the plate']);
        // Somebody who prepares for an operation now has had one before.
        $patient = StayPlan::query()->with('patient')->where('state', 'planned')->get()->first(fn (StayPlan $p): bool => $p->patient->first_name === 'Nomvula')?->patient_id;

        if ($patient !== null) {
            Carbon::setTestNow($now->copy()->subDays(700));
            $old = TheatreCase::create(['key' => $key(), 'patient_id' => $patient, 'what' => 'Example: new hip', 'side' => 'right', 'day' => now()->toDateString(), 'surgeon_id' => $surgeon->id, 'made_by' => $surgeon->id, 'closed_at' => now()]);
            $write($old, ['way' => 'stays', 'name' => 'Example: hip, size 52', 'batch' => 'HP-5', 'serial' => 'HX77', 'brought' => 'Demo Bones', 'place' => 'Example: hip']);
            TheatreUse::query()->where('case_id', $old->id)->update(['settled_by' => $boss->id, 'settled_at' => now(), 'settled_words' => 'Bill 3']);
            Carbon::setTestNow($before);
        }

        // Called back afterwards, and only on the shelf.
        $this->pulls->start($mesh, 'ME-2', 'Example: the packing can be open', $owner, $centre);

        $prices = StayItem::query()->pluck('id', 'name');
        $minute = $prices->get('Minute in the theatre');
        $minute === null || TheatreTimeRule::create(['key' => $key(), 'stay_item_id' => $minute, 'since' => 'room', 'till' => 'out', 'step' => 15, 'least' => 30, 'made_by' => $owner->id]);

        foreach ([[$plate, 'Material for an operation'], [$screw, 'Bandage, one piece'], [$thread, null]] as [$what, $name]) {
            ($name === null || $prices->has($name)) && ChargeLink::create(['item_id' => $what->id, 'stay_item_id' => $name === null ? null : $prices->get($name), 'key' => $key(), 'made_by' => $owner->id]);
        }
    }

    /** @param  array<string, mixed>  $more */
    private function write(TheatreCase $c, array $more, Centre $centre, StaffMember $by): null
    {
        $words = fn (string $k): string => (string) ($more[$k] ?? '');
        $this->desk->write($c->id, ['way' => match ($more['way'] ?? '') {
            'stays' => 'stays', 'opened' => 'opened', default => 'used'
        }, 'amount' => (int) ($more['amount'] ?? 1), 'stock' => $more['stock'] ?? null, 'item' => null, 'name' => $words('name'), 'code' => null, 'batch' => $words('batch'), 'ends' => $more['ends'] ?? null, 'brought' => $words('brought'), 'serial' => $words('serial'), 'place' => $words('place'), 'over' => '', 'scanned' => (bool) ($more['scanned'] ?? true), 'key' => (string) str()->uuid()], $centre, $by);

        return null;
    }
}
