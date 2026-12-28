<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Diary\Visit;
use App\Identity\Phone;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Prices\Service;
use App\Updates\Update;
use App\Updates\Updates;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\DutyDesk;
use App\Wards\Stay;
use App\Wards\StayDesk;
use App\Wards\Ward;
use App\Wards\WardBook;
use App\Wards\WardShift;
use Illuminate\Support\Facades\DB;

/** A small hospital for a day. Every person, ward and number is made up, and nobody who runs a hospital has read it. */
final readonly class DemoWards
{
    public function __construct(private Updates $updates, private Team $team, private PatientBook $patients, private WardBook $book, private StayDesk $stays, private DutyDesk $duties) {}

    /** @param  string  $beds  Phone of the bed manager. Empty: made up */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $beds): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => WardBook::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $centre->update(['package' => 'hospital']);
        /** @var array<string, StaffMember> $staff */
        $staff = [];

        foreach ([['Zodwa Mthembu', ['bed-manager', 'ward-manager'], $beds], ['Sister Grace Moloi', ['ward-nurse'], ''], ['Kabelo Sithole', ['ward-nurse'], ''], ['Fatima Adams', ['ward-nurse'], ''], ['Dr Themba Zulu', ['ward-doctor'], ''], ['Pam Jacobs', ['porter-cleaning-and-kitchen'], '']] as [$name, $roles, $phone]) {
            $staff[$name] = $this->team->invite($phone === '' ? Phone::madeUp() : Phone::from($phone), $name, $roles, $owner);
            $staff[$name]->update(['status' => 'active']);
        }

        $manager = $staff['Zodwa Mthembu'];
        /** @var array<string, Ward> $wards */
        $wards = [];

        foreach ([['Ward A', 'Adults', 8], ['Ward B', 'After an operation', 6], ['Mothers', 'Mother and baby', 4]] as [$name, $kind, $many]) {
            $wards[$name] = $this->book->ward(null, $name, $kind, true, $manager);
            $this->book->addBeds($wards[$name]->id, array_map(strval(...), range(1, $many)), $manager);
        }

        $shifts = [$this->duties->shift('Day', '07:00', '19:00', $manager), $this->duties->shift('Night', '19:00', '07:00', $manager)];

        foreach ($wards as $ward) {
            foreach ($shifts as $i => $shift) {
                $this->duties->need($ward->id, $shift->id, $i === 0 ? 2 : 1, $manager);
            }
        }

        $this->plan($wards, $shifts, $staff, $country, $manager);
        $this->before($wards, $staff['Dr Themba Zulu'], $manager);
        $of = fn (Ward $w, string $name): string => Bed::query()->where(['ward_id' => $w->id, 'name' => $name])->sole()->id;
        $this->book->state($of($wards['Ward A'], '6'), 'cleaning', '', $manager);
        $this->book->state($of($wards['Ward A'], '8'), 'repair', 'The wheel is broken', $manager);
        $this->book->state($of($wards['Mothers'], '4'), 'cleaning', '', $manager);
        Bed::query()->where('state', 'cleaning')->update(['state_at' => now()->subMinutes(35)]);

        // One waits for a bed. The visits of the demo go on.
        $visit = $this->stays->here()[0] ?? null;

        if ($visit !== null) {
            $stay = $this->stays->ask($visit->id, 'Made-up reason. Has to be watched for a night.', $wards['Ward A']->id, (string) str()->uuid(), $owner);
            $stay->update(['asked_at' => now()->subMinutes(25)]);
        }
    }

    /**
     * @param  array<string, Ward>  $wards
     * @param  list<WardShift>  $shifts
     * @param  array<string, StaffMember>  $staff
     */
    private function plan(array $wards, array $shifts, array $staff, Country $country, StaffMember $by): void
    {
        $day = $country->today();

        foreach (range(0, 6) as $n) {
            $on = $day->copy()->addDays($n)->toDateString();
            // One of the two shifts may be over already today.
            $put = function (string $ward, int $shift, string $who, bool $leads) use ($wards, $shifts, $staff, $country, $by, $on): void {
                DutyDesk::hours($shifts[$shift], $on, $country)[1]->isFuture() && $this->duties->plan($wards[$ward]->id, $shifts[$shift]->id, $on, $staff[$who]->id, $leads, $country, $by);
            };
            $put('Ward A', 0, 'Sister Grace Moloi', true);
            $n % 3 !== 2 && $put('Ward A', 0, 'Kabelo Sithole', false);
            $put('Ward A', 1, 'Fatima Adams', true);
        }
    }

    /**
     * People of the last two weeks. Some are still here.
     *
     * @param  array<string, Ward>  $wards
     */
    private function before(array $wards, StaffMember $doctor, StaffMember $manager): void
    {
        $service = Service::query()->where('name', 'Doctor visit')->sole();
        // Name, birth, sex, ward, bed, came so many hours ago, went so many hours ago, may go.
        $people = [
            ['Joseph', 'Mabaso', '1952-05-11', 'male', 'Ward A', '1', 300, 110, false], ['Anna', 'Fourie', '1947-09-02', 'female', 'Ward A', '2', 280, 160, false], ['Peter', 'Naidoo', '1969-01-23', 'male', 'Ward B', '1', 250, 170, false],
            ['Lindiwe', 'Cele', '1994-07-19', 'female', 'Mothers', '1', 220, 172, false], ['Sam', 'Petersen', '1980-12-05', 'male', 'Ward B', '2', 190, 96, false], ['Nomsa', 'Tshabalala', '1958-04-30', 'female', 'Ward A', '3', 170, 60, false],
            ['Bongani', 'Dlamini', '1949-02-14', 'male', 'Ward A', '1', 100, null, true], ['Maria', 'van Zyl', '1955-10-08', 'female', 'Ward A', '2', 76, null, false], ['Yusuf', 'Ismail', '1971-06-21', 'male', 'Ward A', '4', 52, null, false],
            ['Precious', 'Mahlangu', '1996-03-03', 'female', 'Mothers', '1', 40, null, true], ['Kagiso', 'Molefe', '1988-08-27', 'male', 'Ward B', '1', 30, null, false], ['Ruth', 'Daniels', '1963-11-16', 'female', 'Ward B', '3', 27, null, false],
            ['Thabiso', 'Khoza', '1977-01-09', 'male', 'Ward A', '5', 7, null, false],
        ];

        foreach ($people as $i => [$first, $last, $born, $sex, $ward, $bed, $came, $went, $may]) {
            $patient = $this->patients->register(new PatientDetails($first, $last, $born, $sex, 'none', null, null, 'cash', null), [], 40, $doctor);
            $in = now()->subHours($came);
            $gone = $went === null ? null : now()->subHours($went);
            // This doctor has no other visits, so no time is taken twice.
            $visit = Visit::create([
                'patient_id' => $patient->id, 'staff_member_id' => $doctor->id, 'service_id' => $service->id, 'starts_at' => $in->copy()->subHours(2)->startOfHour()->addMinutes(47), 'ends_at' => $in->copy()->subHours(2)->startOfHour()->addMinutes(48), 'state' => 'done',
                'arrived_at' => $in->copy()->subHours(2), 'inside_at' => $in->copy()->subHours(2), 'done_at' => $in, 'key' => (string) str()->uuid(), 'booked_by' => $doctor->id,
            ]);
            $stay = Stay::create([
                'number' => $i + 1, 'patient_id' => $patient->id, 'visit_id' => $visit->id, 'state' => $gone === null ? 'in' : 'gone', 'ward_id' => $wards[$ward]->id, 'why' => 'Made-up reason. Nobody real is behind it.', 'asked_by' => $doctor->id, 'asked_at' => $in->copy()->subMinutes(50), 'in_by' => $manager->id, 'in_at' => $in,
                'ready_by' => $may || $gone !== null ? $doctor->id : null, 'ready_at' => $gone?->copy()->subHours(3) ?? ($may ? now()->subMinutes(70) : null), 'way' => $gone === null ? null : 'home', 'ended_by' => $gone === null ? null : $manager->id, 'ended_at' => $gone, 'key' => (string) str()->uuid(),
            ]);
            BedTime::create(['stay_id' => $stay->id, 'patient_id' => $patient->id, 'bed_id' => Bed::query()->where(['ward_id' => $wards[$ward]->id, 'name' => $bed])->sole()->id, 'from_at' => $in, 'until_at' => $gone, 'given_by' => $manager->id, 'freed_by' => $gone === null ? null : $manager->id]);
        }
    }
}
