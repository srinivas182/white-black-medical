<?php

declare(strict_types=1);

namespace App\Start;

use App\Access\RoleBook;
use App\Bills\BillSettings;
use App\Care\VitalSigns;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\Room;
use App\Diary\Visit;
use App\Diary\WorkHours;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Prices\Payer;
use App\Prices\PriceBook;
use App\Prices\Service;

/** Made-up people for practice. No phone number stands in a file: nobody could be called by mistake. */
final readonly class PracticeFill
{
    public function __construct(private PatientBook $patients, private PriceBook $prices, private RoleBook $roles) {}

    public function fill(Centre $practice): void
    {
        $country = Country::of($practice->country);
        $today = $country->today();
        // These two belong to no account, so nobody can ever sign in as them.
        [$doctor, $nurse] = array_map(fn (array $p): StaffMember => StaffMember::create(['account_id' => (string) str()->uuid(), 'name' => $p[0], 'phone' => '', 'roles' => [$p[1]], 'status' => 'active']), [['Dr Made-up', 'doctor-and-solo-gp'], ['Nurse Made-up', 'nurse']]);
        $this->hours($doctor);
        $this->hours($nurse);
        BillSettings::current()->fill(['address' => "1 Practice Street\nNot a real place"])->save();
        Room::create(['name' => 'Room 1']);
        Room::create(['name' => 'Room 2']);
        $this->prices->addStarter($doctor);

        foreach (Service::query()->orderBy('name')->get() as $i => $service) {
            $this->prices->set($service, Payer::Cash, 15_000 + $i * 4_000, $today->toDateString(), null, $country, $doctor);
            $this->prices->set($service, Payer::MedicalAid, 17_000 + $i * 4_000, $today->toDateString(), null, $country, $doctor);
        }

        $visit = Service::query()->where('name', 'Doctor visit')->firstOrFail();
        $people = [['Sipho', 'Example', '1975-03-30', 'male'], ['Lerato', 'Example', '1978-08-14', 'female'], ['Johan', 'Practice', '1961-11-02', 'male'], ['Ayesha', 'Practice', '1990-01-25', 'female'], ['Nomsa', 'Training', '1984-06-09', 'female'], ['Kagiso', 'Training', '2015-12-17', 'male'], ['Maria', 'Sample', '1948-02-03', 'female'], ['Themba', 'Sample', '2001-09-21', 'male']];

        foreach ($people as $i => [$first, $last, $born, $sex]) {
            $aid = $i % 3 === 0 ? ['scheme' => $country->medicalAids[0] ?? 'Medical aid', 'plan' => '', 'member' => (string) (90_000_000 + $i), 'dependant' => '00'] : null;
            $patient = $this->patients->register(new PatientDetails($first, $last, $born, $sex, 'none', null, null, $aid === null ? 'cash' : 'medical_aid', $aid, 'no'), [], 40, $doctor);
            $i < 6 && $this->visits($patient, $visit, $doctor, $i, $country);
            $i < 3 && $this->vitals($patient, $nurse, $i, $country);
        }
    }

    /** Every day and long, so somebody can practise on a Sunday evening. */
    public function hours(StaffMember $person): void
    {
        if (array_intersect($person->roles, $this->roles->roleKeysIn('care-team')) === [] || WorkHours::query()->where('staff_member_id', $person->id)->exists()) {
            return;
        }

        for ($d = 1; $d <= 7; $d++) {
            WorkHours::create(['staff_member_id' => $person->id, 'weekday' => $d, 'starts' => '06:00', 'ends' => '22:00']);
        }
    }

    private function visits(Patient $patient, Service $service, StaffMember $doctor, int $i, Country $country): void
    {
        foreach ([0, 1, 7] as $days) {
            $at = $country->today()->addDays($days)->setTime(9 + $i, 0);
            Visit::create(['patient_id' => $patient->id, 'staff_member_id' => $doctor->id, 'service_id' => $service->id, 'starts_at' => $at->copy()->utc(), 'ends_at' => $at->copy()->addMinutes($service->minutes)->utc(), 'key' => (string) str()->uuid(), 'booked_by' => $doctor->id, 'reminded_at' => now()]);
        }
    }

    private function vitals(Patient $patient, StaffMember $nurse, int $i, Country $country): void
    {
        foreach ([60, 28, 6] as $n => $ago) {
            VitalSigns::create([
                'patient_id' => $patient->id, 'taken_by' => $nurse->id, 'taken_at' => $country->today()->subDays($ago)->setTime(9, 12)->utc(), 'key' => (string) str()->uuid(),
                'values' => ['systolic' => 124 + $i * 9 - $n * 3, 'diastolic' => 80 + $i * 4 - $n, 'pulse' => 74, 'breaths' => 16, 'temperature' => 36.6, 'oxygen' => 98, 'weight' => 70.0 + $i * 8, 'awake' => 'alert'],
            ]);
        }
    }
}
