<?php

declare(strict_types=1);

namespace App\Wards;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Messages\CentreMessage;
use App\Patients\Patient;
use App\Specialists\SpecialistBook;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Who may be told, what went out, and when people may visit. */
final readonly class NewsReport
{
    public function __construct(private NewsDesk $desk, private WardRules $rules, private WardGate $gate, private VisitBook $visits, private SpecialistBook $people) {}

    /** @return array<string, mixed> One stay */
    public function stay(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $s = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->findOrFail($id);
        $this->people->read('family', $s->patient, $me);
        $names = StaffMember::query()->pluck('name', 'id');

        return [
            'id' => $s->id, 'number' => $s->number, 'open' => in_array($s->state, ['asked', 'in'], true), 'patient' => $this->people->who($s->patient), 'people' => array_map(fn (Relative $r): array => $this->person($r, $country, $names), $this->desk->of($s)), 'most' => $this->rules->mostRelatives,
            'asked' => $this->asked($s), 'visits' => $this->visits->of(self::ward($s), $centre), 'today' => $country->today()->toDateString(), 'can' => ['write' => $me->may(Ability::AdmitPeople) || $me->may(Ability::TellFamily), 'tell' => $me->may(Ability::TellFamily)],
        ];
    }

    /** @return array<string, mixed> The whole hospital */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $stays = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->where('state', 'in')->orderBy('in_at')->orderBy('id')->get();
        $people = Relative::query()->whereIn('stay_id', $stays->modelKeys())->get();
        $yes = FamilyYes::query()->whereIn('relative_id', $people->modelKeys())->orderBy('id')->get()->keyBy('relative_id');
        $last = FamilyNews::query()->whereIn('stay_id', $stays->modelKeys())->orderBy('created_at')->orderBy('id')->get(['id', 'stay_id', 'created_at'])->keyBy('stay_id');
        $rows = [];
        $elsewhere = 0;

        foreach ($stays as $s) {
            $ward = self::ward($s);

            if (! $this->gate->shows($centre, $me, $ward)) {
                $elsewhere++;

                continue;
            }

            $told = $people->where('stay_id', $s->id)->filter(fn (Relative $r): bool => $yes->get($r->id)?->yes === true);
            $at = $last->get($s->id)?->created_at;
            $rows[] = ['id' => $s->id, 'number' => $s->number, 'name' => $s->patient->name(), 'place' => $ward === null ? null : (string) Ward::query()->whereKey($ward)->value('name'), 'people' => $told->count(), 'stopped' => $told->whereNotNull('stopped_at')->count(), 'last' => $at === null ? null : $this->time($at, $country), 'today' => $at !== null && $at >= $today];
        }

        $from = $today->copy()->subDays(13);
        $news = FamilyNews::query()->where('created_at', '>=', $from)->get(['id', 'kind', 'created_at']);
        $looks = FamilyLook::query()->where('fits', true)->where('created_at', '>=', $from)->get(['id', 'created_at']);
        $days = array_map(fn (int $n): Carbon => $from->copy()->addDays($n), range(0, 13));
        /** @param  Collection<int, FamilyNews>|Collection<int, FamilyLook>  $all */
        $per = fn (Collection $all): array => array_map(fn (Carbon $d): int => $all->filter(fn (FamilyNews|FamilyLook $x): bool => $x->created_at->copy()->setTimezone($country->timezone)->isSameDay($d))->count(), $days);

        return [
            'rows' => $rows, 'elsewhere' => $elsewhere, 'today' => $today->toDateString(), 'chart' => ['labels' => array_map(fn (Carbon $d): string => $d->format('j M'), $days), 'told' => $per($news), 'read' => $per($looks)],
            'times' => $this->times(), 'breaks' => array_values($this->visits->breaks($centre)->map(fn (VisitBreak $b): array => ['id' => $b->id, 'ward' => $b->ward_id === null ? null : (string) Ward::query()->whereKey($b->ward_id)->value('name'), 'from' => $b->from_day, 'until' => $b->until_day, 'words' => $b->words])->all()),
            'wards' => array_values(Ward::query()->where('active', true)->orderBy('name')->get()->map(fn (Ward $w): array => ['id' => $w->id, 'name' => $w->name])->all()), 'can' => ['times' => $me->may(Ability::SetVisits), 'setup' => $me->may(Ability::SetUpWards)],
        ];
    }

    /** Where somebody lies now, or should go. */
    public static function ward(Stay $s): ?string
    {
        $bed = BedTime::query()->where('stay_id', $s->id)->whereNull('until_at')->value('bed_id');

        return $bed === null ? $s->ward_id : (string) Bed::query()->whereKey($bed)->value('ward_id');
    }

    /** @return list<array{ward: ?string, name: ?string, hours: list<array{days: list<int>, from: string, until: string}>, people: ?int, words: string}> */
    private function times(): array
    {
        $names = Ward::query()->where('active', true)->pluck('name', 'id');

        return array_values(VisitTimes::query()->orderBy('id')->get()->keyBy(fn (VisitTimes $t): string => (string) $t->ward_id)->filter(fn (VisitTimes $t): bool => ($t->ward_id === null || isset($names[$t->ward_id])) && ($t->hours !== [] || $t->words !== ''))
            ->sortBy(fn (VisitTimes $t): string => $t->ward_id === null ? '' : (string) $names[$t->ward_id])
            ->map(fn (VisitTimes $t): array => ['ward' => $t->ward_id, 'name' => $t->ward_id === null ? null : (string) $names[$t->ward_id], 'hours' => $t->hours, 'people' => $t->people, 'words' => $t->words])->all());
    }

    /**
     * @param  Collection<array-key, mixed>  $names
     * @return array<string, mixed>
     */
    private function person(Relative $r, Country $country, Collection $names): array
    {
        $yes = NewsDesk::last($r->id);
        $news = FamilyNews::query()->where('relative_id', $r->id)->orderByDesc('created_at')->orderByDesc('id')->get();
        $states = CentreMessage::query()->whereKey($news->pluck('message_id')->filter()->all())->pluck('state', 'id');
        $look = FamilyLook::query()->where(['relative_id' => $r->id, 'fits' => true])->orderByDesc('id')->first();

        return [
            'id' => $r->id, 'name' => $r->name, 'phone' => $r->phone, 'who' => $r->who, 'yes' => $yes !== null && $yes->yes, 'topics' => $yes->topics ?? [], 'way' => $yes->way ?? 'app', 'words' => $yes?->words, 'by' => $yes?->made_by === null ? null : (string) ($names[$yes->made_by] ?? ''), 'at' => $yes === null ? null : $this->time($yes->created_at, $country),
            'code' => $yes?->yes === true ? $r->code : null, 'stopped' => $r->stopped_at !== null, 'read' => $look === null ? null : $this->time($look->created_at, $country),
            'news' => array_values($news->map(fn (FamilyNews $n): array => ['id' => $n->id, 'kind' => $n->kind, 'words' => $n->words, 'by' => (string) ($names[$n->made_by] ?? ''), 'at' => $this->time($n->created_at, $country), 'failed' => ($states[$n->message_id] ?? null) === 'failed'])->all()),
        ];
    }

    /**
     * Whom the patient named in the form at home. A name there is not yet a yes.
     *
     * @return ?array{name: string, phone: string, who: string}
     */
    private function asked(Stay $s): ?array
    {
        $plan = StayPlan::query()->where('stay_id', $s->id)->value('id');
        $about = $plan === null ? null : StayForm::query()->where('plan_id', $plan)->first()?->about;

        return $about === null || $about['callName'] === '' ? null : ['name' => $about['callName'], 'phone' => $about['callPhone'], 'who' => $about['callWho']];
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
