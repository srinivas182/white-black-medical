<?php

declare(strict_types=1);

namespace App\Wards;

use App\Access\Ability;
use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\OwnPart\LikelyCost;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Specialists\SpecialistBook;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Who comes, who is ready, and what is missing.
 *
 * @phpstan-type State array{form: bool, papers: int, no: int, ready: bool}
 */
final readonly class PlanReport
{
    public function __construct(private SpecialistBook $people, private PatientBook $patients, private LikelyCost $likely, private WardGate $gate) {}

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $plans = StayPlan::query()->with('patient')->where('state', 'planned')->orderBy('day')->orderBy('time')->orderBy('id')->limit(300)->get();
        $all = $plans->count();
        $plans = $plans->filter(fn (StayPlan $p): bool => $this->gate->shows($centre, $me, $p->ward_id))->values();
        $states = $this->states($plans->modelKeys());
        $wards = Ward::query()->pluck('name', 'id');
        $costs = StayCost::query()->whereIn('plan_id', $plans->modelKeys())->distinct()->pluck('plan_id')->flip();
        $inApp = $this->inApp(array_values($plans->pluck('patient_id')->all()));
        $rows = array_values($plans->map(fn (StayPlan $p): array => [
            'id' => $p->id, 'name' => $p->patient->name(), 'number' => $p->patient->file_number, 'day' => $p->day, 'time' => $p->time === null ? null : substr($p->time, 0, 5), 'days' => (int) $today->diffInDays(Carbon::parse($p->day, $country->timezone)),
            'ward' => $p->ward_id === null ? null : $wards[$p->ward_id], ...$states[$p->id], 'cost' => $costs->has($p->id), 'inApp' => $inApp->has($p->patient_id), 'told' => $p->told_at !== null,
        ])->all());
        $days = array_map(fn (int $n): Carbon => $today->copy()->addDays($n), range(0, 13));

        return [
            'rows' => $rows, 'elsewhere' => $all - count($rows), 'today' => $today->toDateString(), 'can' => $this->can($me),
            'chart' => ['labels' => array_map(fn (Carbon $d): string => $d->format('j M'), $days), 'ready' => array_map(fn (Carbon $d): int => count(array_filter($rows, fn (array $r): bool => $r['day'] === $d->toDateString() && $r['ready'])), $days), 'open' => array_map(fn (Carbon $d): int => count(array_filter($rows, fn (array $r): bool => $r['day'] === $d->toDateString() && ! $r['ready'])), $days)],
            'papers' => StayPaper::query()->where('active', true)->count(), 'things' => StayThing::query()->where('active', true)->count(),
        ];
    }

    /** @return array<string, mixed> */
    public function create(string $find, ?string $patient, Centre $centre): array
    {
        $line = fn (Patient $p): array => ['id' => $p->id, 'name' => $p->name(), 'number' => $p->file_number, 'born' => $p->birth_date];
        $who = $patient === null ? null : Patient::query()->find($patient);

        return [
            'find' => $find, 'found' => $find === '' || $who !== null ? [] : array_values($this->patients->find($find, $centre->country)->map($line)->all()), 'patient' => $who === null ? null : $line($who),
            'wards' => array_values(Ward::query()->where('active', true)->orderBy('name')->get()->map(fn (Ward $w): array => ['id' => $w->id, 'name' => $w->name])->all()),
            'doctors' => array_values(StaffMember::query()->where('status', 'active')->get()->filter(fn (StaffMember $m): bool => $m->may(Ability::AskStay))->toBase()->sortBy(fn (StaffMember $m): string => mb_strtolower($m->name))->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all()),
            'today' => Country::of($centre->country)->today()->toDateString(),
        ];
    }

    /** @return array<string, mixed> */
    public function file(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $p = StayPlan::query()->with('patient')->findOrFail($id);
        $this->people->read('coming', $p->patient, $me);
        $names = StaffMember::query()->pluck('name', 'id');
        $form = StayForm::query()->where('plan_id', $p->id)->first();
        $answers = StayAnswer::query()->where('plan_id', $p->id)->orderByDesc('id')->get();
        // Papers that count now, and older ones that somebody answered for this day.
        $papers = StayPaper::query()->where('active', true)->orWhereIn('id', $answers->pluck('paper_id'))->orderByDesc('active')->orderBy('place')->orderBy('id')->get();
        $check = $p->patient->payer === 'medical_aid' ? $this->likely->answer($p->patient, $country) : null;
        $reads = $me->may(Ability::ReadStays);

        return [
            'id' => $p->id, 'patient' => $this->people->who($p->patient), 'day' => $p->day, 'time' => $p->time === null ? null : substr($p->time, 0, 5), 'nights' => $p->nights, 'state' => $p->state, 'stay' => $p->stay_id, 'days' => (int) $country->today()->diffInDays(Carbon::parse($p->day, $country->timezone)),
            'ward' => $p->ward_id === null ? null : Ward::query()->whereKey($p->ward_id)->value('name'), 'doctor' => $p->doctor_id === null ? null : ($names[$p->doctor_id] ?? null), 'why' => $reads ? $p->why : null, 'off' => $p->off_words,
            ...$this->states([$p->id])[$p->id], 'health' => $reads ? $form?->health : null, 'about' => $form?->about, 'filled' => $form?->filled_at === null ? null : $this->time($form->filled_at, $country), 'writer' => $form?->written_by === null ? null : (string) ($names[$form->written_by] ?? ''), 'toldBy' => $form?->told_by, 'packed' => count($form->packed ?? []), 'things' => StayThing::query()->where('active', true)->count(),
            'answers' => array_values($papers->map(function (StayPaper $x) use ($answers, $country, $names): array {
                $a = $answers->firstWhere('paper_id', $x->id);

                return ['id' => $x->id, 'title' => $x->title, 'body' => $x->body, 'old' => ! $x->active, 'answer' => $a?->answer, 'by' => $a?->by, 'writer' => $a?->written_by === null ? null : (string) ($names[$a->written_by] ?? ''), 'at' => $a === null ? null : $this->time($a->created_at, $country)];
            })->all()),
            'costs' => array_values(StayCost::query()->where('plan_id', $p->id)->orderByDesc('id')->get()->map(fn (StayCost $c): array => ['id' => $c->id, 'total' => $c->total_cents, 'least' => $c->least_cents, 'most' => $c->most_cents, 'words' => $c->words, 'by' => (string) ($names[$c->made_by] ?? ''), 'at' => $this->time($c->created_at, $country)])->all()),
            'aid' => $p->patient->payer !== 'medical_aid' ? null : ['name' => $p->patient->medical_aid['scheme'] ?? '', 'said' => $check?->day, 'left' => $check?->left_over, 'cents' => $check?->cents],
            'told' => $p->told_at === null ? null : $this->time($p->told_at, $country), 'reminded' => $p->reminded_at === null ? null : $this->time($p->reminded_at, $country), 'can' => $this->can($me), 'today' => $country->today()->toDateString(),
            'bed' => app(BedDesk::class)->on($centre) ? app(BedReport::class)->plan($p, $centre, $me) : null,
            // For somebody without the app. It comes with taking people in.
            'write' => ($me->may(Ability::PlanStays) || $me->may(Ability::AdmitPeople)) && app(AdmissionDesk::class)->on($centre),
        ];
    }

    /** @return array<string, mixed> */
    public function papers(Centre $centre): array
    {
        $country = Country::of($centre->country);

        return [
            'papers' => array_values(StayPaper::query()->where('active', true)->orderBy('place')->orderBy('id')->get()->map(fn (StayPaper $p): array => ['id' => $p->id, 'title' => $p->title, 'body' => $p->body, 'no' => $p->no, 'since' => $this->time($p->created_at, $country)])->all()),
            'things' => array_values(StayThing::query()->where('active', true)->orderBy('place')->orderBy('id')->get()->map(fn (StayThing $t): array => ['id' => $t->id, 'words' => $t->words])->all()),
        ];
    }

    /**
     * Ready is: the form is filled in, and every paper has an answer. A no is an answer too.
     *
     * @param  array<array-key, mixed>  $plans
     * @return array<string, State>
     */
    public function states(array $plans): array
    {
        $papers = StayPaper::query()->where('active', true)->pluck('id')->all();
        $forms = StayForm::query()->whereIn('plan_id', $plans)->whereNotNull('filled_at')->pluck('plan_id')->flip();
        $answers = StayAnswer::query()->whereIn('plan_id', $plans)->whereIn('paper_id', $papers)->orderBy('id')->get(['id', 'plan_id', 'paper_id', 'answer'])->groupBy('plan_id');
        $states = [];

        foreach ($plans as $id) {
            // The last answer counts.
            $of = ($answers->get($id) ?? new Collection)->keyBy('paper_id');
            $missing = count($papers) - $of->count();
            $states[(string) $id] = ['form' => $forms->has($id), 'papers' => $missing, 'no' => $of->filter(fn (StayAnswer $a): bool => ! $a->answer)->count(), 'ready' => $forms->has($id) && $missing === 0];
        }

        return $states;
    }

    /**
     * @param  list<mixed>  $patients
     * @return Collection<array-key, int> Files that an account may open
     */
    private function inApp(array $patients): Collection
    {
        return CareLink::query()->with('person')->whereIn('patient_id', $patients)->where('sees_all', true)->get()->filter(MyStays::sees(...))->pluck('patient_id')->flip()->toBase();
    }

    /** @return array{plan: bool, cost: bool, papers: bool, reads: bool} */
    private function can(StaffMember $me): array
    {
        return ['plan' => $me->may(Ability::PlanStays), 'cost' => $me->may(Ability::CountStays), 'papers' => $me->may(Ability::SetUpWards), 'reads' => $me->may(Ability::ReadStays)];
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
