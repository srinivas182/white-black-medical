<?php

declare(strict_types=1);

namespace App\MedicineRound;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\HospitalDay\DayDesk;
use App\HospitalDay\MealDesk;
use App\Scans\ScanDesk;
use App\Specialists\SpecialistBook;
use App\StayMedicines\OrderDesk;
use App\StayMedicines\StayMedicine;
use App\WardEase\NextPerson;
use App\Wards\AllergyWords;
use App\Wards\NewsReport;
use App\Wards\ShiftDesk;
use App\Wards\ShiftPages;
use App\Wards\Stay;
use App\WardStock\CupboardDesk;
use App\WardStock\CupboardPages;
use Illuminate\Database\Eloquent\Collection as Models;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The round by the hour, and everything about giving for one patient. */
final readonly class GivingPages
{
    /** Days in the chart. */
    private const int DAYS = 14;

    /** Older times without an answer are counted this far back. */
    private const int OLD_DAYS = 3;

    public function __construct(private GiveDesk $desk, private ShiftPages $shift, private SpecialistBook $people, private ScanDesk $scans, private CupboardDesk $cupboards, private CupboardPages $stock, private DayDesk $days) {}

    /** For the menu: times that have come for my patients, and what waits for a second person. */
    public function waiting(Centre $centre, StaffMember $me): int
    {
        if (! $me->may(Ability::GiveMedicines) || ! $this->desk->on($centre)) {
            return 0;
        }

        $ids = $this->ids($centre, $me);
        $cares = $this->shift->cares($ids);
        $mine = array_values(array_filter($ids, fn (string $id): bool => ShiftDesk::keeper(array_values($cares->get($id)?->all() ?? [])) === $me->id));
        $due = $this->slots($mine, now()->subHours(GiveDesk::BACK), now(), Country::of($centre->country))->filter(fn (array $s): bool => in_array($s['state'], ['due', 'late', 'missed'], true))->count();

        return $due + MedicineGive::ready()->whereIn('stay_id', $ids)->whereNull('second_by')->where('made_by', '<>', $me->id)->count();
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = $this->names();
        ['stays' => $here, 'elsewhere' => $elsewhere] = $this->shift->here($centre, $me);
        $ids = $this->ids($centre, $me);
        $slots = $this->slots($ids, now()->subHours(GiveDesk::BACK), now()->addHours(GiveDesk::HOURS), $country)->groupBy('stay');
        $cares = $this->shift->cares($ids);
        $food = $this->days->on($centre) ? MealDesk::rules($ids) : new Collection;
        $ready = MedicineGive::ready()->whereIn('stay_id', $ids)->orderBy('created_at')->get();
        $lines = StayMedicine::query()->whereIn('id', $ready->pluck('medicine_id'))->get()->keyBy('id');
        $who = $here->keyBy(fn (array $s): string => $s['stay']->id);
        // What a nurse sees as open, and cannot give now.
        $stop = GiveDesk::closed(StayMedicine::query()->whereIn('id', $slots->flatten(1)->whereIn('state', ['due', 'late', 'missed'])->pluck('medicine')->unique())->get()->toBase());
        $day = MedicineGive::query()->whereIn('stay_id', $ids)->where('done_at', '>', now()->subDay())->whereNull('undone_at')->get(['id', 'kind', 'band', 'box', 'reasons'])->toBase();
        $given = $day->where('kind', 'given');

        return [
            'at' => $this->time(now(), $country), 'me' => $me->id, 'elsewhere' => $elsewhere, 'scans' => $this->scans->on($centre), 'rule' => $this->rule(MedicineRoundRule::signed(), $names, $country), 'drafts' => MedicineRoundRule::query()->whereNull('signed_at')->whereNull('off_at')->where('made_by', '<>', $me->id)->count(),
            'rows' => array_values($here->map(function (array $s) use ($slots, $cares, $food, $names, $me, $stop): array {
                $id = $s['stay']->id;
                $keeper = ShiftDesk::keeper(array_values($cares->get($id)?->all() ?? []));
                $rule = $food->get($id);

                return ['id' => $id, 'name' => $s['stay']->patient->name(), 'place' => $s['place'], 'ward' => $s['ward'], 'nurse' => $keeper === null ? null : (string) $names->get($keeper), 'mine' => $keeper === $me->id, 'nothing' => $rule !== null && ! $rule->eats,
                    'slots' => array_values(($slots->get($id) ?? new Collection)->reject(fn (array $x): bool => in_array($x['state'], ['given', 'refused', 'not'], true))->map(fn (array $x): array => [...array_diff_key($x, ['stay' => 0, 'give' => 0]), 'closed' => $stop[$x['medicine']] ?? null])->all())];
            })->filter(fn (array $r): bool => $r['slots'] !== [])->values()->all()),
            'ready' => array_values($ready->map(fn (MedicineGive $g): array => ['id' => $g->id, 'stay' => $g->stay_id, 'name' => $who[$g->stay_id]['stay']->patient->name(), 'place' => $who[$g->stay_id]['place'], 'medicine' => $this->title($lines[$g->medicine_id]), 'by' => (string) $names->get($g->made_by), 'mine' => $g->made_by === $me->id, 'at' => $this->time($g->created_at, $country), 'second' => $g->second_by === null ? null : (string) $names->get($g->second_by)])->all()),
            'day' => ['given' => $given->count(), 'refused' => $day->where('kind', 'refused')->count(), 'not' => $day->where('kind', 'not')->count(), 'scanned' => $given->filter(fn (MedicineGive $g): bool => $g->band && $g->box)->count(), 'alone' => $given->filter(fn (MedicineGive $g): bool => isset($g->reasons['alone']))->count()],
            'chart' => $this->past($country), 'can' => $this->can($me),
        ];
    }

    /**
     * Who waits for a medicine next, on the walk from this bed. What a question or a signature holds back does not call anybody.
     *
     * @return ?array{id: string, name: string, place: ?string, left: int, medicines: int, late: bool}
     */
    public function next(string $here, Centre $centre, StaffMember $me): ?array
    {
        $walk = $this->shift->walk($centre, $me);
        $open = $this->slots(array_column($walk, 'id'), now()->subHours(GiveDesk::BACK), now()->addHours(GiveDesk::HOURS), Country::of($centre->country))->whereIn('state', ['due', 'late', 'missed']);
        $stop = GiveDesk::closed(StayMedicine::query()->whereIn('id', $open->pluck('medicine')->unique())->get()->toBase());
        $of = $open->reject(fn (array $x): bool => isset($stop[$x['medicine']]))->groupBy('stay');
        $next = NextPerson::after($here, $walk, $of->map(fn (): bool => true)->all());

        return $next === null ? null : [...$next, 'medicines' => $of[$next['id']]->count(), 'late' => $of[$next['id']]->contains(fn (array $x): bool => $x['state'] !== 'due')];
    }

    /** @return array<string, mixed> One patient */
    public function stay(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = $this->names();
        $s = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->findOrFail($id);
        $this->people->read('give', $s->patient, $me);
        $now = $s->state === 'in' ? OrderDesk::now($id, $country->today()) : new Collection;
        $slots = $this->slots([$id], now()->subHours(GiveDesk::BACK), now()->addHours(GiveDesk::HOURS), $country);
        $way = $this->desk->inTheWay($s, $now, $centre);
        $closed = GiveDesk::closed($now);
        $rule = MedicineRoundRule::signed();
        $gives = MedicineGive::query()->where('stay_id', $id)->orderByDesc('created_at')->orderByDesc('id')->limit(200)->get();
        $titles = StayMedicine::query()->whereIn('id', $gives->pluck('medicine_id')->unique())->get()->keyBy('id');
        $last = $gives->filter(fn (MedicineGive $g): bool => $g->kind === 'given' && $g->done_at !== null && $g->undone_at === null)->sortByDesc('done_at')->unique('medicine_id')->keyBy('medicine_id');
        $food = $this->days->on($centre) ? MealDesk::rules([$id])->get($id) : null;
        $takes = $me->may(Ability::UseCupboards) && $this->cupboards->on($centre) && $s->state === 'in';

        return [
            'id' => $id, 'open' => $s->state === 'in', 'patient' => $this->people->who($s->patient), 'place' => $this->shift->here($centre, $me, true)['stays']->first(fn (array $x): bool => $x['stay']->id === $id)['place'] ?? null, 'at' => $this->time(now(), $country), 'me' => $me->id,
            'allergies' => AllergyWords::of(new Models([$s]), $country)[$id] ?? [], 'nothing' => $food !== null && ! $food->eats ? ['words' => $food->words] : null, 'scans' => $this->scans->on($centre), 'rule' => $this->rule($rule, $names, $country),
            'lines' => array_values($now->map(fn (StayMedicine $m): array => ['id' => $m->id, ...$m->details, 'two' => $rule?->wantsTwo($m) ?? false, 'way' => $m->details['way'], 'inTheWay' => $way[$m->id] ?? [], 'closed' => $closed[$m->id] ?? null, 'last' => ($g = $last->get($m->id)) === null ? null : ['at' => $this->time($g->done_at ?? $g->created_at, $country), 'by' => (string) $names->get((string) $g->done_by)],
                'need' => $m->details['hours']['kind'] === 'need' ? $this->needed($m, $country) : null, 'slots' => array_values($slots->where('medicine', $m->id)->map(fn (array $x): array => ['due' => $x['due'], 'state' => $x['state'], 'minutes' => $x['minutes'], 'later' => $x['later']])->all())])->all()),
            // Of a line that was stopped or changed since, times can still stand without an answer.
            'loose' => array_values($slots->filter(fn (array $x): bool => in_array($x['state'], ['due', 'late', 'missed'], true) && ! $now->contains('id', $x['medicine']))->map(fn (array $x): array => array_diff_key($x, ['stay' => 0, 'give' => 0]))->all()),
            'old' => $this->slots([$id], now()->subDays(self::OLD_DAYS), now()->subHours(GiveDesk::BACK), $country)->filter(fn (array $x): bool => in_array($x['state'], ['due', 'late', 'missed'], true))->count(),
            'ready' => array_values($gives->filter(fn (MedicineGive $g): bool => $g->kind === 'given' && $g->done_at === null && $g->undone_at === null)->map(fn (MedicineGive $g): array => $this->give($g, $titles, $names, $me, $country))->all()),
            'gives' => array_values($gives->reject(fn (MedicineGive $g): bool => $g->done_at === null && $g->undone_at === null)->take(100)->map(fn (MedicineGive $g): array => $this->give($g, $titles, $names, $me, $country))->all()),
            'cupboards' => $takes ? $this->stock->near(NewsReport::ward($s), $centre, $me) : [], 'can' => $this->can($me),
        ];
    }

    /** @return array<string, mixed> */
    public function rules(Centre $centre, StaffMember $me): array
    {
        $names = $this->names();
        $country = Country::of($centre->country);

        return ['me' => $me->id, 'can' => $this->can($me), 'rules' => array_values(MedicineRoundRule::query()->whereNull('off_at')->orderByRaw('signed_at is null desc')->orderByDesc('created_at')->get()->map(fn (MedicineRoundRule $r): ?array => $this->rule($r, $names, $country))->all())];
    }

    /**
     * Each signed time, and the answer to it.
     *
     * @param  list<string>  $stays
     * @return Collection<int, array{stay: string, medicine: string, title: string, how: string, due: string, state: string, minutes: int, later: ?string, give: ?string}>
     */
    private function slots(array $stays, Carbon $from, Carbon $to, Country $country): Collection
    {
        $lines = StayMedicine::query()->whereIn('stay_id', $stays)->where(fn ($q) => $q->whereNull('stopped_at')->orWhere('stopped_at', '>', $from))->orderBy('created_at')->orderBy('id')->get();
        $all = MedicineGive::query()->whereIn('medicine_id', $lines->pluck('id'))->whereNotNull('due_at')->whereNull('undone_at')->orderBy('created_at')->orderBy('id')->get(['id', 'medicine_id', 'due_at', 'kind', 'words', 'done_at', 'centre_id'])->groupBy(fn (MedicineGive $g): string => "{$g->medicine_id}/{$g->due_at?->getTimestamp()}");
        $rule = MedicineRoundRule::signed();
        $out = [];

        foreach ($lines as $m) {
            foreach (Slots::of($m, $from, $to, $country) as $due) {
                $of = $all->get("{$m->id}/{$due->getTimestamp()}");
                $final = $of?->first(fn (MedicineGive $g): bool => $g->kind !== 'later');
                $late = (int) floor($due->diffInMinutes(now()));
                $out[] = ['stay' => $m->stay_id, 'medicine' => $m->id, 'title' => $this->title($m), 'how' => $m->details['amount'], 'due' => $due->copy()->setTimezone($country->timezone)->format('Y-m-d\TH:i'), 'minutes' => $late, 'later' => $of?->last(fn (MedicineGive $g): bool => $g->kind === 'later')?->words, 'give' => $final?->id, 'state' => match (true) {
                    $final !== null => $final->kind === 'given' && $final->done_at === null ? 'ready' : $final->kind,
                    $rule?->missed !== null && $late > $rule->missed => 'missed', $rule?->late !== null && $late > $rule->late => 'late', $late >= 0 => 'due', $rule?->early !== null && -$late <= $rule->early => 'due', default => 'soon',
                }];
            }
        }

        return collect($out)->sortBy(fn (array $x): string => "{$x['due']}/{$x['title']}")->values();
    }

    /** @return array{given: int, most: ?int, last: ?string, next: ?string} */
    private function needed(StayMedicine $m, Country $country): array
    {
        $n = GiveDesk::need($m);

        return ['given' => $n['given'], 'most' => $n['most'], 'last' => $n['last'] === null ? null : $this->time($n['last'], $country), 'next' => $n['next'] === null ? null : $this->time($n['next'], $country)];
    }

    /**
     * @param  Models<array-key, StayMedicine>  $titles
     * @param  Collection<array-key, string>  $names
     * @return array<string, mixed>
     */
    private function give(MedicineGive $g, Models $titles, Collection $names, StaffMember $me, Country $country): array
    {
        $m = $titles->firstOrFail(fn (StayMedicine $x): bool => $x->id === $g->medicine_id);

        return ['id' => $g->id, 'title' => $this->title($m), 'how' => $m->details['amount'], 'kind' => $g->kind, 'why' => $g->why, 'words' => $g->words, 'amount' => $g->amount, 'due' => $g->due_at === null ? null : $this->time($g->due_at, $country), 'at' => $this->time($g->done_at ?? $g->created_at, $country), 'written' => $this->time($g->created_at, $country),
            'by' => (string) $names->get($g->done_by ?? $g->made_by), 'made' => (string) $names->get($g->made_by), 'mine' => $g->made_by === $me->id, 'two' => $g->two, 'second' => $g->second_by === null ? null : (string) $names->get($g->second_by), 'scanned' => $g->band && $g->box, 'batch' => $g->batch, 'taken' => $g->use_id !== null, 'reasons' => (object) ($g->reasons ?? []),
            'undone' => $g->undone_at === null ? null : ['by' => (string) $names->get((string) $g->undone_by), 'at' => $this->time($g->undone_at, $country), 'words' => (string) $g->undone_words]];
    }

    /**
     * @param  Collection<array-key, string>  $names
     * @return ?array<string, mixed>
     */
    private function rule(?MedicineRoundRule $r, Collection $names, Country $country): ?array
    {
        return $r === null ? null : ['id' => $r->id, 'source' => $r->source, 'early' => $r->early, 'late' => $r->late, 'missed' => $r->missed, 'schedules' => $r->schedules, 'words' => $r->words, 'by' => (string) $names->get($r->made_by), 'made' => $r->made_by, 'at' => $this->time($r->created_at, $country), 'signed' => $r->signed_at === null ? null : ['by' => (string) $names->get((string) $r->signed_by), 'at' => $this->time($r->signed_at, $country)]];
    }

    /** @return array{labels: list<string>, given: list<int>, not: list<int>, open: list<int>} Of all wards. Open: nobody wrote anything */
    private function past(Country $country): array
    {
        $from = $country->today()->subDays(self::DAYS - 1);
        $on = fn (Carbon $at): string => $at->copy()->setTimezone($country->timezone)->toDateString();
        $gives = MedicineGive::query()->where('done_at', '>=', $from)->whereNull('undone_at')->where('kind', '<>', 'later')->get(['id', 'kind', 'done_at'])->toBase()->groupBy(fn (MedicineGive $g): string => $on($g->done_at ?? now()));
        // Without a switch that was on, nobody could have written anything.
        $first = MedicineGive::query()->min('created_at');
        $ends = Stay::query()->whereNotNull('in_at')->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>', $from))->get(['id', 'ended_at'])->keyBy('id');
        $open = $first === null || $ends->isEmpty() ? new Collection : $this->slots(array_values(array_map(strval(...), $ends->keys()->all())), Carbon::parse((string) $first)->max($from), now()->subHours(GiveDesk::BACK), $country)
            ->filter(fn (array $x): bool => in_array($x['state'], ['due', 'late', 'missed'], true) && (($end = $ends[$x['stay']]->ended_at) === null || $end->gt(Carbon::parse($x['due'], $country->timezone))))->countBy(fn (array $x): string => substr($x['due'], 0, 10));
        $out = ['labels' => [], 'given' => [], 'not' => [], 'open' => []];

        for ($i = 0; $i < self::DAYS; $i++) {
            $day = $from->copy()->addDays($i);
            $of = $gives->get($day->toDateString()) ?? new Collection;
            $out['labels'][] = $day->format('j M');
            $out['given'][] = $of->where('kind', 'given')->count();
            $out['not'][] = $of->where('kind', '<>', 'given')->count();
            $out['open'][] = (int) ($open[$day->toDateString()] ?? 0);
        }

        return $out;
    }

    private function title(StayMedicine $m): string
    {
        return trim("{$m->details['name']} {$m->details['strength']}");
    }

    /** @return list<string> */
    private function ids(Centre $centre, StaffMember $me): array
    {
        return array_values($this->shift->here($centre, $me)['stays']->map(fn (array $s): string => $s['stay']->id)->all());
    }

    /** @return array{give: bool, rule: bool, sign: bool} */
    private function can(StaffMember $me): array
    {
        return ['give' => $me->may(Ability::GiveMedicines), 'rule' => $me->may(Ability::WriteRoundRule), 'sign' => $me->may(Ability::WriteRoundRule) || $me->may(Ability::OrderStayMedicines)];
    }

    /** @return Collection<array-key, string> */
    private function names(): Collection
    {
        return StaffMember::query()->orderBy('id')->get()->toBase()->pluck('name', 'id');
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
