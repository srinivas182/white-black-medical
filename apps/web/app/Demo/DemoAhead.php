<?php

declare(strict_types=1);

namespace App\Demo;

use App\Bills\CashDesk;
use App\Bills\PayWay;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\OnlineHours;
use App\Diary\Visit;
use App\Patients\Patient;
use App\Prices\Payer;
use App\Prices\PriceBook;
use App\Prices\Service;
use App\Updates\Update;
use App\Updates\Updates;
use App\VisitPackages\PackageDesk;
use App\VisitPackages\PackageUse;
use Illuminate\Support\Facades\DB;

/** A solo doctor who works online in the evening and sells visits ahead. */
final readonly class DemoAhead
{
    public function __construct(private Updates $updates, private PackageDesk $desk, private CashDesk $cash, private PriceBook $prices) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");

        foreach (['my-hours', 'visit-packages'] as $key) {
            $row = Update::query()->firstOrNew(['key' => $key], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
            $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        }

        $this->updates->forget();
        $today = $country->today();
        // Nothing of today is in the way, at any hour.
        Visit::query()->where(fn ($q) => $q->where('staff_member_id', $owner->id)->orWhereNotNull('link_id'))->whereIn('state', ['booked', 'arrived', 'inside'])->where('starts_at', '<', $today->copy()->addDay()->utc())->update(['state' => 'cancelled', 'cancelled_because' => 'The doctor works from home today']);

        foreach ([[1, '18:00', '20:00'], [3, '18:00', '20:00'], [6, '09:00', '11:00']] as [$weekday, $starts, $ends]) {
            OnlineHours::create(['staff_member_id' => $owner->id, 'weekday' => $weekday, 'starts' => $starts, 'ends' => $ends]);
        }

        $chat = Service::create(['name' => 'Chat with the doctor', 'kind' => 'video', 'minutes' => 10, 'vat_kind' => Service::query()->where('kind', 'video')->firstOrFail()->vat_kind, 'offered' => true, 'online' => true, 'ways' => ['chat']]);
        $this->prices->set($chat, Payer::Cash, 25_000, $today->toDateString(), null, $country, $owner);
        $visit = Service::query()->where('name', 'Doctor visit')->sole();
        $video = Service::query()->where('name', 'Video visit')->sole();
        $patients = Patient::query()->orderBy('file_number')->get()->all();

        foreach ([1, 3, 6, 8, 10, 13, 15, 17, 20, 24, 27, 30, 34, 38, 43, 50] as $i => $ago) {
            $this->done($owner, $patients[$i % 6], $video, $country, $ago, $i % 5 === 0);
        }

        $five = $this->desk->offer('5 times Doctor visit', $visit->id, 5, $centre, $owner);
        $three = $this->desk->offer('3 times Video visit', $video->id, 3, $centre, $owner);

        foreach ([[2, $five, 52_000 * 5, 2], [4, $five, 52_000 * 5, 1], [3, $three, 42_000 * 3, 1]] as $i => [$who, $offer, $total, $used]) {
            $package = $this->desk->sell($offer, $patients[$who], $total, '', (string) str()->uuid(), $centre, $owner);
            $this->cash->receive($package->bill, PayWay::Card, $total, (string) str()->uuid(), $country, $owner);

            for ($n = 0; $n < $used; $n++) {
                $use = $this->desk->take($this->done($owner, $patients[$who], $offer->service, $country, 5 + 9 * $n + $i * 3, false), $owner);
                PackageUse::query()->whereKey($use->id)->update(['created_at' => $today->copy()->subDays(5 + 9 * $n + $i * 3)]);
            }

            $package->forceFill(['created_at' => $today->copy()->subDays(40 + $i)])->saveQuietly();
            $i === 1 && $this->desk->askBack($package->load('uses'));
        }
    }

    private function done(StaffMember $owner, Patient $patient, Service $service, Country $country, int $ago, bool $atOnce): Visit
    {
        $at = $country->today()->subDays($ago)->setTime(18, 30 + $service->minutes % 2)->addMinutes($service->kind === 'video' ? 0 : 60)->utc();

        return Visit::create(['patient_id' => $patient->id, 'staff_member_id' => $owner->id, 'service_id' => $service->id, 'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes($service->minutes), 'state' => 'done', 'done_at' => $at->copy()->addMinutes($service->minutes), 'at_once' => $atOnce, 'key' => (string) str()->uuid(), 'booked_by' => $owner->id]);
    }
}
