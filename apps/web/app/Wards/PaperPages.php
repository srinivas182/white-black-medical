<?php

declare(strict_types=1);

namespace App\Wards;

use App\Access\Ability;
use App\Booking\VisitForm;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\Visit;
use App\Look\Looks;
use App\Scripts\Prescription;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The list of a ward for paper, times without network, and the practice of it. */
final readonly class PaperPages
{
    public function __construct(private PaperDesk $desk, private WardGate $gate, private WardRules $rules, private Looks $looks) {}

    /** For the menu: times whose paper is not in the program yet. */
    public function waiting(Centre $centre, StaffMember $me): int
    {
        return $me->may(Ability::UseWardPaper) && $this->desk->on($centre) ? WardGap::query()->whereNull('checked_at')->get(['id', 'ward_id'])->filter(fn (WardGap $g): bool => $this->gate->shows($centre, $me, $g->ward_id))->count() : 0;
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = $this->names();
        $wards = $this->desk->wards($centre, $me);
        $title = $wards->pluck('name', 'id');
        $people = $this->here($wards->pluck('id')->all());
        $prints = WardPrint::query()->whereIn('ward_id', $wards->pluck('id'))->orderByDesc('printed_at')->orderByDesc('id')->limit(200)->get();
        $gaps = WardGap::query()->whereIn('ward_id', $wards->pluck('id'))->orderByRaw('checked_at is not null')->orderByDesc('from_at')->orderByDesc('id')->limit(60)->get();
        $drills = WardDrill::query()->whereIn('ward_id', $wards->pluck('id'))->orderByDesc('day')->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get();
        $rule = WardDrillRule::query()->orderByDesc('created_at')->orderByDesc('id')->first();
        $today = $country->today();

        return [
            'today' => $today->toDateString(), 'now' => now()->setTimezone($country->timezone)->format('Y-m-d\TH:i'),
            'wards' => array_values($wards->map(function (Ward $w) use ($people, $prints, $drills, $rule, $names, $country, $today): array {
                $last = $prints->firstWhere('ward_id', $w->id);
                $drill = $drills->firstWhere('ward_id', $w->id);
                $next = $rule === null ? null : ($drill === null ? $today->toDateString() : Carbon::parse($drill->day)->addDays($rule->days)->toDateString());

                return ['id' => $w->id, 'name' => $w->name, 'people' => ($people->get($w->id) ?? new Collection)->count(), 'printed' => $last === null ? null : ['at' => $this->time($last->printed_at, $country), 'by' => (string) $names->get($last->made_by), 'kept' => $last->way === 'kept'],
                    'drill' => $drill?->day, 'next' => $next, 'due' => $next !== null && $next <= $today->toDateString()];
            })->all()),
            'numbers' => $this->numbers(),
            'gaps' => array_values($gaps->map(fn (WardGap $g): array => ['id' => $g->id, 'ward' => (string) $title->get($g->ward_id), 'from' => $this->time($g->from_at, $country), 'until' => $this->time($g->until_at, $country), 'why' => $g->why, 'by' => (string) $names->get($g->made_by),
                ...$this->state($g), 'checked' => $g->checked_at === null ? null : ['by' => (string) $names->get((string) $g->checked_by), 'at' => $this->time($g->checked_at, $country)]])->all()),
            'drills' => array_values($drills->take(20)->map(fn (WardDrill $d): array => ['id' => $d->id, 'ward' => (string) $title->get($d->ward_id), 'day' => $d->day, 'people' => array_map(fn (string $id): string => (string) $names->get($id), $d->people), 'steps' => $d->steps, 'minutes' => $d->minutes, 'words' => $d->words, 'by' => (string) $names->get($d->made_by)])->all()),
            'rule' => $rule === null ? null : ['days' => $rule->days, 'words' => $rule->words, 'by' => (string) $names->get($rule->made_by), 'at' => $rule->created_at->toDateString()],
            'chart' => $this->months($wards->pluck('id')->all(), $country), 'team' => $this->team(), 'can' => ['set' => $me->may(Ability::SetWardPaper), 'setup' => $me->may(Ability::SetUpWards)],
        ];
    }

    /** @return array<string, mixed> What a locked computer may keep for some hours */
    public function pack(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);

        return ['v' => 1, 'person' => ['id' => $me->id, 'name' => $me->name], 'centre' => ['name' => $this->looks->of($centre)->name()], 'now' => now()->utc()->toIso8601ZuluString('millisecond'), 'until' => now()->addHours($this->rules->paper['keptHours'])->utc()->toIso8601ZuluString('millisecond'), 'zone' => $country->timezone,
            'wards' => array_values($this->desk->wards($centre, $me)->map(fn (Ward $w): array => $this->sheet($w, $country, false))->all()), 'numbers' => $this->numbers()];
    }

    /** @return array<string, mixed> The list to print, with the look of the hospital */
    public function paper(string $ward, bool $why, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);

        return ['centre' => $this->looks->of($centre)->name(), 'by' => $me->name, 'sheet' => $this->sheet($this->desk->ward($ward, $centre, $me), $country, $why), 'numbers' => $this->numbers(), 'why' => $why];
    }

    /** @return array{centre: string, day: string, numbers: list<array{id: string, title: string, phone: string}>} */
    public function card(Centre $centre): array
    {
        return ['centre' => $this->looks->of($centre)->name(), 'day' => Country::of($centre->country)->today()->toDateString(), 'numbers' => $this->numbers()];
    }

    /** @return array<string, mixed> */
    public function gap(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $g = WardGap::query()->findOrFail($id);
        $this->gate->shows($centre, $me, $g->ward_id) || abort(403);
        $names = $this->names();
        $lines = WardLate::query()->where('gap_id', $g->id)->orderBy('happened_at')->orderBy('created_at')->orderBy('id')->get()->toBase();
        $marks = PaperDesk::marks($g);
        $people = PaperDesk::people($g);
        // Also what was finished from this paper: its words are needed for the line.
        $tasks = WardTask::query()->whereIn('stay_id', $people->pluck('id'))->where(fn ($q) => $q->where(fn ($q) => $q->whereNull('done_at')->whereNull('off_at')->where('created_at', '<=', $g->until_at))->orWhereIn('id', $lines->pluck('task_id')->filter()))->orderBy('created_at')->orderBy('place')->orderBy('id')->get()->toBase();
        $beds = BedTime::query()->whereIn('stay_id', $people->pluck('id'))->where('from_at', '<', $g->until_at)->orderBy('from_at')->orderBy('id')->pluck('bed_id', 'stay_id');
        $bed = Bed::query()->whereIn('id', $beds->values())->where('ward_id', $g->ward_id)->pluck('name', 'id');
        $wrong = $lines->whereNotNull('on_id')->keyBy('on_id');

        return [
            'id' => $g->id, 'ward' => (string) Ward::query()->whereKey($g->ward_id)->value('name'), 'from' => $this->local($g->from_at, $country), 'until' => $this->local($g->until_at, $country), 'why' => $g->why, 'words' => $g->words, 'by' => (string) $names->get($g->made_by), 'at' => $this->time($g->created_at, $country),
            'checked' => $g->checked_at === null ? null : ['by' => (string) $names->get((string) $g->checked_by), 'at' => $this->time($g->checked_at, $country), 'lesson' => $g->lesson], 'mine' => $lines->contains('made_by', $me->id) || $marks->contains('made_by', $me->id), 'me' => $me->id, 'team' => $this->team(),
            'people' => array_values($people->map(function (Stay $s) use ($lines, $marks, $tasks, $beds, $bed, $names, $wrong, $country): array {
                $mark = $marks->get($s->id);

                return ['id' => $s->id, 'name' => $s->patient->name(), 'born' => $s->patient->birth_date, 'bed' => $bed->get((string) $beds->get($s->id)), 'mark' => $mark === null || $mark->kind === 'again' ? null : ['kind' => $mark->kind, 'by' => (string) $names->get($mark->made_by), 'at' => $this->time($mark->created_at, $country)],
                    'tasks' => array_values($tasks->where('stay_id', $s->id)->whereNull('done_at')->map(fn (WardTask $t): array => ['id' => $t->id, 'words' => $t->words, 'at' => $this->time($t->created_at, $country)])->all()),
                    'lines' => array_values($lines->where('stay_id', $s->id)->whereNull('on_id')->map(fn (WardLate $l): array => $this->line($l, $tasks->firstWhere('id', $l->task_id), $wrong->get($l->id), $names, $country))->all())];
            })->sortBy(fn (array $p): string => (string) $p['bed'], SORT_NATURAL)->all()),
        ];
    }

    /** @return list<array<string, mixed>> For the page of one patient: what came from paper */
    public function ofStay(string $stay, Country $country): array
    {
        $names = $this->names();
        $lines = WardLate::query()->where('stay_id', $stay)->orderByDesc('happened_at')->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get()->toBase();
        $tasks = WardTask::query()->whereIn('id', $lines->pluck('task_id')->filter())->get()->keyBy('id');
        $wrong = $lines->whereNotNull('on_id')->keyBy('on_id');

        return array_values($lines->whereNull('on_id')->map(fn (WardLate $l): array => $this->line($l, $tasks->get((string) $l->task_id), $wrong->get($l->id), $names, $country))->all());
    }

    /**
     * @param  Collection<array-key, string>  $names
     * @return array<string, mixed>
     */
    private function line(WardLate $l, ?WardTask $task, ?WardLate $wrong, Collection $names, Country $country): array
    {
        return ['id' => $l->id, 'kind' => $l->kind, 'task' => $task?->words, 'words' => $l->words, 'at' => $this->time($l->happened_at, $country), 'by' => (string) $names->get($l->done_by), 'typed' => ['by' => (string) $names->get($l->made_by), 'at' => $this->time($l->created_at, $country)],
            'wrong' => $wrong === null ? null : ['why' => (string) $wrong->words, 'by' => (string) $names->get($wrong->made_by)]];
    }

    /** @return array{all: int, left: int} */
    private function state(WardGap $g): array
    {
        $people = PaperDesk::people($g);
        $marks = PaperDesk::marks($g);

        return ['all' => $people->count(), 'left' => $g->checked_at !== null ? 0 : $people->filter(fn (Stay $s): bool => ! in_array($marks->get($s->id)?->kind, ['in', 'none'], true))->count()];
    }

    /**
     * One ward, as it is now. No medical aid, no ID number, no phone of a patient, no notes. Why somebody is here only when a person asks for it.
     *
     * @return array<string, mixed>
     */
    private function sheet(Ward $w, Country $country, bool $why): array
    {
        $rows = $this->here([$w->id])->get($w->id) ?? new Collection;
        $stays = $rows->pluck('stay');
        $names = $this->names();
        $tasks = WardTask::query()->whereIn('stay_id', $stays->pluck('id'))->whereNull('done_at')->whereNull('off_at')->orderBy('created_at')->orderBy('place')->orderBy('id')->get()->toBase()->groupBy('stay_id');
        $calls = WardCall::query()->whereIn('stay_id', $stays->pluck('id'))->whereIn('state', ['open', 'coming'])->orderBy('created_at')->orderBy('id')->get()->toBase()->groupBy('stay_id');
        $allergies = $this->allergies($stays, $country);
        $today = $country->today();

        return ['id' => $w->id, 'name' => $w->name, 'at' => now()->utc()->toIso8601ZuluString('millisecond'), 'shown' => now()->setTimezone($country->timezone)->format('Y-m-d H:i'),
            'free' => Bed::query()->where(['ward_id' => $w->id, 'active' => true])->whereNotIn('id', $rows->map(fn (array $r): string => $r['bed']->id))->orderBy('id')->get()->sortBy('name', SORT_NATURAL)->pluck('name')->values()->all(),
            'rows' => array_values($rows->map(function (array $r) use ($tasks, $calls, $names, $allergies, $country, $today, $why): array {
                /** @var Stay $s */
                $s = $r['stay'];

                return ['id' => $s->id, 'bed' => $r['bed']->name, 'name' => $s->patient->name(), 'born' => $s->patient->birth_date, 'file' => $s->patient->file_number, 'day' => 1 + (int) $s->in_at?->copy()->setTimezone($country->timezone)->startOfDay()->diffInDays($today), 'allergies' => $allergies[$s->id] ?? [],
                    'why' => $why ? $s->why : null, 'ready' => $s->ready_at !== null, 'likely' => $s->likely_on,
                    'tasks' => array_values(($tasks->get($s->id) ?? new Collection)->map(fn (WardTask $t): array => ['words' => $t->words, 'due' => $t->due, 'at' => $t->due_at === null ? null : $this->time($t->due_at, $country)])->all()),
                    'calls' => array_values(($calls->get($s->id) ?? new Collection)->map(fn (WardCall $c): array => ['doctor' => (string) $names->get($c->doctor_id), 'urgency' => $c->urgency, 'at' => $this->time($c->created_at, $country), 'coming' => $c->state === 'coming'])->all())];
            })->all())];
    }

    /**
     * What somebody wrote down, and where. We never say "none": an empty place means that nobody wrote it.
     *
     * @param  Collection<int, Stay>  $stays
     * @return array<string, list<array{words: string, from: string, day: string}>>
     */
    private function allergies(Collection $stays, Country $country): array
    {
        $plans = StayPlan::query()->whereIn('stay_id', $stays->pluck('id'))->pluck('stay_id', 'id');
        $found = [];
        $add = function (string $stay, string $words, string $from, Carbon|string $day) use (&$found, $country): void {
            $words = str($words)->squish()->toString();
            $words === '' || in_array(mb_strtolower($words), array_map(fn (array $a): string => mb_strtolower($a['words']), $found[$stay] ?? []), true) || $found[$stay][] = ['words' => $words, 'from' => $from, 'day' => $day instanceof Carbon ? $day->copy()->setTimezone($country->timezone)->toDateString() : $day];
        };

        foreach (StayForm::query()->whereIn('plan_id', $plans->keys())->whereNotNull('filled_at')->get() as $f) {
            $add((string) $plans[$f->plan_id], $f->health['allergies'] ?? '', 'home', $f->filled_at ?? now());
        }

        $of = $stays->mapWithKeys(fn (Stay $s): array => [$s->patient_id => $s->id]);
        $visits = Visit::query()->whereIn('patient_id', $of->keys())->pluck('patient_id', 'id');

        // Per patient the newest one of each kind. An older one can be wrong by now.
        foreach (VisitForm::query()->whereIn('visit_id', $visits->keys())->orderByDesc('updated_at')->orderByDesc('id')->get()->unique(fn (VisitForm $f): string => (string) $visits[$f->visit_id]) as $f) {
            $add((string) $of[$visits[$f->visit_id]], $f->health['allergies'], 'visit', $f->updated_at);
        }

        foreach (Prescription::query()->whereIn('patient_id', $of->keys())->orderByDesc('created_at')->orderByDesc('id')->get(['id', 'centre_id', 'patient_id', 'document', 'day', 'created_at'])->unique('patient_id') as $p) {
            $add((string) $of[$p->patient_id], (string) (json_decode($p->document, true)['allergies'] ?? ''), 'script', $p->day);
        }

        return $found;
    }

    /**
     * @param  array<array-key, string>  $wards
     * @return Collection<string, Collection<int, array{stay: Stay, bed: Bed}>> By ward, in the order of the beds
     */
    private function here(array $wards): Collection
    {
        $beds = Bed::query()->whereIn('ward_id', $wards)->get()->keyBy('id');
        $times = BedTime::query()->whereNull('until_at')->whereIn('bed_id', $beds->keys())->pluck('bed_id', 'stay_id');
        $stays = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->where('state', 'in')->whereIn('id', $times->keys())->orderBy('id')->get()->toBase();

        return $stays->map(fn (Stay $s): array => ['stay' => $s, 'bed' => $beds[$times[$s->id]]])->sortBy(fn (array $r): string => $r['bed']->name, SORT_NATURAL)->values()->groupBy(fn (array $r): string => $r['bed']->ward_id);
    }

    /** @return list<array{id: string, title: string, phone: string}> */
    private function numbers(): array
    {
        $rule = CallDesk::rule();
        $own = WardNumber::query()->whereNull('off_at')->orderBy('place')->orderBy('id')->get()->map(fn (WardNumber $n): array => ['id' => $n->id, 'title' => $n->title, 'phone' => $n->phone])->all();

        // Who is next when no doctor answers stands with the rule for calls. It is not typed twice.
        return [...array_values($own), ...($rule === null ? [] : [['id' => '', 'title' => "{$rule->next_name}, when no doctor answers", 'phone' => $rule->next_phone]])];
    }

    /**
     * @param  array<array-key, string>  $wards
     * @return array{labels: list<string>, hours: list<float>, times: list<int>}
     */
    private function months(array $wards, Country $country): array
    {
        $first = $country->today()->startOfMonth();
        $months = array_map(fn (int $n): Carbon => $first->copy()->subMonths(5 - $n), range(0, 5));
        $gaps = WardGap::query()->whereIn('ward_id', $wards)->where('until_at', '>', $months[0])->get(['id', 'from_at', 'until_at']);
        // A time over the end of a month counts in both, each with its own part.
        $in = fn (WardGap $g, Carbon $m): float => max(0, min($g->until_at->getTimestamp(), $m->copy()->addMonth()->getTimestamp()) - max($g->from_at->getTimestamp(), $m->getTimestamp())) / 3600;

        return ['labels' => array_map(fn (Carbon $m): string => $m->format('M Y'), $months), 'hours' => array_map(fn (Carbon $m): float => round((float) $gaps->sum(fn (WardGap $g): float => $in($g, $m)), 1), $months), 'times' => array_map(fn (Carbon $m): int => $gaps->filter(fn (WardGap $g): bool => $in($g, $m) > 0)->count(), $months)];
    }

    /** @return list<array{id: string, name: string}> */
    private function team(): array
    {
        return array_values(StaffMember::query()->where('status', 'active')->orderBy('id')->get()->filter(fn (StaffMember $m): bool => $m->may(Ability::UseWardPaper))->sortBy('name')->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all());
    }

    /** @return Collection<array-key, string> */
    private function names(): Collection
    {
        return StaffMember::query()->pluck('name', 'id')->toBase();
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }

    /** For a field of a form. */
    private function local(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d\TH:i');
    }
}
