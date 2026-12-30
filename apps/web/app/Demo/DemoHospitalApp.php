<?php

declare(strict_types=1);

namespace App\Demo;

use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\HospitalApp\AppRules;
use App\HospitalDay\PatientNeed;
use App\HospitalDay\RoundQuestion;
use App\Identity\Account;
use App\Identity\Phone;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Updates\Update;
use App\Updates\Updates;
use App\Wards\Stay;
use App\Wards\StayAnswer;
use App\Wards\StayForm;
use App\Wards\StayPaper;
use App\Wards\StayPlan;
use App\Wards\StayThing;
use Illuminate\Support\Facades\DB;

/** Eight weeks of patients with the app. All of them are invented. After DemoComing and DemoHospitalDay. */
final readonly class DemoHospitalApp
{
    /** Name, last name, form filled, papers answered, bag ticked */
    private const array PEOPLE = [['Thandi', 'Made-up', true, true, false], ['Johan', 'Made-up', true, false, false], ['Aisha', 'Made-up', true, true, true], ['Bongani', 'Made-up', false, false, false], ['Lerato', 'Made-up', true, true, false], ['Pieter', 'Made-up', true, true, true]];

    public function __construct(private Updates $updates, private PatientBook $patients) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => AppRules::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $papers = StayPaper::query()->where('active', true)->pluck('id');
        $thing = StayThing::query()->where('active', true)->value('id');
        $people = [];

        foreach (self::PEOPLE as [$first, $last]) {
            $person = Account::forPhone(Phone::from('0839'.random_int(100_000, 999_999)))->people()->firstOrCreate(['relation' => 'self'], ['first_name' => $first, 'last_name' => $last, 'birth_date' => '1980-01-01']);
            $file = $this->patients->register(new PatientDetails($first, $last, '1980-01-01', 'female', 'none', null, null, 'cash', null, null), [], 40, $owner);
            CareLink::create(['person_id' => $person->id, 'for_centre_id' => $centre->id, 'patient_id' => $file->id, 'checked_at' => now(), 'sees_all' => true]);
            $people[] = $file->id;
        }

        $monday = $country->today()->startOfWeek();

        foreach (range(1, 7) as $ago) {
            foreach (self::PEOPLE as $i => [, , $form, $paper, $bag]) {
                // The number of people grows from week to week.
                if ($i > 7 - $ago) {
                    continue;
                }

                $plan = StayPlan::create(['patient_id' => $people[$i], 'day' => $monday->copy()->subWeeks($ago)->addDays($i)->toDateString(), 'time' => '08:00', 'nights' => 1, 'why' => 'Made-up reason. Nobody real is behind it.', 'state' => 'here', 'made_by' => $owner->id, 'key' => (string) str()->uuid()]);
                StayForm::create(['plan_id' => $plan->id, 'health' => null, 'about' => null, 'packed' => $bag && $thing !== null ? [$thing] : [], 'filled_at' => $form ? now()->subWeeks($ago) : null]);

                foreach ($paper ? $papers : [] as $id) {
                    StayAnswer::create(['plan_id' => $plan->id, 'paper_id' => $id, 'answer' => true, 'by' => 'Somebody invented']);
                }
            }
        }

        $stays = Stay::query()->where('state', 'in')->orderBy('in_at')->orderBy('id')->limit(3)->get()->all();

        // Kind, how many weeks ago, minutes until somebody came
        foreach ($stays === [] ? [] : [['water', 1, 8], ['water', 1, 14], ['water', 2, 9], ['water', 3, 22], ['toilet', 1, 6], ['toilet', 2, 11], ['toilet', 4, 5], ['pain', 1, 4], ['pain', 3, 7], ['warm', 5, 30], ['talk', 2, 300], ['talk', 4, 90], ['worse', 6, 3]] as $n => [$kind, $ago, $minutes]) {
            $s = $stays[$n % count($stays)];
            $at = now()->subWeeks($ago)->subHours($n);
            $need = new PatientNeed(['stay_id' => $s->id, 'patient_id' => $s->patient_id, 'key' => (string) str()->uuid(), 'kind' => $kind, 'words' => null, 'by' => 'Somebody invented', 'coming_by' => $owner->id, 'coming_at' => $at->copy()->addMinutes($minutes), 'done_by' => $owner->id, 'done_at' => $at->copy()->addMinutes($minutes + 5)]);
            $need->created_at = $at;
            $need->save();
        }

        foreach ($stays === [] ? [] : [[1, 3], [1, 20], [2, 5], [3, 30], [5, 2]] as $n => [$ago, $hours]) {
            $s = $stays[$n % count($stays)];
            $at = now()->subWeeks($ago)->subHours($n);
            $q = new RoundQuestion(['stay_id' => $s->id, 'patient_id' => $s->patient_id, 'key' => (string) str()->uuid(), 'words' => 'Made-up example: when may I walk again?', 'by' => 'Somebody invented', 'answer' => 'Made-up example: we look tomorrow.', 'answered_by' => $owner->id, 'answered_at' => $at->copy()->addHours($hours)]);
            $q->created_at = $at;
            $q->save();
        }
    }
}
