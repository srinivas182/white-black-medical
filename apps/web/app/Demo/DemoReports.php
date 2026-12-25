<?php

declare(strict_types=1);

namespace App\Demo;

use App\Bills\Bill;
use App\Bills\BillLine;
use App\Bills\Payment;
use App\Bills\PayWay;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\Visit;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Prices\Service;
use App\Reports\CentreReport;
use App\Reports\ReportDesk;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** Enough made-up patients and visits that groups are large enough to be shown. Always the same ones. */
final readonly class DemoReports
{
    private const array FIRST = ['Sipho', 'Lerato', 'Johan', 'Ayesha', 'Nomsa', 'Kagiso', 'Pieter', 'Zanele', 'Thabiso', 'Fatima'];

    private const array LAST = ['Khumalo', 'Botha', 'Patel', 'Dlamini', 'Molefe', 'Naidoo', 'Mbeki', 'Jacobs', 'Zulu'];

    public function __construct(private Updates $updates, private PatientBook $book) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => ReportDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();

        $today = $country->today();
        $people = [];

        for ($i = 0; $i < 90; $i++) {
            $age = [3, 11, 24, 31, 38, 45, 52, 60, 67, 74][$i * 7 % 10];
            $patient = $this->book->register(new PatientDetails(self::FIRST[$i % 10], self::LAST[$i % 9], $today->copy()->subYears($age)->subDays(40 + $i)->toDateString(), $i % 5 < 3 ? 'female' : 'male', 'none', null, null, $i % 3 === 0 ? 'medical_aid' : 'cash', $i % 3 === 0 ? ['scheme' => 'Bonitas', 'plan' => '', 'member' => (string) (41_000_000 + $i), 'dependant' => '00'] : null), [], 40, $owner);
            $patient->forceFill(['created_at' => $today->copy()->subDays(400 - $i * 4)->setTime(9, 0)->utc()])->saveQuietly();
            $people[] = $patient;
        }

        $services = Service::query()->whereIn('name', ['Doctor visit', 'Follow-up visit', 'Injection', 'Wound dressing', 'Blood sugar test'])->orderBy('name')->get()->all();
        $doctors = StaffMember::query()->oldest()->oldest('id')->get()->filter(fn (StaffMember $m): bool => in_array('doctor-and-solo-gp', $m->roles, true))->values();
        [$bill, $receipt, $visits] = [(int) Bill::query()->max('number'), (int) Payment::query()->max('number'), []];

        for ($ago = 420; $ago > 0; $ago--) {
            $day = $today->copy()->subDays($ago);
            // Mondays are full, Sundays are closed. A little more each month.
            $many = [0, 7, 5, 4, 4, 6, 2][$day->dayOfWeek] + intdiv(420 - $ago, 140);

            for ($i = 0; $i < $many && ! $day->isSunday(); $i++) {
                $seed = $ago * 17 + $i * 7;
                $patient = $people[$seed % 90];
                $service = $services[[0, 1, 1, 2, 1, 3, 4, 1, 2, 1][$seed % 10] % count($services)];
                $doctor = $doctors[$seed % 3 === 0 ? 1 : 0] ?? $owner;
                $starts = $day->copy()->setTime(8 + $i % 9, $seed % 2 * 30);
                $missed = $seed % ($day->isMonday() ? 6 : 11) === 0;
                $arrived = $starts->copy()->subMinutes(5);
                $inside = $arrived->copy()->addMinutes(6 + $seed % 14 + ($starts->hour < 11 ? 12 : 0));
                $visits[] = [
                    'id' => (string) str()->uuid7(), 'centre_id' => $centre->id, 'patient_id' => $patient->id, 'staff_member_id' => $doctor->id, 'service_id' => $service->id, 'starts_at' => $starts->copy()->utc(), 'ends_at' => $starts->copy()->addMinutes(15)->utc(),
                    'state' => $missed ? 'missed' : 'done', 'walk_in' => $seed % 4 === 0 && ! $missed, 'arrived_at' => $missed ? null : $arrived->copy()->utc(), 'inside_at' => $missed ? null : $inside->copy()->utc(), 'done_at' => $missed ? null : $inside->copy()->addMinutes(9 + $seed % 11)->utc(),
                    'key' => (string) str()->uuid(), 'booked_by' => $owner->id, 'created_at' => $day->copy()->subDay()->utc(), 'updated_at' => $day->copy()->utc(),
                ];

                if (! $missed && $seed % 3 !== 1) {
                    $cents = 9_000 + $seed % 5 * 11_000;
                    $made = Bill::create([
                        'number' => ++$bill, 'patient_id' => $patient->id, 'staff_member_id' => $doctor->id, 'payer' => $patient->payer, 'day' => $day->toDateString(), 'total_cents' => $cents, 'vat_cents' => 0, 'discount_cents' => 0,
                        'details' => ['centre' => 'Demo', 'address' => null, 'vatNumber' => null, 'bank' => null, 'patient' => $patient->name(), 'file' => $patient->file_number, 'billTo' => '', 'doctor' => $doctor->name, 'medicalAid' => null, 'discountReason' => '', 'madeBy' => $owner->name], 'key' => (string) str()->uuid(), 'made_by' => $owner->id,
                    ]);
                    BillLine::create(['bill_id' => $made->id, 'service_id' => $service->id, 'name' => $service->name, 'quantity' => 1, 'price_cents' => $cents, 'discount_cents' => 0, 'amount_cents' => $cents, 'vat_kind' => $service->vat_kind, 'vat_rate' => 0, 'vat_cents' => 0]);
                    Payment::create(['bill_id' => $made->id, 'number' => ++$receipt, 'way' => $patient->payer === 'medical_aid' ? PayWay::MedicalAid : [PayWay::Cash, PayWay::Card][$seed % 2], 'amount_cents' => $cents, 'day' => $day->toDateString(), 'key' => (string) str()->uuid(), 'received_by' => $owner->id]);
                }
            }
        }

        foreach (array_chunk($visits, 300) as $some) {
            Visit::query()->insert($some);
        }

        CentreReport::create(['name' => 'Older patients on Mondays', 'question' => ['measure' => 'visits', 'split' => 'weekday', 'period' => 'quarter', 'filters' => ['age' => '40']], 'made_by' => $owner->id, 'roles' => ['practice-manager', 'quality-lead'], 'every' => 'month']);
    }
}
