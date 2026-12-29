<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Scans\LabelDesk;
use App\Scans\ScanDesk;
use App\Scans\ScanDevice;
use App\Scans\ScanName;
use App\Scans\ScanTest;
use App\Scans\TestSheet;
use App\Scans\WardScan;
use App\Shelf\ShelfItem;
use App\Shelf\ShelfPlace;
use App\Shelf\ShelfStock;
use App\Updates\Update;
use App\Updates\Updates;
use App\Wards\AdmissionDesk;
use App\Wards\Stay;
use App\Wards\StayBand;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Two weeks of scans, a scanner that has almost passed its test, labels, and pairs of names. All made up. After DemoWardStock and DemoStayMedicines. */
final readonly class DemoWardScans
{
    public function __construct(private Updates $updates, private LabelDesk $labels, private AdmissionDesk $taking) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => ScanDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $all = StaffMember::query()->orderBy('id')->get();
        $of = fn (string $name): StaffMember => $all->firstWhere('name', $name) ?? $owner;
        [$pharmacist, $grace, $naledi, $doctor] = [$of('Palesa Radebe'), $of('Sister Grace Moloi'), $of('Sister Naledi Dube'), $of('Dr Lindiwe Khumalo')];
        $key = fn (): string => (string) str()->uuid();
        $in = Stay::query()->where('state', 'in')->orderBy('in_at')->orderBy('id')->get();

        // The first people get a band here, if the admissions desk has not made one.
        foreach ($in->take(4) as $stay) {
            if (! StayBand::query()->where('stay_id', $stay->id)->whereNull('ended_at')->exists()) {
                $a = $this->taking->open(null, $stay->id);
                $this->taking->band($a->id, ['unknown' => false, 'name' => true, 'born' => $this->taking->patient($a)->birth_date, 'document' => 'id', 'told' => 'patient', 'words' => null, 'why' => null], $key(), $grace);
            }
        }

        $device = [];

        foreach ([['Scanner of Ward A', 'scanner', 197, 1], ['Phone of the night team', 'phone', 46, 0], ['Printer for bands', 'printer', 0, 0]] as $i => [$name, $kind, $rights, $wrong]) {
            $device[$i] = $this->past(3 * 24 * 60, fn (): ScanDevice => ScanDevice::create(['name' => $name, 'kind' => $kind, 'key' => $key(), 'made_by' => $owner->id]));

            for ($n = 0; $n < $rights + $wrong; $n++) {
                $want = (string) ($n % 12 + 1);
                $code = TestSheet::codes()[(int) $want];
                $good = $n >= $wrong;
                $this->past(2 * 24 * 60 - $n, fn (): ScanTest => ScanTest::create(['key' => $key(), 'made_by' => $grace->id, 'device_id' => $device[$i]->id, 'kind' => $code['kind'], 'want' => $want, 'got' => $good ? $code['code'] : '0482915', 'result' => $good ? 'right' : 'unread']));
            }
        }

        isset($device[0], $device[2]) && ScanTest::create(['key' => $key(), 'made_by' => $grace->id, 'device_id' => $device[0]->id, 'printer_id' => $device[2]->id, 'kind' => 'band', 'want' => '1', 'got' => TestSheet::codes()[1]['code'], 'result' => 'right']);
        $items = ShelfItem::query()->get()->keyBy('name');

        foreach ([['Testacillin', 'Testacillin forte', '500 mg', true], ['Demozol syrup', 'Demozol', '5 mg', false]] as [$box, $written, $strength, $signed]) {
            $items->has($box) && $this->past(26 * 60, fn (): ScanName => ScanName::create(['item_id' => $items[$box]->id, 'name' => $written, 'strength' => $strength, 'source' => 'Made-up leaflet, edition 2', 'key' => $key(), 'made_by' => $pharmacist->id, ...($signed && $doctor->id !== $pharmacist->id ? ['signed_by' => $doctor->id, 'signed_at' => now()] : [])]));
        }

        // Labels for what lies in the trolley and the safe.
        foreach (ShelfPlace::query()->whereNotNull('ward_id')->where('off', false)->get() as $place) {
            $this->labels->cupboard($place->id, $grace);
            ShelfStock::query()->where('place_id', $place->id)->where('count', '>', 0)->get()->each(fn (ShelfStock $s) => $this->labels->thing($place->id, $s->id, $grace));
        }

        $results = ['patient', 'fits', 'fits', 'patient', 'fits', 'strength', 'patient', 'fits', 'none', 'patient', 'fits', 'fits', 'nothing', 'patient', 'fits', 'ended', 'patient', 'fits', 'other_patient'];

        for ($ago = 13 * 24 * 60, $n = 0; $ago > 30; $ago -= 190, $n++) {
            $at = now()->subMinutes($ago);
            $here = Stay::query()->where('in_at', '<=', $at)->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>', $at))->orderBy('id')->get();
            $result = $results[$n % count($results)];
            $stay = $here->isEmpty() ? null : $here[$n % $here->count()];
            $thing = in_array($result, ['fits', 'strength', 'none', 'ended'], true) ? $items->get(['Exampril', 'Testacillin', 'Demozol syrup'][$n % 3]) : null;
            $stay === null || $this->past($ago, fn (): WardScan => WardScan::create(['stay_id' => $stay->id, 'patient_id' => $stay->patient_id, 'item_id' => $thing?->id, 'result' => $result, 'stopped' => ! in_array($result, ScanDesk::QUIET, true), 'key' => $key(), 'made_by' => $n % 2 ? $grace->id : $naledi->id]));
        }
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    private function past(int $minutes, Closure $work): mixed
    {
        $before = Carbon::getTestNow();

        try {
            Carbon::setTestNow(now()->subMinutes($minutes));

            return $work();
        } finally {
            Carbon::setTestNow($before);
        }
    }
}
