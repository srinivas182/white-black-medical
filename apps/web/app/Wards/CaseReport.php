<?php

declare(strict_types=1);

namespace App\Wards;

use App\Access\Ability;
use App\Bills\BillSettings;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\FollowUps\FollowDesk;
use App\FollowUps\FollowLine;
use App\FollowUps\FollowUp;
use App\Look\Looks;
use App\Patients\Patient;
use App\Specialists\SpecialistBook;
use App\WardStock\ChargeDesk;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The pages of a case manager: whose days end, what was asked, and what a stay costs. */
final readonly class CaseReport
{
    public function __construct(private CaseDesk $desk, private PriceDesk $prices, private FollowDesk $follow, private WardGate $gate, private SpecialistBook $people, private Looks $looks) {}

    /** For the menu: days that end today or are over, and next steps whose day has come. */
    public function waiting(Centre $centre, StaffMember $me): int
    {
        if (! $me->may(Ability::AskPermissions) || ! $this->desk->on($centre)) {
            return 0;
        }

        return count(array_filter($this->rows($centre, $me)['rows'], fn (array $r): bool => $r['asked'] === null && in_array($r['given']['state'], ['over', 'today'], true)));
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $all = $this->rows($centre, $me);
        $ends = array_count_values(array_filter(array_map(fn (array $r): ?string => $r['given']['until'], $all['rows'])));
        $days = array_map(fn (int $n): Carbon => $today->copy()->addDays($n), range(0, 6));
        $over = count(array_filter($all['rows'], fn (array $r): bool => $r['given']['state'] === 'over'));

        return [...$all, 'today' => $today->toDateString(), 'costs' => $this->prices->on($centre), 'can' => $this->can($me),
            'chart' => ['labels' => ['Over', ...array_map(fn (Carbon $d): string => $d->format('j M'), $days)], 'ends' => [$over, ...array_map(fn (Carbon $d): int => $ends[$d->toDateString()] ?? 0, $days)]]];
    }

    /** @return array<string, mixed> One stay */
    public function file(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        [$s, $says, $asks] = $this->stay($id, $me);
        $names = $this->names();
        $can = $this->can($me);
        $more = $this->answers($asks);
        $tasks = $this->tasks($s, $names, $country);

        return [
            'id' => $s->id, 'number' => $s->number, 'open' => in_array($s->state, ['asked', 'in'], true), 'patient' => $this->people->who($s->patient), 'place' => $this->place($s), 'since' => $s->in_at === null ? null : CaseDesk::day($s->in_at, $country), 'day' => $this->day($s, $country), 'likely' => $s->likely_on, 'today' => $country->today()->toDateString(),
            'aid' => ($aid = $this->aid($s->patient)) === null ? null : [...$aid, 'member' => $can['ask'] ? $aid['member'] : ''], 'given' => CaseDesk::given($says, $more, $s, $country),
            'asks' => array_values($asks->sortByDesc('created_at')->map(fn (CaseAsk $a): array => [
                'id' => $a->id, 'kind' => $a->kind, 'way' => $a->way, 'until' => $a->until_day, 'who' => $a->with_whom, 'number' => $a->number, 'words' => $a->words, 'by' => (string) $names->get($a->made_by), 'at' => $this->time($a->created_at, $country), 'off' => $a->off_words,
                'answer' => ($p = $says->firstWhere('id', $a->permission_id)) === null ? null : [...$this->said($p, $names, $country), 'next' => $a->next_words, 'nextDay' => $a->next_day],
            ])->all()),
            'before' => array_values($says->reject(fn (StayPermission $p): bool => in_array($p->id, $more, true))->reverse()->map(fn (StayPermission $p): array => $this->said($p, $names, $country))->all()),
            'tasks' => $tasks, 'doctors' => $can['ask'] && $this->follow->on($centre) ? array_values(RoundDesk::doctors()->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->sortBy('name')->all()) : null,
            'facts' => $can['ask'] ? $this->facts($s, $says, $asks, $tasks, $centre, $country) : [],
            'papers' => array_values(CasePaper::query()->where('stay_id', $s->id)->orderByDesc('created_at')->orderByDesc('id')->get()->map(fn (CasePaper $p): array => ['id' => $p->id, 'by' => (string) $names->get($p->made_by), 'at' => $this->time($p->created_at, $country), 'many' => count($p->lines)])->all()),
            'costs' => $this->prices->on($centre) ? $this->costs($s, $centre, $country, $names, $can['count']) : null,
            'talks' => array_values(CaseTalk::query()->where('stay_id', $s->id)->orderByDesc('created_at')->orderByDesc('id')->get()->map(fn (CaseTalk $t): array => ['id' => $t->id, 'who' => $t->with_whom, 'words' => $t->words, 'by' => (string) $names->get($t->made_by), 'at' => $this->time($t->created_at, $country)])->all()), 'can' => $can,
        ];
    }

    /**
     * What can stand in a summary for the medical aid. A person ticks it, the program picks nothing.
     *
     * @param  Collection<int, StayPermission>  $says
     * @param  Collection<int, CaseAsk>  $asks
     * @param  list<array<string, mixed>>  $tasks
     * @return list<array{key: string, label: string, text: string, care: bool}>
     */
    public function facts(Stay $s, Collection $says, Collection $asks, array $tasks, Centre $centre, Country $country): array
    {
        $aid = $this->aid($s->patient);
        $given = CaseDesk::given($says, $this->answers($asks), $s, $country);
        $open = CaseDesk::openAsk($s->id);
        $facts = [
            ['name', 'Patient', $s->patient->name(), false], ['born', 'Birth date', $s->patient->birth_date, false], ['member', 'Medical aid and number', $aid === null ? '' : implode(', ', array_filter([$aid['scheme'], $aid['plan'], $aid['member']])), false],
            ['hospital', 'Hospital', implode(', ', array_filter([$this->looks->of($centre)->name(), BillSettings::current()->address])), false], ['stay', 'Stay', "Number {$s->number}", false], ['place', 'Lies in', (string) $this->place($s), false],
            ['since', 'Here since', $s->in_at === null ? '' : CaseDesk::day($s->in_at, $country), false], ['given', 'Given until now', $given['until'] === null ? '' : "Until {$given['until']}".($given['number'] === null ? '' : ", number {$given['number']}"), false],
            ['wanted', 'We ask for days until', $open === null ? '' : $open->until_day, false], ['likely', 'Goes home most likely on', (string) $s->likely_on, false],
            ['why', 'Why the patient stays', $s->why, true], ['reason', 'Why more days are needed', $open === null ? '' : $open->words, true],
            ...array_map(fn (array $t): array => ["task:{$t['id']}", $t['words'], "{$t['answer']} ({$t['doctor']}, ".substr((string) $t['done'], 0, 10).')', true], array_values(array_filter($tasks, fn (array $t): bool => $t['answer'] !== null && $t['answer'] !== ''))),
        ];

        return array_values(array_map(fn (array $f): array => ['key' => $f[0], 'label' => $f[1], 'text' => $f[2], 'care' => $f[3]], array_filter($facts, fn (array $f): bool => $f[2] !== '')));
    }

    /**
     * @param  list<string>  $ticked
     * @return list<array{label: string, text: string}>
     */
    public function ticked(string $id, array $ticked, string $words, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        [$s, $says, $asks] = $this->stay($id, $me);
        $facts = array_filter($this->facts($s, $says, $asks, $this->tasks($s, $this->names(), $country), $centre, $country), fn (array $f): bool => in_array($f['key'], $ticked, true));

        return [...array_values(array_map(fn (array $f): array => ['label' => $f['label'], 'text' => $f['text']], $facts)), ...($words === '' ? [] : [['label' => 'More', 'text' => $words]])];
    }

    /** @return array<string, mixed> To print, or to copy into the page of the medical aid */
    public function paper(string $id, string $paper, Centre $centre, StaffMember $me): array
    {
        [$s] = $this->stay($id, $me);
        $p = CasePaper::query()->where('stay_id', $s->id)->findOrFail($paper);

        return [...$this->head($centre), 'stay' => $s->id, 'lines' => $p->lines, 'by' => (string) $this->names()->get($p->made_by), 'made' => $this->time($p->created_at, Country::of($centre->country))];
    }

    /** @return array<string, mixed> What the patient sees, on paper */
    public function costPaper(string $id, string $count, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        [$s] = $this->stay($id, $me);
        $c = CaseCount::query()->where('stay_id', $s->id)->findOrFail($count);

        return [...$this->head($centre), 'stay' => $s->id, 'patient' => ['name' => $s->patient->name(), 'number' => $s->patient->file_number], 'by' => (string) $this->names()->get($c->made_by), 'made' => $this->time($c->created_at, $country), 'cost' => self::told($c, $this->held($s->id))];
    }

    /** @return list<array{id: string, since: string, aid: ?array{state: string, until: ?string}, cost: ?array<string, mixed>}> What a patient sees about a stay that goes on now */
    public function forPatient(string $patient, Centre $centre): array
    {
        if (! $this->desk->on($centre) || ! $this->prices->on($centre)) {
            return [];
        }

        $country = Country::of($centre->country);
        $stays = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->where(['patient_id' => $patient, 'state' => 'in'])->whereNotNull('in_at')->orderByDesc('in_at')->orderByDesc('id')->get();

        return array_values($stays->map(function (Stay $s) use ($country): array {
            $says = $this->says($s->id);
            $given = CaseDesk::given($says, $this->answers($this->asks($s->id)), $s, $country);
            $c = $this->counted($s->id);

            return ['id' => $s->id, 'since' => CaseDesk::day($s->in_at ?? $s->asked_at, $country), 'aid' => $s->patient->payer === 'medical_aid' ? ['state' => $given['state'], 'until' => $given['until']] : null, 'cost' => $c === null ? null : self::told($c, $this->held($s->id))];
        })->all());
    }

    /** @return array<string, mixed> */
    private static function told(CaseCount $c, int $held): array
    {
        return ['id' => $c->id, 'day' => $c->day, 'end' => $c->end_day, 'now' => $c->now_cents, 'whole' => $c->end_cents, 'least' => $c->least_cents, 'most' => $c->most_cents, 'words' => $c->words, 'nowLines' => $c->now_lines, 'endLines' => $c->end_lines, 'paid' => $held];
    }

    /** @return array{rows: list<array<string, mixed>>, elsewhere: int} */
    private function rows(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today()->toDateString();
        $stays = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->where('state', 'in')->orderBy('in_at')->orderBy('id')->limit(1000)->get();
        $admissions = Admission::query()->whereIn('stay_id', $stays->modelKeys())->pluck('stay_id', 'id');
        $says = StayPermission::query()->whereIn('admission_id', $admissions->keys())->orderBy('id')->get()->toBase()->groupBy(fn (StayPermission $p): string => (string) $admissions[$p->admission_id]);
        $asks = CaseAsk::query()->whereIn('stay_id', $stays->modelKeys())->orderBy('created_at')->orderBy('id')->get()->toBase()->groupBy('stay_id');
        $counts = CaseCount::query()->whereIn('stay_id', $stays->modelKeys())->orderBy('created_at')->orderBy('id')->get(['id', 'stay_id', 'day'])->keyBy('stay_id');
        $beds = BedTime::query()->whereNull('until_at')->whereIn('stay_id', $stays->modelKeys())->pluck('bed_id', 'stay_id');
        $places = Bed::query()->whereKey($beds->values())->get()->keyBy('id');
        $wards = Ward::query()->pluck('name', 'id');
        $rows = [];
        $elsewhere = 0;

        foreach ($stays as $s) {
            $bed = $places->get((string) $beds->get($s->id));

            if (! $this->gate->shows($centre, $me, $bed->ward_id ?? $s->ward_id)) {
                $elsewhere++;

                continue;
            }

            $of = $asks->get($s->id) ?? new Collection;
            $given = CaseDesk::given($says->get($s->id) ?? new Collection, $this->answers($of), $s, $country);
            $open = $of->first(fn (CaseAsk $a): bool => $a->answered_at === null && $a->off_at === null);
            $last = $of->whereNotNull('answered_at')->sortBy('answered_at')->last();
            $aid = $this->aid($s->patient);
            $rows[] = [
                'id' => $s->id, 'name' => $s->patient->name(), 'number' => $s->number, 'place' => $bed === null ? null : "{$wards[$bed->ward_id]}, bed {$bed->name}", 'day' => $this->day($s, $country), 'aid' => $aid['scheme'] ?? null, 'given' => $aid === null ? ['state' => 'own', 'until' => null, 'left' => null, 'all' => null] : ['state' => $given['state'], 'until' => $given['until'], 'left' => $given['left'], 'all' => $given['all']],
                'asked' => $open === null ? null : ['at' => $this->time($open->created_at, $country), 'until' => $open->until_day, 'days' => (int) Carbon::parse(CaseDesk::day($open->created_at, $country))->diffInDays(Carbon::parse($today))],
                // After a no somebody has to do something, until there is a new question.
                'next' => $open !== null || $last?->next_words === null ? null : ['words' => $last->next_words, 'day' => $last->next_day, 'due' => $last->next_day !== null && $last->next_day <= $today], 'told' => $counts->get($s->id)?->day, 'ready' => $s->ready_at !== null, 'likely' => $s->likely_on,
            ];
        }

        $rank = ['over' => 0, 'today' => 1, 'no' => 2, 'none' => 3, 'tomorrow' => 4, 'open' => 5, 'ok' => 6, 'own' => 7];
        usort($rows, fn (array $a, array $b): int => [$rank[$a['given']['state']], $a['given']['until'] ?? '', $a['number']] <=> [$rank[$b['given']['state']], $b['given']['until'] ?? '', $b['number']]);

        return ['rows' => $rows, 'elsewhere' => $elsewhere];
    }

    /** @return array{Stay, Collection<int, StayPermission>, Collection<int, CaseAsk>} */
    private function stay(string $id, StaffMember $me): array
    {
        $s = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->findOrFail($id);
        $this->people->read('case', $s->patient, $me);

        return [$s, $this->says($s->id), $this->asks($s->id)];
    }

    /** @return Collection<int, StayPermission> */
    private function says(string $stay): Collection
    {
        return StayPermission::query()->whereIn('admission_id', Admission::query()->where('stay_id', $stay)->select('id'))->orderBy('id')->get()->toBase();
    }

    /** @return Collection<int, CaseAsk> */
    private function asks(string $stay): Collection
    {
        return CaseAsk::query()->where('stay_id', $stay)->orderBy('created_at')->orderBy('id')->get()->toBase();
    }

    /**
     * @param  Collection<int, CaseAsk>  $asks
     * @return list<int>
     */
    private function answers(Collection $asks): array
    {
        return array_values(array_filter($asks->map(fn (CaseAsk $a): ?int => $a->permission_id)->all(), fn (?int $id): bool => $id !== null));
    }

    private function counted(string $stay): ?CaseCount
    {
        return CaseCount::query()->where('stay_id', $stay)->orderByDesc('created_at')->orderByDesc('id')->first();
    }

    /**
     * What the page needs to count: prices, and nights that the bed board knows.
     *
     * @param  Collection<array-key, string>  $names
     * @return array<string, mixed>
     */
    private function costs(Stay $s, Centre $centre, Country $country, Collection $names, bool $count): array
    {
        $lists = $s->in_at === null ? new Collection : $this->desk->lists($s->in_at, $country);
        $c = $this->counted($s->id);
        $told = $c === null ? null : [...self::told($c, $this->held($s->id)), 'by' => (string) $names->get($c->made_by), 'at' => $this->time($c->created_at, $country)];
        $all = CaseCount::query()->where('stay_id', $s->id)->orderByDesc('created_at')->orderByDesc('id')->get(['id', 'day', 'end_day', 'now_cents', 'end_cents', 'least_cents', 'most_cents']);
        $older = array_values($all->skip(1)->map(fn (CaseCount $x): array => ['id' => $x->id, 'day' => $x->day, 'now' => $x->now_cents, 'whole' => $x->end_cents, 'least' => $x->least_cents, 'most' => $x->most_cents])->all());

        if (! $count || ! in_array($s->state, ['asked', 'in'], true)) {
            return ['told' => $told, 'older' => $older, 'make' => null];
        }

        $prices = StayListPrice::query()->whereIn('list_id', $lists->pluck('id'))->get()->groupBy('list_id');
        $spent = CaseDesk::spent($s, $country);
        $charges = app(ChargeDesk::class);
        $used = $charges->on($centre) ? $charges->used($s->id) : null;

        return ['told' => $told, 'older' => $older, 'make' => [
            'fits' => PriceDesk::fits($lists, $this->aid($s->patient))?->id, 'lists' => array_values($lists->map(fn (StayList $l): array => ['id' => $l->id, 'name' => PriceDesk::name($l), 'from' => $l->starts_on, 'prices' => (object) ($prices->get($l->id)?->pluck('cents', 'item_id')->all() ?? [])])->all()),
            'items' => array_values(StayItem::query()->where('active', true)->orderBy('name')->orderBy('id')->get()->map(fn (StayItem $i): array => ['id' => $i->id, 'name' => $i->name, 'unit' => $i->unit, 'ward' => $i->ward_id])->all()),
            'ward' => NewsReport::ward($s), 'nights' => (object) $spent['nights'], 'days' => (object) $spent['days'],
            // What nobody can see from a bed: the last count, or the estimate before the stay.
            'known' => (object) $this->known($s, $c),
            // Taken out of the cupboards for this patient. Null: not written down here.
            'used' => $used === null ? null : (object) $used,
        ]];
    }

    /** @return array<string, int> By name of the item, only what is not counted by nights or days */
    private function known(Stay $s, ?CaseCount $c): array
    {
        $plan = StayPlan::query()->where('stay_id', $s->id)->value('id');
        $lines = $c->now_lines ?? StayEstimate::query()->where('plan_id', $plan)->orderByDesc('created_at')->orderByDesc('id')->first()->lines ?? [];

        return array_column(array_filter($lines, fn (array $l): bool => in_array($l['unit'], ['once', 'minute'], true)), 'count', 'name');
    }

    /**
     * @param  Collection<array-key, string>  $names
     * @return list<array<string, mixed>>
     */
    private function tasks(Stay $s, Collection $names, Country $country): array
    {
        $tasks = CaseTask::query()->where('stay_id', $s->id)->orderByDesc('created_at')->orderByDesc('id')->get();
        $follow = FollowUp::query()->whereKey($tasks->pluck('follow_id'))->get()->keyBy('id');
        $lines = FollowLine::query()->whereIn('follow_id', $tasks->pluck('follow_id'))->orderBy('id')->get()->toBase()->groupBy('follow_id');

        return array_values($tasks->map(function (CaseTask $t) use ($follow, $lines, $names, $country): array {
            $f = $follow->get($t->follow_id);
            $said = $f?->done_at === null ? null : ($lines->get($t->follow_id)?->last(fn (FollowLine $l): bool => str_starts_with($l->words, 'Done'))->words ?? '');

            return ['id' => $t->id, 'words' => $t->words, 'doctor' => (string) $names->get((string) ($f->done_by ?? $f?->for_id)), 'due' => $f?->due_on, 'done' => $f?->done_at === null ? null : $this->time($f->done_at, $country), 'answer' => $said === null ? null : trim((string) preg_replace('/^Done:?\s*/', '', $said)), 'by' => (string) $names->get($t->made_by), 'at' => $this->time($t->created_at, $country)];
        })->all());
    }

    /**
     * @param  Collection<array-key, string>  $names
     * @return array<string, mixed>
     */
    private function said(StayPermission $p, Collection $names, Country $country): array
    {
        return ['id' => $p->id, 'state' => $p->state, 'until' => $p->until_day, 'days' => $p->days, 'number' => $p->number, 'who' => $p->said_by, 'words' => $p->words, 'place' => $p->place, 'by' => (string) $names->get($p->made_by), 'at' => $this->time($p->created_at, $country)];
    }

    /** @return array<string, mixed> */
    private function head(Centre $centre): array
    {
        $look = $this->looks->of($centre);

        return ['look' => $look->front(), 'centre' => $look->name(), 'address' => BillSettings::current()->address];
    }

    /** @return ?array{scheme: string, plan: string, member: string, dependant: string} */
    private function aid(Patient $p): ?array
    {
        return $p->payer === 'medical_aid' ? $p->medical_aid : null;
    }

    private function held(string $stay): int
    {
        $a = Admission::query()->where('stay_id', $stay)->value('id');

        return $a === null ? 0 : array_sum(DepositDesk::held((string) $a));
    }

    private function place(Stay $s): ?string
    {
        $bed = BedTime::query()->where('stay_id', $s->id)->whereNull('until_at')->value('bed_id');
        $of = $bed === null ? null : Bed::query()->whereKey($bed)->first();

        return $of === null ? null : Ward::query()->whereKey($of->ward_id)->value('name').", bed {$of->name}";
    }

    /** The first day is day 1. */
    private function day(Stay $s, Country $country): ?int
    {
        return $s->in_at === null ? null : (int) Carbon::parse(CaseDesk::day($s->in_at, $country))->diffInDays(Carbon::parse($country->today()->toDateString())) + 1;
    }

    /** @return array{ask: bool, count: bool, setup: bool} */
    private function can(StaffMember $me): array
    {
        return ['ask' => $me->may(Ability::AskPermissions), 'count' => $me->may(Ability::CountStays), 'setup' => $me->may(Ability::SetUpWards)];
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
}
