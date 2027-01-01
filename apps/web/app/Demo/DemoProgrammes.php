<?php

declare(strict_types=1);

namespace App\Demo;

use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\HomeCare\HomeCare;
use App\Identity\Account;
use App\Identity\Person;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Programmes\CarePlan;
use App\Programmes\PlanStep;
use App\Programmes\ProgrammeBook;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Made-up patients on care programmes: some due, some late, one after the other done. */
final readonly class DemoProgrammes
{
    public function __construct(private Updates $updates, private ProgrammeBook $book, private PatientBook $patients) {}

    /** @param  string  $phone  Of a mother with a baby, who sees it in her app. Empty: nobody */
    public function fill(Centre $centre, StaffMember $owner, Country $country, string $phone): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");

        foreach ([ProgrammeBook::UPDATE, HomeCare::UPDATE] as $key) {
            $row = Update::query()->firstOrNew(['key' => $key], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
            $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        }

        $this->updates->forget();
        $today = $country->today();
        $all = Patient::query()->get()->keyBy(fn (Patient $p): string => $p->first_name);
        $start = fn (Patient $p, string $kind, string $base = '', array $months = [], string $by = 'patient'): CarePlan => $this->book->start($p, $kind, $base, $months, ['by' => $by, 'because' => ''], true, true, $country, $owner);

        // Regular care that runs for half a year. Two of them are late now.
        foreach ([['Bongani', 'Mthembu', '1958-05-21', 'male', Phone::demo('0121')], ['Grace', 'Naidoo', '1949-10-02', 'female', Phone::demo('0122')]] as [$first, $last, $born, $sex, $number]) {
            // Without a visit, so somebody has to call.
            $all[$first] = $this->patients->register(new PatientDetails($first, $last, $born, $sex, 'none', null, $number, 'cash', null, 'yes'), [], 40, $owner);
        }

        foreach ([['Grace', 'sugar', 'visit', 75], ['Bongani', 'pressure', 'visit', 20], ['Sipho', 'pressure', 'visit', 6], ['Lerato', 'pressure', 'visit', -20], ['Ayesha', 'sugar', 'visit', -9]] as [$name, $kind, $step, $late]) {
            $plan = $start($all[$name], $kind, '', ['visit' => 1]);
            $open = PlanStep::query()->where(['plan_id' => $plan->id, 'position' => 0])->sole();

            for ($i = 5; $i > 0; $i--) {
                $due = $today->copy()->subDays($late + 30)->subMonthsNoOverflow($i);
                $on = $due->copy()->addDays($i === 3 ? 41 : 4);
                PlanStep::query()->forceCreate(['plan_id' => $plan->id, 'patient_id' => $plan->patient_id, 'position' => 0, 'name' => $step, 'every' => 1, 'from_on' => $due->copy()->subDays(14)->toDateString(), 'due_on' => $due->toDateString(), 'late_on' => $due->copy()->addDays(30)->toDateString(), 'state' => 'done', 'done_on' => $on->toDateString(), 'done_by' => $owner->id, 'result' => ['words' => '', 'doses' => []], 'created_at' => $due->copy()->subMonth()->utc()]);
            }

            $due = $today->copy()->subDays($late + 30);
            $open->update(['from_on' => $due->copy()->subDays(14)->toDateString(), 'due_on' => $due->toDateString(), 'late_on' => $due->copy()->addDays(30)->toDateString()]);
        }

        $start($all['Nomsa'], 'pregnancy', $today->copy()->addDays(74)->toDateString());

        foreach ([['Amo', 'Dube', 45, 'female'], ['Themba', 'Zulu', 200, 'male']] as $i => [$first, $last, $days, $sex]) {
            $child = $this->patients->register(new PatientDetails($first, $last, $today->copy()->subDays($days)->toDateString(), $sex, 'none', null, $phone !== '' && $i === 0 ? (string) Phone::from($phone) : Phone::demo('0120'), 'cash', null, 'yes'), [], 40, $owner);
            $plan = $start($child, 'vaccines', by: 'parent');

            if ($i !== 0) {
                continue;
            }

            // The first vaccines stand in the booklet.
            $born = Carbon::parse($child->birth_date)->toDateString();
            $birth = PlanStep::query()->where(['plan_id' => $plan->id, 'position' => 0])->sole();
            $before = ['how' => 'before', 'day' => $born, 'batch' => '', 'stock' => null, 'why' => ''];
            $this->book->done($birth, $born, '', ['bcg' => $before, 'opv0' => $before], '', (string) str()->uuid(), $country, $owner);
            $this->book->booklet($plan, $owner);

            if ($phone !== '') {
                $account = Account::forPhone(Phone::from($phone));
                $account->people()->firstOrCreate(['relation' => 'self'], ['first_name' => 'Zanele', 'last_name' => 'Dube', 'birth_date' => '1991-04-17']);
                $person = $account->people()->get()->first(fn (Person $p): bool => $p->first_name === $first) ?? $account->people()->create(['first_name' => $first, 'last_name' => $last, 'birth_date' => $born, 'relation' => 'child']);
                CareLink::create(['person_id' => $person->id, 'for_centre_id' => $centre->id, 'patient_id' => $child->id, 'checked_at' => now(), 'sees_all' => true]);
            }
        }
    }
}
