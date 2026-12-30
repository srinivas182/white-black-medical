<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\HospitalReports\HospitalGoal;
use App\HospitalReports\HospitalReport;
use App\HospitalReports\WardNight;
use App\Patients\Patient;
use App\Quality\Infection;
use App\Quality\InfectionKind;
use App\Quality\TaskDesk;
use App\Reports\ReportDesk;
use App\Updates\Update;
use App\Updates\Updates;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\Stay;
use App\Wards\StayPlan;
use App\Wards\Ward;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** More than a year of stays, for the report about beds, waits and infections. After DemoWards. All people and numbers are made up, and the same each time. */
final readonly class DemoHospitalReport
{
    /** Name of the ward: beds with stays, people, first year of birth, years, nights of a stay, planned out of ten, minutes until a bed. */
    private const array WARDS = ['Ward A' => [5, 100, 1938, 40, 5, 2, 95], 'Ward B' => [3, 60, 1955, 45, 3, 7, 40], 'Mothers' => [2, 60, 1988, 18, 2, 6, 30]];

    public function __construct(private Updates $updates) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");

        foreach ([HospitalReport::UPDATE, ReportDesk::UPDATE, TaskDesk::UPDATE] as $key) {
            $row = Update::query()->firstOrNew(['key' => $key], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
            $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        }

        $this->updates->forget();
        $wound = InfectionKind::query()->firstOrCreate(['name' => 'Example: infection of a wound'], ['least' => 5, 'days' => 14, 'report' => 0, 'active' => true]);
        $today = $country->today();
        [$file, $number] = [(int) Patient::query()->max('file_number'), (int) Stay::query()->max('number')];
        $sick = 0;

        foreach (self::WARDS as $name => [$beds, $many, $year, $years, $nights, $planned, $wait]) {
            $ward = Ward::query()->where('name', $name)->sole();
            $people = [];

            for ($i = 0; $i < $many; $i++) {
                $file++;
                $people[] = Patient::create(['file_number' => $file, 'first_name' => 'Example', 'last_name' => "Number {$file}", 'birth_date' => sprintf('%d-%02d-%02d', $year + $i * 7 % $years, $i % 12 + 1, $i % 28 + 1), 'id_kind' => 'none', 'sex' => $name === 'Mothers' || $i % 2 === 0 ? 'female' : 'male', 'payer' => 'cash', 'birth_mark' => "h{$file}", 'name_marks' => '{}', 'seconds' => 30, 'registered_by' => $owner->id])->id;
            }

            $n = 0;

            foreach (Bed::query()->where('ward_id', $ward->id)->orderBy('created_at')->orderBy('id')->limit($beds)->get()->values() as $b => $bed) {
                // The last two weeks belong to the people of DemoWards.
                for ($day = $today->copy()->subDays(430 - $b * 2); $day->lt($today->copy()->subDays(20)); $day->addDays($stays + 1 + $n % 3)) {
                    $stays = $nights + $n * 5 % 4;
                    $in = $day->copy()->setTime(9 + $n % 8, $n * 13 % 60)->utc();
                    $ready = $day->copy()->addDays($stays)->setTime(9, 0)->utc();
                    $gone = $ready->copy()->addMinutes(70 + $n * 37 % 260);
                    // The wait got shorter during the year.
                    $asked = $in->copy()->subMinutes((int) ($wait * (0.6 + $n * 11 % 17 / 10) * ($day->gt($today->copy()->subDays(150)) ? 0.7 : 1)));
                    $who = $people[$n % $many];
                    $number++;
                    $stay = Stay::create(['number' => $number, 'patient_id' => $who, 'state' => 'gone', 'way' => 'home', 'ward_id' => $ward->id, 'why' => 'Made-up reason. Nobody real is behind it.', 'asked_by' => $owner->id, 'asked_at' => $asked, 'in_by' => $owner->id, 'in_at' => $in, 'ready_by' => $owner->id, 'ready_at' => $ready, 'ended_by' => $owner->id, 'ended_at' => $gone, 'key' => (string) str()->uuid()]);
                    BedTime::create(['stay_id' => $stay->id, 'patient_id' => $who, 'bed_id' => $bed->id, 'from_at' => $in, 'until_at' => $gone, 'given_by' => $owner->id, 'freed_by' => $owner->id]);
                    $n * 7 % 10 < $planned && StayPlan::create(['patient_id' => $who, 'day' => $day->toDateString(), 'nights' => $stays, 'why' => 'Made-up reason.', 'state' => 'here', 'stay_id' => $stay->id, 'made_by' => $owner->id, 'ended_by' => $owner->id, 'ended_at' => $in, 'key' => (string) str()->uuid()]);

                    // Ward B: many more than luck explains.
                    if ($name !== 'Mothers' && $n % ($name === 'Ward B' ? 5 : 23) === 3) {
                        $sick++;
                        Infection::create(['kind_id' => $wound->id, 'patient_id' => $who, 'who' => 'patient', 'began_on' => $day->copy()->addDays(1)->toDateString(), 'sure' => true, 'from' => $sick % 9 === 0 ? 'unknown' : 'here', 'place' => $name, 'apart' => false, 'words' => null, 'report' => 0, 'over_on' => $day->copy()->addDays(9)->toDateString(), 'made_by' => $owner->id, 'key' => (string) str()->uuid()]);
                    }

                    $n++;
                }
            }

            $this->nights($ward, $today, $country);
        }

        HospitalGoal::create(['kind' => 'bed', 'minutes' => 60, 'made_by' => $owner->id]);
        HospitalGoal::create(['kind' => 'going', 'minutes' => 120, 'made_by' => $owner->id]);
    }

    /** Counted for half a year, with six nights when the program did not run. */
    private function nights(Ward $ward, Carbon $today, Country $country): void
    {
        $beds = Bed::query()->where('ward_id', $ward->id)->pluck('id');
        $times = BedTime::query()->whereIn('bed_id', $beds)->get(['id', 'from_at', 'until_at']);

        for ($ago = 200; $ago > 0; $ago--) {
            $day = $today->copy()->subDays($ago);
            $midnight = Carbon::parse($day->copy()->addDay()->toDateString(), $country->timezone)->utc();

            if ($ago < 40 || $ago > 45) {
                $taken = $times->filter(fn (BedTime $t): bool => $t->from_at <= $midnight && ($t->until_at === null || $t->until_at > $midnight))->count();
                WardNight::create(['ward_id' => $ward->id, 'day' => $day->toDateString(), 'beds' => $beds->count(), 'shut' => min(1, $beds->count() - $taken), 'taken' => $taken, 'created_at' => $midnight]);
            }
        }
    }
}
