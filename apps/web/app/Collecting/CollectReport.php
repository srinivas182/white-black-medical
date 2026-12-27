<?php

declare(strict_types=1);

namespace App\Collecting;

use App\Access\Ability;
use App\Booking\CareLink;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Lab\LabBag;
use App\Lab\LabPlace;
use App\Lab\LabSample;
use App\Lab\LabWork;
use App\Patients\Patient;
use App\Safety\WorkPaper;
use App\Specialists\SpecialistBook;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Visits for samples, bags on the way and results of other laboratories, in the shape that screens need. */
final readonly class CollectReport
{
    private const int MOST = 200;

    public function __construct(private CollectRules $rules, private PickupDesk $desk, private OutsideResults $results) {}

    /** For the menu: my visits of today, bags that were too warm, results that do not come. */
    public function waiting(Centre $centre, StaffMember $me): int
    {
        if (! $this->desk->on($centre)) {
            return 0;
        }

        $today = Country::of($centre->country)->today()->toDateString();

        return Pickup::query()->where('staff_member_id', $me->id)->whereIn('state', Pickup::OPEN)->where('day', '<=', $today)->count()
            + ($me->may(Ability::PlanPickups) ? Pickup::query()->where('state', 'plan')->whereNotNull('wish')->count() : 0)
            + ($me->may(Ability::SeeSamples) ? LabBag::query()->where('watch', 'open')->count() : 0)
            + ($this->types($me) && $this->results->on($centre) ? $this->open()->where('due_at', '<', now())->count() : 0);
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today()->toDateString();
        $plans = $me->may(Ability::PlanPickups);
        $sees = $me->may(Ability::SeeSamples);
        $names = StaffMember::query()->pluck('name', 'id');
        $open = Pickup::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->when(! $plans, fn ($q) => $q->where('staff_member_id', $me->id))
            ->where(fn ($q) => $q->whereIn('state', Pickup::OPEN)->orWhere(fn ($q) => $q->where('day', $today)->whereNot('state', 'off')))
            ->orderBy('day')->orderBy('from')->orderBy('id')->limit(self::MOST)->get();
        $tubes = LabSample::query()->toBase()->whereIn('state', ['wait', 'label'])->selectRaw('patient_id, count(*) as n')->groupBy('patient_id')->pluck('n', 'patient_id');
        $since = Carbon::parse(array_key_first(SpecialistBook::months($country)).'-01', $country->timezone)->utc();
        $ended = Pickup::query()->whereNotNull('ended_at')->where('ended_at', '>=', $since)->whereNot('state', 'off')->get(['id', 'centre_id', 'state', 'in_time', 'ended_at', 'staff_member_id']);
        $month = now()->subDays(30);
        $recent = $ended->filter(fn (Pickup $p): bool => $p->ended_at?->gte($month) === true);
        $day = fn (?Carbon $c): string => $c === null ? '' : $c->copy()->setTimezone($country->timezone)->toDateString();
        $labs = $sees ? $this->labs($since) : [];
        $results = $sees && $this->results->on($centre) ? $this->rows($country, $names) : null;

        return [
            'now' => now()->setTimezone($country->timezone)->format('Y-m-d H:i'), 'today' => $today, 'me' => $me->id,
            'may' => ['plan' => $plans, 'go' => $me->may(Ability::TakeSamples), 'see' => $sees, 'type' => $this->types($me), 'setUp' => $me->may(Ability::SetUpLab), 'decide' => $me->may(Ability::TakeSamples) || $me->may(Ability::ReceiveSamples)],
            'visits' => array_values($open->map(fn (Pickup $p): array => $this->visit($p, $names, $today, (int) $tubes->get($p->patient_id)))->all()),
            'toPlan' => $plans ? $this->toPlan($tubes) : [], 'team' => $plans ? $this->team($today) : [], 'bags' => $sees ? $this->bags($country) : [], 'results' => $results,
            'numbers' => [
                'today' => $open->filter(fn (Pickup $p): bool => $p->day === $today && in_array($p->state, Pickup::OPEN, true))->count(), 'inTime' => $recent->where('in_time', true)->count(), 'visits' => $recent->whereNotNull('in_time')->count(),
                'watch' => $sees ? LabBag::query()->where('watch', 'open')->count() : 0, 'late' => $results === null ? 0 : count(array_filter($results, fn (array $r): bool => $r['late'])),
            ],
            'months' => SpecialistBook::perMonth($ended->where('in_time', true)->map(fn (Pickup $p): string => $day($p->ended_at)), $ended->where('in_time', false)->map(fn (Pickup $p): string => $day($p->ended_at)), $country),
            'labs' => $labs, 'limits' => $me->may(Ability::SetUpLab) ? $this->limits() : null,
            // Only how much each one has done, so the work can be shared. Refused tubes stand by reason, never by person.
            'people' => $plans ? array_values($recent->groupBy('staff_member_id')->map(fn (Collection $all, string $id): array => ['name' => (string) $names->get($id), 'visits' => $all->count(), 'inTime' => $all->where('in_time', true)->count()])->sortByDesc('visits')->values()->all()) : [],
        ];
    }

    /** @return array<string, mixed> Only the own visits of today, for the phone */
    public function mineToday(Centre $centre, StaffMember $me): array
    {
        $today = Country::of($centre->country)->today()->toDateString();
        $names = StaffMember::query()->pluck('name', 'id');
        $all = Pickup::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->where('staff_member_id', $me->id)->where('day', $today)->whereNot('state', 'off')->orderBy('from')->orderBy('id')->get();
        $tubes = LabSample::query()->toBase()->whereIn('patient_id', $all->pluck('patient_id')->all())->whereIn('state', ['wait', 'label'])->selectRaw('patient_id, count(*) as n')->groupBy('patient_id')->pluck('n', 'patient_id');

        return ['today' => $today, 'visits' => array_values($all->map(fn (Pickup $p): array => $this->visit($p, $names, $today, (int) $tubes->get($p->patient_id)))->all())];
    }

    /** @return array<string, mixed> For the page where a visit is planned */
    public function form(Patient $patient, Centre $centre): array
    {
        $country = Country::of($centre->country);
        $before = Pickup::query()->whereIn('patient_id', CareBook::files($patient))->latest()->latest('id')->first();

        return ['patient' => ['id' => $patient->id, 'name' => $patient->name(), 'phone' => $patient->phone], 'tubes' => $this->desk->tubes($patient), 'today' => $country->today()->toDateString(), 'last' => $country->today()->addDays($this->rules->number('aheadDays'))->toDateString(),
            'team' => $this->team($country->today()->toDateString()), 'address' => $before->about['address'] ?? '', 'careful' => $before->about['careful'] ?? '', 'messages' => $patient->phone !== null && $patient->messages !== 'stop'];
    }

    /** @return ?array{key: string, title: string, words: string, path: string} For the file, when there is something to take */
    public function card(Patient $patient, Centre $centre, StaffMember $me): ?array
    {
        if (! $me->may(Ability::PlanPickups) || ! $this->desk->on($centre)) {
            return null;
        }

        $going = Pickup::query()->whereIn('patient_id', CareBook::files($patient))->whereIn('state', Pickup::OPEN)->first();
        $tubes = $going === null ? $this->desk->tubes($patient) : 0;

        return $going === null && $tubes === 0 ? null : ['key' => 'collect', 'title' => 'Samples at home', 'words' => $going === null ? 'Somebody can go there' : 'Planned for '.Carbon::parse($going->day)->format('j M Y').", {$going->from} to {$going->until}", 'path' => $going === null ? "/centre/collect/new/{$patient->id}" : '/centre/collect'];
    }

    /** @return array{hands: list<array<string, mixed>>, watch: string, words: string, by: string, low: ?float, high: ?float, code: string}|null Null: not here */
    public function bag(LabBag $bag, Centre $centre): ?array
    {
        $hands = BagHand::query()->where('bag_id', $bag->id)->orderBy('id')->get();

        if (! $this->desk->on($centre) && $hands->isEmpty()) {
            return null;
        }

        $country = Country::of($centre->country);
        $limit = KeepLimit::query()->where(['lab_id' => $bag->lab_id, 'keep' => $bag->keep])->first();

        return [
            'hands' => array_values($hands->map(fn (BagHand $h): array => ['id' => $h->id, 'step' => $h->step, 'giver' => $h->giver, 'taker' => $h->taker, 'degrees' => $h->degrees, 'noTemp' => $h->no_temp === null ? '' : $this->rules->noTemp[$h->no_temp], 'low' => $h->low, 'high' => $h->high, 'warmth' => $h->warmth, 'at' => $this->time($h->created_at, $country)])->all()),
            'watch' => $bag->watch, 'words' => (string) $bag->watch_words, 'by' => $bag->watch_by === null ? '' : StaffMember::query()->whereKey($bag->watch_by)->value('name').', '.$this->time($bag->watch_at ?? now(), $country),
            'low' => $limit?->low, 'high' => $limit?->high, 'code' => (string) $bag->carry,
        ];
    }

    /** @return list<array<string, mixed>> Visits that the patient should know about */
    public function mine(CareLink $link, Patient $patient, Centre $centre, Country $country): array
    {
        if (! $this->desk->on($centre)) {
            return [];
        }

        $names = StaffMember::query()->pluck('name', 'id');
        $today = $country->today()->toDateString();

        return array_values(Pickup::query()->whereIn('patient_id', CareBook::files($patient))->where(fn ($q) => $q->whereIn('state', Pickup::OPEN)->orWhere('day', $today))->whereNot('state', 'off')->orderBy('day')->orderBy('id')->limit(5)->get()
            ->map(fn (Pickup $p): array => ['id' => $p->id, 'link' => $link->id, 'who' => $link->person->first_name, 'centre' => $centre->name, 'day' => $p->day, 'from' => $p->from, 'until' => $p->until, 'state' => $p->state, 'comes' => (string) $names->get($p->staff_member_id), 'address' => $p->about['address'], 'wish' => (string) $p->wish])->all());
    }

    /**
     * @param  Collection<array-key, mixed>  $names
     * @return array<string, mixed>
     */
    private function visit(Pickup $p, Collection $names, string $today, int $tubes): array
    {
        return ['id' => $p->id, 'patientId' => $p->patient->merged_into ?? $p->patient_id, 'patient' => $p->patient->name(), 'phone' => $p->patient->phone, 'whoId' => $p->staff_member_id, 'who' => (string) $names->get($p->staff_member_id), 'day' => $p->day, 'from' => $p->from, 'until' => $p->until, 'state' => $p->state,
            'address' => $p->about['address'], 'careful' => $p->about['careful'], 'why' => (string) $p->why, 'wish' => (string) $p->wish, 'left' => $tubes, 'taken' => $p->tubes, 'late' => in_array($p->state, Pickup::OPEN, true) && $p->day < $today];
    }

    /**
     * @param  Collection<string, int>  $tubes
     * @return list<array<string, mixed>> Patients who have to give a sample and nobody goes to them. They can also come here
     */
    private function toPlan(Collection $tubes): array
    {
        $going = Pickup::query()->whereIn('state', Pickup::OPEN)->pluck('patient_id')->all();

        return array_values(Patient::query()->withoutGlobalScope('real')->whereKey($tubes->keys()->diff($going)->take(self::MOST)->all())->get()->sortBy('file_number')->map(fn (Patient $p): array => ['id' => $p->merged_into ?? $p->id, 'name' => $p->name(), 'file' => $p->file_number, 'tubes' => (int) $tubes->get($p->id)])->all());
    }

    /** @return list<array{id: string, name: string, registered: bool}> The law wants a registered person for blood from a vein. We can only see if somebody wrote the paper down */
    private function team(string $today): array
    {
        $papers = WorkPaper::query()->whereIn('kind', ['hpcsa', 'sanc'])->where('gone', false)->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $today))->pluck('staff_member_id')->all();

        return array_values(StaffMember::query()->where('status', 'active')->get()->filter(fn (StaffMember $m): bool => $m->may(Ability::TakeSamples))->sortBy(fn (StaffMember $m): string => (in_array('sample-collector', $m->roles, true) ? '0' : '1').$m->name)
            ->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name, 'registered' => in_array($m->id, $papers, true)])->all());
    }

    /** @return list<array<string, mixed>> On the way, or too warm and not decided */
    private function bags(Country $country): array
    {
        $bags = LabBag::query()->with('lab')->where(fn ($q) => $q->whereNull('here_at')->orWhere('watch', 'open'))->orderByRaw("watch = 'open' desc")->orderBy('expected_at')->orderBy('id')->limit(60)->get();
        $hands = BagHand::query()->whereIn('bag_id', $bags->modelKeys())->orderBy('id')->get()->groupBy('bag_id');
        $tubes = LabSample::query()->toBase()->whereIn('bag_id', $bags->modelKeys())->selectRaw('bag_id, count(*) as n')->groupBy('bag_id')->pluck('n', 'bag_id');

        return array_values($bags->map(function (LabBag $b) use ($country, $hands, $tubes): array {
            /** @var ?BagHand $last */
            $last = $hands->get($b->id)?->last();
            $odd = $hands->get($b->id)?->last(fn (BagHand $h): bool => in_array($h->warmth, ['warm', 'cold'], true));

            return ['id' => $b->id, 'lab' => $b->lab->name, 'keep' => $b->keep, 'holder' => $last->taker ?? $b->carrier, 'since' => $this->time($last->created_at ?? $b->sent_at, $country), 'expected' => $this->time($b->expected_at, $country), 'late' => $b->here_at === null && $b->expected_at->isPast(), 'there' => $last?->step === 'lab' || $b->here_at !== null, 'tubes' => (int) $tubes->get($b->id),
                'watch' => $b->watch, 'degrees' => ($odd ?? $last)?->degrees, 'warmth' => ($odd ?? $last)->warmth ?? 'blind'];
        })->all());
    }

    /**
     * @param  Collection<array-key, mixed>  $names
     * @return list<array<string, mixed>> What another laboratory has, and has not answered
     */
    private function rows(Country $country, Collection $names): array
    {
        return array_values($this->open()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real'), 'sample.lab'])->orderByRaw('due_at < now() desc nulls last, came_at, id')->limit(self::MOST)->get()
            ->map(fn (LabWork $w): array => ['id' => $w->id, 'patient' => $w->patient->name(), 'test' => $w->test, 'lab' => $w->sample->lab->name, 'phone' => $w->sample->lab->phone, 'state' => $w->state, 'since' => $this->time($w->came_at, $country), 'due' => $w->due_at === null ? null : $this->time($w->due_at, $country), 'late' => $w->state === 'todo' && $w->due_at?->isPast() === true, 'typedBy' => (string) $names->get((string) $w->typed_by), 'urgent' => $w->urgent])->all());
    }

    /** @return list<array<string, mixed>> Each outside laboratory of the last months, side by side */
    private function labs(Carbon $since): array
    {
        $tubes = LabSample::query()->toBase()->where('taken_at', '>=', $since)->selectRaw("lab_id, count(*) as n, count(*) filter (where state = 'refused') as refused, count(*) filter (where state = 'lost') as lost")->groupBy('lab_id')->get()->keyBy('lab_id');
        $warm = DB::table('lab_hands as h')->join('lab_bags as b', 'b.id', '=', 'h.bag_id')->where('h.created_at', '>=', $since)->whereNotNull('h.degrees')->selectRaw("b.lab_id, count(distinct b.id) as n, count(distinct b.id) filter (where h.warmth in ('warm', 'cold')) as bad")->groupBy('b.lab_id')->get()->keyBy('lab_id');
        $days = DB::table('lab_works as w')->join('lab_samples as s', 's.id', '=', 'w.sample_id')->where('w.outside', true)->where('w.first_out_at', '>=', $since)->selectRaw('s.lab_id, count(*) as n, percentile_disc(0.5) within group (order by extract(epoch from w.first_out_at - w.came_at)) as seconds')->groupBy('s.lab_id')->get()->keyBy('lab_id');

        return array_values(LabPlace::query()->where('own', false)->orderBy('name')->get()->filter(fn (LabPlace $l): bool => $l->active || $tubes->has($l->id))->map(fn (LabPlace $l): array => [
            'id' => $l->id, 'name' => $l->name, 'tubes' => (int) ($tubes->get($l->id)->n ?? 0), 'refused' => (int) ($tubes->get($l->id)->refused ?? 0), 'lost' => (int) ($tubes->get($l->id)->lost ?? 0),
            'measured' => (int) ($warm->get($l->id)->n ?? 0), 'warm' => (int) ($warm->get($l->id)->bad ?? 0), 'results' => (int) ($days->get($l->id)->n ?? 0), 'hours' => isset($days->get($l->id)->seconds) ? round((float) $days->get($l->id)->seconds / 3600, 1) : null,
        ])->all());
    }

    /** @return list<array<string, mixed>> */
    private function limits(): array
    {
        $names = StaffMember::query()->pluck('name', 'id');
        $kept = KeepLimit::query()->get()->groupBy('lab_id');

        return array_values(LabPlace::query()->where('active', true)->orderBy('own')->orderBy('name')->get()->map(fn (LabPlace $l): array => ['id' => $l->id, 'name' => $l->name,
            'keeps' => array_values(($kept->get($l->id) ?? collect())->map(fn (KeepLimit $k): array => ['keep' => $k->keep, 'low' => $k->low, 'high' => $k->high, 'copied' => Carbon::parse($k->copied_on)->format('j M Y').', '.$names->get($k->copied_by)])->all())])->all());
    }

    /** @return Builder<LabWork> */
    private function open(): Builder
    {
        return LabWork::query()->where('outside', true)->whereIn('state', ['todo', 'typed']);
    }

    private function types(StaffMember $me): bool
    {
        return $me->may(Ability::TypeResults) || $me->may(Ability::ReleaseResults) || $me->may(Ability::OrderTests);
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
