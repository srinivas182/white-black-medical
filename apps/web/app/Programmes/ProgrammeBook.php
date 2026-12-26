<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Activity\ActivityLog;
use App\Care\CareBook;
use App\Care\Treatment;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\Visit;
use App\Patients\Patient;
use App\Refusal;
use App\Shelf\ShelfStock;
use Illuminate\Support\Carbon;

/**
 * Puts a patient on a programme and writes down what became of each step. Reminds, but decides nothing about health.
 *
 * @phpstan-import-type Dose from PlanStep
 */
final readonly class ProgrammeBook
{
    public const string UPDATE = 'programmes';

    public const int ADULT_YES_FROM = 12;

    public function __construct(private ProgrammeRules $rules, private ActivityLog $log, private CareBook $care) {}

    /**
     * @param  array<string, int>  $months  How often, for regular care
     * @param  array{by: string, because: string}  $agreed
     */
    public function start(Patient $patient, string $kind, string $base, array $months, array $agreed, bool $remind, bool $inApp, Country $country, StaffMember $me): CarePlan
    {
        if ($this->rules->approved() === null && app()->isProduction()) {
            throw new Refusal('No doctor or nurse has read and agreed to these programmes yet. HQ has to finish that first.');
        }

        // Two people at the same time make one plan.
        Patient::query()->whereKey($patient->id)->lockForUpdate()->firstOrFail();
        $about = $this->rules->kinds[$kind] ?? throw new Refusal('Choose a programme.');

        if (CarePlan::query()->whereIn('patient_id', CareBook::files($patient))->where('state', 'on')->get()->contains(fn (CarePlan $p): bool => $p->kind === $kind)) {
            throw new Refusal("{$patient->first_name} is on this programme already.");
        }

        $today = $country->today()->toDateString();
        $base = $kind === 'vaccines' ? $patient->birth_date : (isset($about['tasks']) ? $today : $base);
        $this->checkBase($patient, $kind, $base, $today);
        $this->checkYes($patient, $agreed, $today);
        $plan = CarePlan::create([
            'patient_id' => $patient->id, 'kind' => $kind, 'base' => $base, 'agreed' => $agreed, 'version' => $this->rules->version(), 'remind' => $remind, 'in_app' => $inApp, 'ready' => true, 'started_by' => $me->id,
        ]);

        foreach ($about['steps'] ?? [] as $i => $step) {
            $row = [...$this->days($base, $step), 'position' => $i, 'name' => $step['key']];
            // A visit that was over before the programme began was never missed here. A vaccine is another thing: it can be caught up.
            $kind !== 'vaccines' && $row['late_on'] < $today && $row['state'] = 'gone';
            PlanStep::create([...$row, 'plan_id' => $plan->id, 'patient_id' => $patient->id]);
        }

        foreach ($about['tasks'] ?? [] as $i => $task) {
            $every = $months[$task['key']] ?? $task['first'];
            in_array($every, $task['months'], true) || throw new Refusal('Choose how often from the list.');
            $this->repeat($plan, $i, $task['key'], $every, $today);
        }

        // Without the booklet we would remind of vaccines that the child had long ago.
        $kind === 'vaccines' && $plan->steps()->where('due_on', '<', $today)->exists() && $plan->update(['ready' => false]);
        $this->line($plan, null, 'started', "Version {$this->rules->version()}", $me);
        $this->log->centre($me, 'plan.started', ['person' => $patient->name()], patientId: $patient->id);

        return $plan;
    }

    /** Somebody copied the booklet, so what is still open is really open. */
    public function booklet(CarePlan $plan, StaffMember $me): void
    {
        $this->on($plan);
        $plan->update(['ready' => true]);
        $this->line($plan, null, 'booklet', '', $me);
    }

    /**
     * @param  array<string, array{how: string, day: ?string, batch: string, stock: ?string, why: string}>  $doses
     */
    public function done(PlanStep $step, string $day, string $words, array $doses, string $because, string $key, Country $country, StaffMember $me): void
    {
        $plan = $this->on($step->plan);
        $step = $this->open($step);
        $today = $country->today()->toDateString();
        $about = $this->rules->step($plan->kind, $step->name);
        $day <= $today || throw new Refusal('This day is still to come.');
        $wanted = $step->result['only'] ?? $about['doses'] ?? [];
        $treatment = null;
        $again = [];

        if ($wanted !== []) {
            // Ill today, or none in the fridge: the child still needs it.
            $again = array_values(array_filter($wanted, fn (string $k): bool => ($doses[$k]['how'] ?? '') === 'not' && in_array($doses[$k]['why'], $this->rules->comesBack(), true)));
            [$doses, $used] = $this->vaccines($plan, $step, $wanted, $doses, $because, $today);
            $here = array_filter($doses, fn (array $d): bool => $d['how'] === 'here');

            if ($here !== []) {
                $typed = array_diff_key($here, $used);
                $this->care->treat($plan->patient, null, 'Vaccines: '.implode(', ', array_map(fn (string $k): string => $this->rules->doses[$k]['title'], array_keys($here))), array_map(fn (string $k): array => ['name' => $this->rules->doses[$k]['title'], 'count' => 1, 'batch' => $here[$k]['batch']], array_keys($typed)), $key, $country, $me, array_values($used));
                $treatment = Treatment::query()->where('key', $key)->firstOrFail()->id;
            }

            // The day of the visit: the last vaccine of it.
            $days = array_filter(array_column($doses, 'day'));
            $day = $days === [] ? $today : max($days);
        } else {
            $doses = [];
        }

        $step->update(['state' => 'done', 'done_on' => $day, 'done_by' => $me->id, 'result' => ['words' => implode(' ', array_filter([$because, $words])), 'doses' => $doses, ...(isset($step->result['only']) ? ['only' => $step->result['only']] : [])], 'treatment_id' => $treatment]);
        $step->every > 0 && $this->repeat($plan, $step->position, $step->name, $step->every, $day);

        if ($again !== []) {
            $due = $country->today()->addDays($this->rules->number('againAfterDays'))->toDateString();
            PlanStep::create(['plan_id' => $plan->id, 'patient_id' => $plan->patient_id, 'position' => $step->position, 'name' => $step->name, 'from_on' => $due, 'due_on' => $due, 'late_on' => Carbon::parse($due)->addDays(14)->toDateString(), 'result' => ['words' => '', 'doses' => [], 'only' => $again]]);
        }

        $this->line($plan, $step, 'done', $about['title'], $me);
        $this->log->centre($me, 'plan.done', ['person' => $plan->patient->name()], patientId: $plan->patient_id);
        $this->finish($plan);
    }

    /** A wrong tap. The line stays, and what was given is taken back in the treatments too. */
    public function back(PlanStep $step, string $why, StaffMember $me): void
    {
        $plan = $step->plan;
        // The last step closed the programme by itself. Taking it back opens it again.
        $plan->state === 'ended' && ($plan->ended['why'] ?? '') === 'finished' && $plan->ended_at?->gt(now()->subDays(30)) && $plan->update(['state' => 'on', 'ended' => null, 'ended_at' => null]);
        $this->on($plan);
        $step = PlanStep::query()->lockForUpdate()->findOrFail($step->id);
        in_array($step->state, ['done', 'skip'], true) || throw new Refusal('There is nothing to take back.');

        // The next one of a row, or the one for what was missing.
        $next = PlanStep::query()->where(['plan_id' => $plan->id, 'position' => $step->position])->where('state', '!=', 'gone')->where('created_at', '>=', $step->created_at)->whereKeyNot($step->id)->where('due_on', '>', $step->due_on)->orderBy('due_on')->get();

        if ($next->isNotEmpty()) {
            $next->contains(fn (PlanStep $s): bool => $s->state !== 'open') && throw new Refusal('A later step is done already. Take that one back first.');
            PlanStep::query()->whereKey($next->modelKeys())->update(['state' => 'gone']);
        }

        $step->treatment_id !== null && $this->care->undo($step->treatment_id, $plan->patient, $why, $me);
        $step->update(['state' => 'open', 'done_on' => null, 'done_by' => null, 'result' => isset($step->result['only']) ? ['words' => '', 'doses' => [], 'only' => $step->result['only']] : null, 'treatment_id' => null]);
        $this->line($plan, $step, 'back', $why, $me);
    }

    public function skip(PlanStep $step, string $why, Country $country, StaffMember $me): void
    {
        $plan = $this->on($step->plan);
        $step = $this->open($step);
        $step->update(['state' => 'skip', 'done_by' => $me->id, 'result' => ['words' => $why, 'doses' => []]]);
        $step->every > 0 && $this->repeat($plan, $step->position, $step->name, $step->every, max($step->due_on, $country->today()->toDateString()));
        $this->line($plan, $step, 'skipped', $why, $me);
        $this->finish($plan);
    }

    public function move(PlanStep $step, string $day, string $why, Country $country, StaffMember $me): void
    {
        $plan = $this->on($step->plan);
        $step = $this->open($step);
        $day >= $country->today()->toDateString() || throw new Refusal('Choose a day that is still to come.');
        $day <= $country->today()->addYears(2)->toDateString() || throw new Refusal('This is more than two years away. Check the day.');
        $window = (int) Carbon::parse($step->due_on)->diffInDays(Carbon::parse($step->late_on));
        $early = (int) Carbon::parse($step->from_on)->diffInDays(Carbon::parse($step->due_on));
        $step->update(['from_on' => Carbon::parse($day)->subDays($early)->toDateString(), 'due_on' => $day, 'late_on' => Carbon::parse($day)->addDays($window)->toDateString(), 'told' => 0, 'told_at' => null]);
        $this->line($plan, $step, 'moved', 'To '.Carbon::parse($day)->format('j F Y').". {$why}", $me);
    }

    /** The birth date in the file was wrong, or the scan gave another day of birth. Only open steps move. */
    public function recount(CarePlan $plan, string $base, Country $country, StaffMember $me): void
    {
        $this->on($plan);
        $steps = $this->rules->kinds[$plan->kind]['steps'] ?? throw new Refusal('This programme does not count from one day.');
        $base = $plan->kind === 'vaccines' ? $plan->patient->birth_date : $base;
        $this->checkBase($plan->patient, $plan->kind, $base, $country->today()->toDateString());
        $old = $plan->base;
        $plan->update(['base' => $base]);

        foreach ($plan->steps()->where('state', 'open')->get() as $step) {
            $about = array_find($steps, fn (array $s): bool => $s['key'] === $step->name);
            $about === null || $step->update([...$this->days($base, $about), 'told' => 0, 'told_at' => null]);
        }

        $this->line($plan, null, 'counted', 'From '.Carbon::parse($base)->format('j F Y').', before '.Carbon::parse($old)->format('j F Y'), $me);
    }

    public function call(CarePlan $plan, string $result, string $words, StaffMember $me): void
    {
        $this->on($plan);
        $title = $this->rules->calls()[$result] ?? throw new Refusal('Choose what came of it.');
        $this->line($plan, null, 'called', implode('. ', array_filter([$title, $words])), $me);
    }

    public function phone(CarePlan $plan, bool $remind, bool $inApp, StaffMember $me): void
    {
        $this->on($plan);
        $plan->update(['remind' => $remind, 'in_app' => $inApp]);
        $this->line($plan, null, 'phone', ($remind ? 'Reminders on' : 'No reminders').', '.($inApp ? 'stands in the app' : 'not in the app'), $me);
    }

    /**
     * Ends at once: no reminder goes out after this, also not for visits that belong to it.
     *
     * @return list<string> Booked visits that a person has to look at
     */
    public function stop(CarePlan $plan, string $why, string $words, Country $country, StaffMember $me): array
    {
        $this->on($plan);
        $reason = $this->rules->stops($plan->kind)[$why] ?? throw new Refusal('Choose why it stops.');
        $quiet = $reason['quiet'] ?? false;
        $plans = $why === 'died' ? CarePlan::query()->whereIn('patient_id', CareBook::files($plan->patient))->where('state', 'on')->lockForUpdate()->get()->all() : [$plan];

        foreach ($plans as $p) {
            $p->update(['state' => 'ended', 'ended' => ['why' => $why, 'words' => $words], 'ended_at' => now()]);
            PlanStep::query()->where(['plan_id' => $p->id, 'state' => 'open'])->update(['state' => 'gone']);
            $this->line($p, null, 'ended', implode('. ', array_filter([$reason['title'], $words])), $me);
        }

        $this->log->centre($me, 'plan.ended', ['person' => $plan->patient->name()], patientId: $plan->patient_id);
        $ahead = Visit::query()->whereIn('patient_id', CareBook::files($plan->patient))->where('state', 'booked')->where('starts_at', '>', now())->orderBy('starts_at')->get();
        // A message about a visit for a pregnancy that ended would hurt. A person calls instead.
        $quiet && Visit::query()->whereKey($ahead->modelKeys())->whereNull('reminded_at')->update(['reminded_at' => now()]);

        return array_values($ahead->map(fn (Visit $v): string => $v->starts_at->copy()->setTimezone($country->timezone)->format('j F, H:i'))->all());
    }

    /**
     * What a child has had, over all steps.
     *
     * @return array<string, string> Day per dose
     */
    public function given(CarePlan $plan, ?string $without = null): array
    {
        $days = [];

        foreach ($plan->steps()->where('state', 'done')->get() as $step) {
            foreach ($step->id === $without ? [] : ($step->result['doses'] ?? []) as $key => $dose) {
                $dose['day'] === null || $days[$key] = $dose['day'];
            }
        }

        return $days;
    }

    /**
     * @param  list<string>  $wanted
     * @param  array<string, array{how: string, day: ?string, batch: string, stock: ?string, why: string}>  $said
     * @return array{array<string, Dose>, array<string, array{stock: string, count: int}>}
     */
    private function vaccines(CarePlan $plan, PlanStep $step, array $wanted, array $said, string $because, string $today): array
    {
        $birth = $plan->patient->birth_date;
        $birth === $plan->base || throw new Refusal('The birth date in the file is another one now. Count the days again first.');
        $given = $this->given($plan, $step->id);
        $now = [];

        foreach ($wanted as $key) {
            $d = $said[$key] ?? throw new Refusal('Say for each vaccine what became of it.');
            $day = $d['how'] === 'here' ? $today : ($d['how'] === 'before' ? $d['day'] : null);

            if ($d['how'] === 'before' && ($day === null || $day > $today || $day < $birth)) {
                throw new Refusal("Look at the day of {$this->rules->doses[$key]['title']}. It must be after the birth and not in the future.");
            }

            $day === null || $given[$key] = $day;
            $now[$key] = ['how' => $d['how'], 'day' => $day, 'batch' => $d['batch'], 'why' => $d['how'] === 'not' ? ($this->rules->whys()[$d['why']] ?? throw new Refusal('Say why it was not given.')) : ''];
        }

        $used = [];

        foreach ($now as $key => $dose) {
            // What was given long ago is copied as it was. Only what we give now has to fit.
            if ($dose['how'] !== 'here') {
                continue;
            }

            $fits = $this->rules->fits($key, $birth, $today, $given);
            $fits['stop'] !== null && throw new Refusal($fits['stop']);
            $fits['ask'] !== null && mb_strlen($because) < 5 && throw new Refusal("{$fits['ask']} If it has to be today, write down why.");
            $stock = $said[$key]['stock'];

            if ($stock !== null) {
                $used[$key] = ['stock' => $stock, 'count' => 1];
                $now[$key]['batch'] = ShelfStock::query()->findOrFail($stock)->batch;
            }

            $stock !== null || $dose['batch'] !== '' || throw new Refusal("Type the batch of {$this->rules->doses[$key]['title']}. Without it nobody is found when a batch is called back.");
        }

        return [$now, $used];
    }

    private function checkBase(Patient $patient, string $kind, string $base, string $today): void
    {
        $days = (int) Carbon::parse($today)->diffInDays(Carbon::parse($base), false);

        match (true) {
            in_array($kind, ['pregnancy', 'afterbirth'], true) && $patient->sex === 'male' => throw new Refusal('The file says that this patient is a man. Look if it is the right file.'),
            $kind === 'pregnancy' && ($days > 280 || $days < -21) => throw new Refusal('This day of birth cannot be right. It lies at most 40 weeks ahead.'),
            $kind === 'afterbirth' && ($days > 0 || $days < -56) => throw new Refusal('The birth was today or in the last 8 weeks. Check the day.'),
            $kind === 'vaccines' && Carbon::parse($base)->diffInYears(Carbon::parse($today)) >= 13 => throw new Refusal('This programme is for children up to 12 years. Check the birth date in the file.'),
            default => null,
        };
    }

    /** @param  array{by: string, because: string}  $agreed */
    private function checkYes(Patient $patient, array $agreed, string $today): void
    {
        $young = Carbon::parse($patient->birth_date)->diffInYears(Carbon::parse($today)) < self::ADULT_YES_FROM;

        match (true) {
            $young && $agreed['by'] === 'patient' => throw new Refusal('A child under 12 cannot say yes alone. Ask the parent or guardian.'),
            ! $young && $agreed['by'] !== 'patient' && mb_strlen($agreed['because']) < 5 => throw new Refusal("{$patient->first_name} can say yes alone. If not, write down why somebody else does."),
            default => null,
        };
    }

    /**
     * @param  array{at: array{int, string}, early: int, late: int, ...}  $step
     * @return array{from_on: string, due_on: string, late_on: string}
     */
    private function days(string $base, array $step): array
    {
        $due = ProgrammeRules::day($base, $step['at']);

        return ['from_on' => Carbon::parse($due)->subDays($step['early'])->toDateString(), 'due_on' => $due, 'late_on' => Carbon::parse($due)->addDays($step['late'])->toDateString()];
    }

    private function repeat(CarePlan $plan, int $position, string $name, int $every, string $after): void
    {
        PlanStep::create([...$this->days($after, ['at' => [$every, 'months'], ...$this->rules->regular()]), 'plan_id' => $plan->id, 'patient_id' => $plan->patient_id, 'position' => $position, 'name' => $name, 'every' => $every]);
    }

    private function on(CarePlan $plan): CarePlan
    {
        CarePlan::query()->lockForUpdate()->findOrFail($plan->id)->state === 'on' || throw new Refusal('This programme has ended. Look at the page again.');

        return $plan;
    }

    private function open(PlanStep $step): PlanStep
    {
        $now = PlanStep::query()->lockForUpdate()->findOrFail($step->id);
        $now->state === 'open' || throw new Refusal('Somebody has written this down already. Look at the page again.');

        return $now;
    }

    private function finish(CarePlan $plan): void
    {
        if (! $plan->steps()->where('state', 'open')->exists()) {
            $plan->update(['state' => 'ended', 'ended' => ['why' => 'finished', 'words' => 'All steps are done'], 'ended_at' => now()]);
        }
    }

    private function line(CarePlan $plan, ?PlanStep $step, string $kind, string $words, StaffMember $me): void
    {
        PlanLine::create(['plan_id' => $plan->id, 'step_id' => $step?->id, 'kind' => $kind, 'words' => $words, 'actor' => $me->name]);
    }
}
