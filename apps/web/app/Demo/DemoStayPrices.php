<?php

declare(strict_types=1);

namespace App\Demo;

use App\Bills\Bill;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Identity\Phone;
use App\Updates\Update;
use App\Updates\Updates;
use App\Wards\EstimateDesk;
use App\Wards\PriceDesk;
use App\Wards\Stay;
use App\Wards\StayBill;
use App\Wards\StayCost;
use App\Wards\StayItem;
use App\Wards\StayList;
use App\Wards\StayPlan;
use App\Wards\Ward;

/** Price lists of a stay. Every price is invented and round, so nobody takes it for a real one. After DemoComing. */
final readonly class DemoStayPrices
{
    public function __construct(private Updates $updates, private PriceDesk $desk, private EstimateDesk $estimates, private Team $team) {}

    public function fill(Centre $centre, Country $country): void
    {
        $row = Update::query()->firstOrNew(['key' => PriceDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $owner = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->isOwner());
        $case = $this->team->invite(Phone::madeUp(), 'Carl Case', ['case-manager'], $owner);
        $case->update(['status' => 'active']);
        $today = $country->today()->toDateString();
        $wards = Ward::query()->get()->toBase()->pluck('id', 'name');
        $items = [];

        foreach ([['Night in Ward A', 'night', 'Ward A', 200_000], ['Night in Ward B', 'night', 'Ward B', 300_000], ['Minute in the theatre', 'minute', null, 10_000], ['Package for a birth, 3 days', 'once', null, 2_500_000], ['Material for an operation', 'once', null, 400_000], ['Bandage, one piece', 'once', null, 4_550], ['Syringe, one piece', 'once', null, 1_200]] as [$name, $unit, $ward, $cents]) {
            $items[$this->desk->item($name, $unit, $ward === null ? null : ($wards[$ward] ?? null), $case)->id] = $cents;
        }

        $own = $this->desk->start(null, null, $today, null, 0, $country, $case);
        $this->desk->prices($own->id, $items, $case);
        $this->desk->send($own->id, $case);
        $this->desk->agree($own->id, $country, $owner);
        $aid = $this->desk->start('Test Aid Fast', null, $today, $own->id, -1_000, $country, $case);
        $this->desk->send($aid->id, $case);
        $this->desk->agree($aid->id, $country, $owner);
        $next = $this->desk->start(null, null, $country->today()->addMonth()->startOfMonth()->toDateString(), $own->id, 600, $country, $case);
        $this->desk->send($next->id, $case);
        $this->desk->rule('own', 'part', 50, null, $owner);
        $this->past($owner, $country);
    }

    /** One estimate that was counted from the list of people who pay themselves. */
    public function count(StayPlan $plan, int $least, int $most, string $words, StaffMember $by): void
    {
        $list = StayList::query()->whereNull('scheme')->where('state', 'agreed')->sole();
        $items = StayItem::query()->pluck('id', 'name');
        $this->estimates->make($plan->id, $list->id, [$items['Night in Ward B'] => 2, $items['Minute in the theatre'] => 60, $items['Material for an operation'] => 1], $least, $most, $words, (string) str()->uuid(), $by);
    }

    /** Stays of the last days with an estimate and a bill, to see how close it was. */
    private function past(StaffMember $owner, Country $country): void
    {
        $gone = Stay::query()->where('state', 'gone')->orderByDesc('ended_at')->orderByDesc('id')->limit(5)->get();

        foreach ($gone as $i => $stay) {
            $day = ($stay->in_at ?? $stay->asked_at)->copy()->setTimezone($country->timezone)->toDateString();
            $told = [900_000, 1_400_000, 2_500_000, 800_000, 1_900_000][$i];
            $billed = [990_000, 1_330_000, 2_500_000, 1_040_000, 1_950_000][$i];
            $plan = StayPlan::create(['patient_id' => $stay->patient_id, 'day' => $day, 'nights' => 2, 'why' => 'Made-up reason.', 'state' => 'here', 'stay_id' => $stay->id, 'made_by' => $owner->id, 'ended_by' => $owner->id, 'ended_at' => $stay->in_at ?? $stay->asked_at, 'key' => (string) str()->uuid()]);
            StayCost::create(['plan_id' => $plan->id, 'total_cents' => $told, 'least_cents' => $told, 'most_cents' => $told, 'made_by' => $owner->id]);
            $patient = $stay->patient()->withoutGlobalScope('real')->firstOrFail();
            $bill = Bill::create(['number' => max(1000, (int) Bill::query()->max('number')) + 1, 'patient_id' => $stay->patient_id, 'staff_member_id' => $owner->id, 'payer' => 'cash', 'day' => $country->today()->toDateString(), 'total_cents' => $billed, 'vat_cents' => 0, 'discount_cents' => 0, 'details' => ['centre' => 'Demo', 'address' => null, 'vatNumber' => null, 'bank' => null, 'patient' => $patient->name(), 'file' => $patient->file_number, 'billTo' => '', 'doctor' => $owner->name, 'medicalAid' => null, 'discountReason' => '', 'madeBy' => $owner->name], 'key' => (string) str()->uuid(), 'made_by' => $owner->id]);
            StayBill::create(['plan_id' => $plan->id, 'bill_id' => $bill->id, 'made_by' => $owner->id]);
        }
    }
}
