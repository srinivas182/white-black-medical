<?php

declare(strict_types=1);

namespace App\Demo;

use App\Bills\BillSettings;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Diary\Visit;
use App\Http\Controllers\Centre\DeskController;
use App\Identity\Phone;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Prices\Service;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** A full morning at the desk: ten people who are booked with a doctor of their own, and a second person at reception. */
final readonly class DemoDesk
{
    private const array PEOPLE = [['Thabo', 'Radebe', 'male'], ['Naledi', 'Zwane', 'female'], ['Willem', 'Venter', 'male'], ['Fatima', 'Ismail', 'female'], ['Bongani', 'Cele', 'male'], ['Palesa', 'Mokwena', 'female'], ['Themba', 'Nkuna', 'male'], ['Anika', 'Smit', 'female'], ['Kagiso', 'Tau', 'male'], ['Lindiwe', 'Shabalala', 'female']];

    public function __construct(private Updates $updates, private Team $team, private PatientBook $patients) {}

    /** @param  string  $phone  Of the second person at reception. Empty: nobody */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $phone): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => DeskController::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        BillSettings::current()->fill(['address' => "12 Main Road\nVanderbijlpark"])->save();
        $doctor = $this->team->invite(Phone::from('06'.random_int(10_000_000, 99_999_999)), 'Dr Themba Sithole', ['doctor-and-solo-gp'], $owner);
        $phone === '' || $this->team->invite(Phone::from($phone), 'Refilwe Maseko', ['receptionist'], $owner)->update(['status' => 'active']);
        $doctor->update(['status' => 'active']);
        $service = Service::query()->where('name', 'Doctor visit')->sole();

        foreach (self::PEOPLE as $i => [$first, $last, $sex]) {
            $patient = $this->patients->register(new PatientDetails($first, $last, (1955 + $i * 5).'-04-'.(10 + $i), $sex, 'none', null, null, 'cash', null), [], 41, $owner);
            $at = $country->today()->setTime(8, 0)->addMinutes($i * 45);
            Visit::create(['patient_id' => $patient->id, 'staff_member_id' => $doctor->id, 'service_id' => $service->id, 'starts_at' => $at->copy()->utc(), 'ends_at' => $at->copy()->addMinutes(15)->utc(), 'key' => (string) str()->uuid(), 'booked_by' => $owner->id]);
        }
    }
}
