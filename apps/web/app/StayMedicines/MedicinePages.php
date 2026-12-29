<?php

declare(strict_types=1);

namespace App\StayMedicines;

use App\Access\Ability;
use App\Bills\BillSettings;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Scripts\Prescriber;
use App\Scripts\Prescription;
use App\Scripts\ScriptDesk;
use App\Scripts\ScriptWarnings;
use App\Scripts\Seal;
use App\Specialists\SpecialistBook;
use App\Wards\AllergyWords;
use App\Wards\NewsReport;
use App\Wards\ShiftPages;
use App\Wards\Stay;
use App\Wards\StayForm;
use App\Wards\StayPlan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Medicines of the wards: whom the pharmacist looks at first, and everything about one patient. */
final readonly class MedicinePages
{
    /** Days in the chart. */
    private const int DAYS = 14;

    public function __construct(private OrderDesk $desk, private CompareDesk $compares, private RiskDesk $risks, private ShiftPages $shift, private SpecialistBook $people, private ScriptDesk $scripts, private ScriptWarnings $warnings) {}

    /** For the menu: lines that nobody has looked at, or questions about my medicines. */
    public function waiting(Centre $centre, StaffMember $me): int
    {
        if (! $me->may(Ability::SeeStayMedicines) || ! $this->desk->on($centre)) {
            return 0;
        }

        $now = $this->now(array_values($this->shift->here($centre, $me)['stays']->pluck('stay.id')->map(strval(...))->all()), Country::of($centre->country)->today());
        $talks = $this->talks($now);

        return match (true) {
            $me->may(Ability::CheckStayMedicines) => $now->filter(fn (StayMedicine $m): bool => in_array(CheckDesk::state($talks->get($m->id) ?? new Collection), ['new', 'again'], true))->count(),
            $me->may(Ability::OrderStayMedicines) => $now->filter(fn (StayMedicine $m): bool => $m->made_by === $me->id && in_array(CheckDesk::state($talks->get($m->id) ?? new Collection), ['ask', 'dose', 'stop'], true))->count(),
            default => 0,
        };
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        ['stays' => $here, 'elsewhere' => $elsewhere] = $this->shift->here($centre, $me);
        $ids = array_values($here->pluck('stay.id')->map(strval(...))->all());
        $now = $this->now($ids, $country->today());
        $talks = $this->talks($now);
        $of = $now->groupBy('stay_id');
        $allergies = AllergyWords::of($here->pluck('stay'), $country);
        $done = MedicineCompare::query()->whereIn('stay_id', $ids)->orderBy('created_at')->orderBy('id')->get()->toBase()->groupBy('stay_id');
        $rule = RiskDesk::signed();
        $rows = $here->map(function (array $s) use ($of, $talks, $allergies, $done, $rule, $me): array {
            $stay = $s['stay'];
            $mine = $of->get($stay->id) ?? new Collection;
            $states = $mine->countBy(fn (StayMedicine $m): string => CheckDesk::state($talks->get($m->id) ?? new Collection));
            $open = $mine->filter(fn (StayMedicine $m): bool => in_array(CheckDesk::state($talks->get($m->id) ?? new Collection), ['new', 'again'], true));
            $words = array_column($allergies[$stay->id] ?? [], 'words');
            $needs = CompareDesk::needs($stay, $s['wardId'], $done->get($stay->id) ?? new Collection);
            $risk = $rule === null ? null : $this->risks->points($rule, ['medicines' => $mine, 'allergies' => $words, 'age' => (int) Carbon::parse($stay->patient->birth_date)->age, 'list' => $needs !== null]);

            return ['id' => $stay->id, 'name' => $stay->patient->name(), 'place' => $s['place'], 'ward' => $s['ward'], 'medicines' => $mine->count(), 'open' => $open->count(), 'since' => $open->isEmpty() ? null : (int) $this->since($open, $talks)->diffInMinutes(now()),
                'asks' => (int) (($states['ask'] ?? 0) + ($states['dose'] ?? 0) + ($states['stop'] ?? 0)), 'mine' => $mine->filter(fn (StayMedicine $m): bool => $m->made_by === $me->id && in_array(CheckDesk::state($talks->get($m->id) ?? new Collection), ['ask', 'dose', 'stop'], true))->count(),
                'needs' => $needs, 'allergy' => $mine->contains(fn (StayMedicine $m): bool => RiskDesk::same($m, $words) !== []), 'risk' => $risk, 'first' => $rule !== null && $risk['points'] >= $rule->first_from];
        })->values();

        return [
            'at' => $this->time(now(), $country), 'me' => $me->id, 'elsewhere' => $elsewhere, 'rows' => array_values($rows->all()), 'rule' => $rule === null ? null : ['name' => $rule->name, 'signed' => (string) $this->names()->get((string) $rule->signed_by), 'day' => $rule->signed_at?->copy()->setTimezone($country->timezone)->toDateString()],
            'drafts' => MedicineRiskRule::query()->whereNull('signed_at')->whereNull('off_at')->where('made_by', '<>', $me->id)->count(), ...$this->past($country), 'can' => $this->can($me),
        ];
    }

    /** @return array<string, mixed> One patient */
    public function stay(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $names = $this->names();
        $stay = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->findOrFail($id);
        $this->people->read('medicine', $stay->patient, $me);
        $all = StayMedicine::query()->where('stay_id', $id)->orderBy('created_at')->orderBy('id')->get()->toBase();
        $talks = $this->talks($all);
        $orders = MedicineOrder::query()->where('stay_id', $id)->get()->keyBy('id');
        $allergies = AllergyWords::of(Collection::make([$stay]), $country)[$id] ?? [];
        $words = array_column($allergies, 'words');
        $now = OrderDesk::now($id, $today);
        $done = MedicineCompare::query()->where('stay_id', $id)->orderBy('created_at')->orderBy('id')->get()->toBase();
        $needs = CompareDesk::needs($stay, NewsReport::ward($stay), $done);
        $phase = $needs === 'out' || ($needs === null && $stay->ready_at !== null) ? 'out' : 'in';
        $can = $this->can($me);
        $rule = RiskDesk::signed();
        $line = fn (StayMedicine $m): array => ['id' => $m->id, ...$m->details, 'from' => $m->from_day, 'until' => $m->until_day, 'by' => (string) $names->get($m->made_by), 'mine' => $m->made_by === $me->id, 'at' => $this->time($m->created_at, $country), 'signed' => self::signed($orders->get($m->order_id)),
            'state' => CheckDesk::state($talks->get($m->id) ?? new Collection), 'same' => RiskDesk::same($m, $words), 'talks' => array_values(($talks->get($m->id) ?? new Collection)->reverse()->map(fn (MedicineTalk $t): array => $this->talk($t, $names, $country))->all()),
            'before' => $m->replaces_id !== null, 'end' => $m->stopped_at === null ? null : ['by' => (string) $names->get((string) $m->stopped_by), 'at' => $this->time($m->stopped_at, $country), 'words' => (string) $m->stopped_words]];
        $nowIds = $now->pluck('id')->all();

        return [
            'id' => $id, 'open' => $stay->state === 'in', 'ready' => $stay->ready_at !== null, 'patient' => $this->people->who($stay->patient), 'place' => $this->shift->here($centre, $me, true)['stays']->first(fn (array $s): bool => $s['stay']->id === $id)['place'] ?? null, 'today' => $today->toDateString(), 'at' => $this->time(now(), $country),
            'allergies' => $allergies, 'medicines' => array_values($now->map($line)->all()), 'before' => array_values($all->filter(fn (StayMedicine $m): bool => ! in_array($m->id, $nowIds, true))->reverse()->take(40)->map($line)->all()),
            'risk' => $rule === null || $stay->state !== 'in' ? null : $this->risks->points($rule, ['medicines' => $now, 'allergies' => $words, 'age' => (int) Carbon::parse($stay->patient->birth_date)->age, 'list' => $needs !== null]),
            'needs' => $needs, 'phase' => $phase, 'rows' => array_map(fn (array $r): array => ['home' => $r['home'] === null ? null : $this->home($r['home'], $names, $country), 'medicine' => $r['medicine']?->id,
                'answer' => $r['answer'] === null ? null : ['is' => $r['answer']->answer, 'words' => $r['answer']->words, 'doctor' => (string) $names->get($r['answer']->doctor_id), 'by' => (string) $names->get($r['answer']->made_by), 'at' => $this->time($r['answer']->created_at, $country)]], $this->compares->rows($stay, $phase, $today)),
            'gone' => array_values(HomeMedicine::query()->where('stay_id', $id)->whereNotNull('gone_at')->orderBy('created_at')->get()->map(fn (HomeMedicine $h): array => [...$this->home($h, $names, $country), 'why' => (string) $h->gone_words])->all()),
            'compared' => array_values($done->reverse()->map(fn (MedicineCompare $c): array => ['moment' => $c->moment, 'source' => $c->source, 'lines' => $c->lines, 'differences' => $c->differences, 'by' => (string) $names->get($c->made_by), 'at' => $this->time($c->created_at, $country)])->all()),
            'told' => $this->told($stay, $country), 'doctors' => array_values(OrderDesk::doctors()->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all()),
            'list' => $this->list($stay, $names, $country), 'draft' => $stay->state === 'in' && $can['compare'] ? $this->compares->ready($stay, $today) : null, 'can' => $can,
            'sign' => $can['order'] ? ['me' => ($p = Prescriber::of($me->id)?->details) === null ? null : ['name' => $me->name, ...$p], 'ends' => $this->scripts->registrationEnds($me), 'signer' => $this->scripts->signer(), 'checker' => $this->warnings->checker(), 'address' => BillSettings::current()->address !== null] : null,
        ];
    }

    /** @return array<string, mixed> */
    public function risksPage(Centre $centre, StaffMember $me): array
    {
        $names = $this->names();
        $country = Country::of($centre->country);

        return ['me' => $me->id, 'can' => ['write' => $me->may(Ability::WriteMedicineRisks), 'sign' => $me->may(Ability::CheckStayMedicines) || $me->may(Ability::OrderStayMedicines)],
            'rules' => array_values(MedicineRiskRule::query()->whereNull('off_at')->orderByRaw('signed_at is null desc')->orderByDesc('created_at')->get()->map(fn (MedicineRiskRule $r): array => ['id' => $r->id, 'name' => $r->name, 'source' => $r->source, 'parts' => $r->parts, 'first' => $r->first_from, 'by' => (string) $names->get($r->made_by), 'mine' => $r->made_by === $me->id, 'at' => $this->time($r->created_at, $country),
                'signed' => $r->signed_at === null ? null : ['by' => (string) $names->get((string) $r->signed_by), 'as' => (string) $r->signed_as, 'at' => $this->time($r->signed_at, $country)]])->all())];
    }

    /**
     * What the patient reads, and if the ward changed something afterwards.
     *
     * @param  Collection<array-key, string>  $names
     * @return ?array<string, mixed>
     */
    public function list(Stay $stay, Collection $names, Country $country): ?array
    {
        $list = MedicineList::query()->where('stay_id', $stay->id)->whereNull('off_at')->orderByDesc('created_at')->orderByDesc('id')->first();

        return $list === null ? null : ['id' => $list->id, 'kind' => $list->kind, 'lines' => $list->lines, 'by' => (string) $names->get($list->made_by), 'at' => $this->time($list->created_at, $country),
            'old' => StayMedicine::query()->where('stay_id', $stay->id)->where(fn ($q) => $q->where('created_at', '>', $list->created_at)->orWhere('stopped_at', '>', $list->created_at))->exists() || MedicineAnswer::query()->where(['stay_id' => $stay->id, 'phase' => 'out'])->where('created_at', '>', $list->created_at)->exists()];
    }

    /** @return Collection<array-key, string> */
    public function names(): Collection
    {
        return StaffMember::query()->orderBy('id')->get()->toBase()->pluck('name', 'id');
    }

    public function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }

    /** @return array{order: bool, check: bool, compare: bool, risks: bool, sign: bool} */
    private function can(StaffMember $me): array
    {
        return ['order' => $me->may(Ability::OrderStayMedicines), 'check' => $me->may(Ability::CheckStayMedicines), 'compare' => $me->may(Ability::CheckStayMedicines) || $me->may(Ability::OrderStayMedicines), 'risks' => $me->may(Ability::WriteMedicineRisks), 'sign' => $me->may(Ability::CheckStayMedicines) || $me->may(Ability::OrderStayMedicines)];
    }

    /**
     * @param  list<string>  $stays
     * @return Collection<int, StayMedicine>
     */
    private function now(array $stays, Carbon $today): Collection
    {
        return StayMedicine::query()->whereIn('stay_id', $stays)->whereNull('stopped_at')->where(fn ($q) => $q->whereNull('until_day')->orWhere('until_day', '>=', $today->toDateString()))->orderBy('created_at')->orderBy('id')->get()->toBase();
    }

    /**
     * @param  Collection<int, StayMedicine>  $of
     * @return Collection<array-key, Collection<int, MedicineTalk>> The oldest first
     */
    private function talks(Collection $of): Collection
    {
        return MedicineTalk::query()->whereIn('medicine_id', $of->pluck('id'))->orderBy('created_at')->orderBy('id')->get()->toBase()->groupBy('medicine_id');
    }

    /**
     * @param  Collection<int, StayMedicine>  $open
     * @param  Collection<array-key, Collection<int, MedicineTalk>>  $talks
     */
    private function since(Collection $open, Collection $talks): Carbon
    {
        return $open->map(fn (StayMedicine $m): Carbon => $talks->get($m->id)?->last()->end_at ?? $m->created_at)->sort()->first() ?? now();
    }

    /** @return array{chart: array{labels: list<string>, fine: list<int>, asked: list<int>}, middle: ?int} */
    private function past(Country $country): array
    {
        $from = $country->today()->subDays(self::DAYS - 1);
        $talks = MedicineTalk::query()->where('created_at', '>=', $from)->orderBy('created_at')->orderBy('id')->get(['id', 'medicine_id', 'kind', 'created_at'])->toBase();
        $made = StayMedicine::query()->whereIn('id', $talks->pluck('medicine_id'))->get(['id', 'created_at'])->keyBy('id');
        $took = $talks->unique('medicine_id')->filter(fn (MedicineTalk $t): bool => $made->has($t->medicine_id))->map(fn (MedicineTalk $t): int => (int) $made[$t->medicine_id]->created_at->diffInMinutes($t->created_at))->sort()->values();
        $chart = ['labels' => [], 'fine' => [], 'asked' => []];
        $days = $talks->groupBy(fn (MedicineTalk $t): string => $t->created_at->copy()->setTimezone($country->timezone)->toDateString());

        for ($i = 0; $i < self::DAYS; $i++) {
            $day = $from->copy()->addDays($i);
            $of = $days->get($day->toDateString()) ?? new Collection;
            $chart['labels'][] = $day->format('j M');
            $chart['fine'][] = $of->where('kind', 'fine')->count();
            $chart['asked'][] = $of->where('kind', '<>', 'fine')->count();
        }

        return ['chart' => $chart, 'middle' => $took->isEmpty() ? null : $took[intdiv($took->count() - 1, 2)]];
    }

    /** @return array{way: string, by: ?string, fits: bool} */
    public static function signed(?MedicineOrder $o): array
    {
        if ($o?->seal === null) {
            return ['way' => 'paper', 'by' => null, 'fits' => true];
        }

        $look = Seal::look($o->document, $o->seal, Carbon::parse($o->seal['at'])->getTimestamp());

        return ['way' => $o->signed, 'by' => $look['by'], 'fits' => $look['fits']];
    }

    /**
     * @param  Collection<array-key, string>  $names
     * @return array<string, mixed>
     */
    private function talk(MedicineTalk $t, Collection $names, Country $country): array
    {
        return ['id' => $t->id, 'kind' => $t->kind, 'words' => $t->words, 'source' => $t->source, 'by' => (string) $names->get($t->made_by), 'at' => $this->time($t->created_at, $country),
            'end' => $t->end_at === null ? null : ['as' => $t->end_as, 'words' => $t->end_words, 'by' => (string) $names->get((string) $t->end_by), 'at' => $this->time($t->end_at, $country)]];
    }

    /**
     * @param  Collection<array-key, string>  $names
     * @return array{id: string, name: string, strength: string, how: string, source: string, by: string, at: string}
     */
    private function home(HomeMedicine $h, Collection $names, Country $country): array
    {
        return ['id' => $h->id, ...$h->details, 'source' => $h->source, 'by' => (string) $names->get($h->made_by), 'at' => $this->time($h->created_at, $country)];
    }

    /**
     * What stands somewhere already, to be asked about and taken over by a person.
     *
     * @return list<array{words: string, name: string, strength: string, how: string, source: string, day: string}>
     */
    private function told(Stay $stay, Country $country): array
    {
        $out = [];
        $known = HomeMedicine::query()->where('stay_id', $stay->id)->get()->map(fn (HomeMedicine $h): array => ScriptWarnings::words($h->details['name']))->flatten()->all();
        $form = StayForm::query()->whereIn('plan_id', StayPlan::query()->where('stay_id', $stay->id)->select('id'))->whereNotNull('filled_at')->first();

        foreach (preg_split('/[;\n]+/', $form->health['medicines'] ?? '') ?: [] as $part) {
            $part = str($part)->squish()->toString();
            $part === '' || $out[] = ['words' => $part, 'name' => mb_substr($part, 0, 80), 'strength' => '', 'how' => '', 'source' => 'form', 'day' => ($form->filled_at ?? now())->copy()->setTimezone($country->timezone)->toDateString()];
        }

        foreach (Prescription::query()->where('patient_id', $stay->patient_id)->whereNull('stopped_at')->where('ends_on', '>=', $country->today()->toDateString())->orderByDesc('day')->orderBy('id')->limit(6)->get() as $p) {
            foreach ($p->read()['items'] as $i) {
                $out[] = ['words' => "{$i['name']} {$i['strength']}, {$i['how']}", 'name' => $i['name'], 'strength' => $i['strength'], 'how' => $i['how'], 'source' => 'script', 'day' => $p->day];
            }
        }

        // Taken over already.
        return array_values(array_filter($out, fn (array $t): bool => array_intersect(ScriptWarnings::words($t['name']), $known) === []));
    }
}
