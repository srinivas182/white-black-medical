<?php

declare(strict_types=1);

namespace App\Safety;

use App\Access\Ability;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Patient;
use App\Tenancy\CentreContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The safety pages of a centre. What a person sees depends on what the person may do. */
final readonly class SafetyReport
{
    private const string ZONE = 'Africa/Johannesburg';

    private const int MONTHS = 6;

    public function __construct(private SafetyRules $rules, private IncidentDesk $desk, private LookWatch $watch, private PaperDesk $papers, private NoticeDesk $noticeDesk, private CentreContext $context) {}

    /** The number next to the menu. */
    public function waiting(StaffMember $me): int
    {
        if (! $me->may(Ability::HandleSafety)) {
            return 0;
        }

        return NoticeCentre::ofCentre($this->context->requireCentreId())->whereNull('done_at')->count() + Incident::query()->where('stage', 'open')->count() + LookFlag::query()->where('state', 'open')->count();
    }

    /** @return array<string, mixed> */
    public function page(StaffMember $me): array
    {
        $lead = $me->may(Ability::HandleSafety);

        return [
            'mayHandle' => $lead,
            'notices' => array_values(NoticeCentre::ofCentre($this->context->requireCentreId())->with('notice')->where(fn ($q) => $q->whereNull('done_at')->orWhere('created_at', '>', now()->subDays(90)))->latest()->orderByDesc('id')->limit(50)->get()->sortBy(fn (NoticeCentre $n): int => $n->done_at === null ? 0 : 1)->map($this->noticeLine(...))->all()),
            'mine' => $this->lines(Incident::query()->where('reported_by', $me->id)->latest()->limit(20)->get()),
            'lead' => $lead ? $this->lead($me) : null,
        ];
    }

    /** @return array<string, mixed> */
    public function incident(Incident $i, StaffMember $me): array
    {
        $names = StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [$m->id => $m->name]);
        $lead = $me->may(Ability::HandleSafety);
        $patient = $i->patient_id !== null && $me->may(Ability::SeePatients) ? Patient::query()->find($i->patient_id) : null;

        return [
            ...$this->lines(collect([$i]))[0], 'words' => $i->words, 'place' => $i->place, 'reporter' => $i->reported_by === null ? null : $names[$i->reported_by] ?? '', 'mine' => $i->reported_by === $me->id, 'learned' => $i->learned, 'mayHandle' => $lead,
            'patient' => $patient === null ? null : ['id' => $patient->id, 'name' => $patient->name()], 'hasPatient' => $i->patient_id !== null,
            // The reporter sees that something happens, not what colleagues wrote about it.
            'steps' => ! $lead ? [] : array_values($i->steps()->get()->map(fn (IncidentStep $s): array => [
                'id' => $s->id, 'title' => $this->desk->title($s, $i), 'link' => $s->key === null ? null : ($this->rules->step($s->key, $i->kind)['link'] ?? null), 'due' => $this->time($s->due_at), 'late' => $s->done_at === null && $s->due_at->isPast(), 'own' => $s->key === null,
                'done' => $s->done_at === null ? null : ['by' => $names[$s->done_by] ?? '', 'at' => $this->time($s->done_at), 'note' => $s->note ?? ''],
            ])->all()),
            'lines' => ! $lead ? [] : array_values(IncidentLine::query()->where('incident_id', $i->id)->orderByDesc('id')->limit(200)->get()->map(fn (IncidentLine $l): array => ['id' => $l->id, 'actor' => $names[$l->staff_member_id] ?? '', 'text' => $l->text, 'at' => $this->time($l->created_at)])->all()),
        ];
    }

    /** @return array<string, mixed> */
    public function notice(NoticeCentre $place, StaffMember $me): array
    {
        $n = $place->notice;

        return [
            ...$this->noticeLine($place), 'words' => $n->words, 'todo' => $n->todo, 'product' => $n->product, 'batch' => $n->batch, 'bought' => $place->bought, 'certain' => $place->certain, 'found' => $place->found, 'doneBy' => null,
            'mayAnswer' => $place->done_at === null && ($me->may(Ability::HandleSafety) || ($n->kind === 'recall' && $me->may(Ability::SeeStore))),
            'patients' => $n->batch !== null && $me->may(Ability::GiveCare) ? $this->noticeDesk->patients($n->batch) : null,
        ];
    }

    /** @return array<string, mixed> */
    private function lead(StaffMember $me): array
    {
        $country = Country::of(config()->string('platform.country'));
        $open = Incident::query()->where('stage', '<>', 'closed')->get();
        $first = now(self::ZONE)->startOfMonth()->subMonths(self::MONTHS - 1);
        $since = Incident::query()->where('created_at', '>=', $first)->get(['id', 'kind', 'harm', 'level', 'created_at']);
        $months = array_map(fn (int $i): Carbon => $first->copy()->addMonths($i), range(0, self::MONTHS - 1));
        $in = fn (Carbon $m, bool $harm): int => $since->filter(fn (Incident $i): bool => ($i->level < 4) === $harm && $i->created_at->copy()->setTimezone(self::ZONE)->isSameMonth($m))->count();
        $papers = $this->paperLines($country);
        $flags = LookFlag::query()->where('state', 'open')->orderByDesc('day')->orderBy('id')->limit(50)->get();
        $staff = StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [$m->id => $m->name]);
        $patients = $me->may(Ability::SeePatients) ? Patient::query()->whereKey($flags->pluck('patient_id')->filter()->all())->get()->keyBy('id') : collect();

        return [
            'numbers' => ['open' => $open->count(), 'late' => IncidentStep::query()->whereIn('incident_id', $open->modelKeys())->whereNull('done_at')->where('due_at', '<', now())->count(), 'looks' => LookFlag::query()->where('state', 'open')->count(), 'papers' => count(array_filter($papers, fn (array $p): bool => $p['state'] !== 'good'))],
            'incidents' => $this->lines($open->concat(Incident::query()->where('stage', 'closed')->latest('closed_at')->limit(20)->get())->sortBy(fn (Incident $i): array => [$i->stage === 'closed' ? 1 : 0, $i->level, -$i->number])),
            'months' => ['labels' => array_map(fn (Carbon $m): string => $m->format('M'), $months), 'almost' => array_map(fn (Carbon $m): int => $in($m, false), $months), 'harm' => array_map(fn (Carbon $m): int => $in($m, true), $months)],
            'kinds' => array_values($since->countBy('kind')->map(fn (int $n, string $kind): array => ['name' => $this->rules->kindTitle($kind), 'value' => $n])->sortByDesc('value')->all()),
            'looks' => array_values($flags->map(fn (LookFlag $f): array => [
                'id' => $f->id, 'staff' => $staff[$f->staff_member_id] ?? '', 'staffId' => $f->staff_member_id, 'patient' => ($p = $patients->get($f->patient_id)) === null ? null : ['id' => $p->id, 'name' => $p->name()], 'day' => $f->day, 'looks' => $f->looks, 'reasons' => $f->reasons, 'mayCheck' => $this->watch->mayCheck($f, $me),
            ])->all()),
            'papers' => $papers,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function paperLines(Country $country): array
    {
        $staff = StaffMember::query()->where('status', '<>', 'stopped')->get()->keyBy('id');
        $soon = max($this->rules->remind());

        return array_values(WorkPaper::query()->where('gone', false)->orderBy('ends_on')->orderBy('id')->get()->filter(fn (WorkPaper $p): bool => $p->staff_member_id === null || $staff->has($p->staff_member_id))->map(function (WorkPaper $p) use ($staff, $country, $soon): array {
            $left = PaperDesk::left($p, $country);

            return ['id' => $p->id, 'who' => $p->staff_member_id === null ? null : $staff[$p->staff_member_id]->name, 'person' => $p->staff_member_id, 'kind' => $p->kind, 'title' => $this->papers->title($p), 'number' => $p->number, 'ends' => $p->ends_on, 'left' => $left, 'state' => $left < 0 ? 'ended' : ($left <= $soon ? 'soon' : 'good')];
        })->all());
    }

    /**
     * @param  Collection<int, Incident>  $incidents
     * @return list<array<string, mixed>>
     */
    private function lines(Collection $incidents): array
    {
        $steps = IncidentStep::query()->whereIn('incident_id', $incidents->pluck('id'))->whereNull('done_at')->get(['id', 'incident_id', 'due_at'])->groupBy('incident_id');

        return array_values($incidents->map(fn (Incident $i): array => [
            'id' => $i->id, 'number' => $i->number, 'kind' => $i->kind, 'harm' => $i->harm, 'level' => $i->level, 'stage' => $i->stage, 'day' => $i->day, 'at' => $this->time($i->created_at), 'words' => mb_strimwidth($i->words, 0, 90, '…'),
            'open' => count($steps[$i->id] ?? []), 'late' => collect($steps[$i->id] ?? [])->filter(fn (IncidentStep $s): bool => $s->due_at->isPast())->count(),
        ])->all());
    }

    /** @return array<string, mixed> */
    private function noticeLine(NoticeCentre $p): array
    {
        return ['id' => $p->notice_id, 'number' => $p->notice->number, 'kind' => $p->notice->kind, 'title' => $p->notice->title, 'from' => $p->notice->sender, 'at' => $this->time($p->notice->created_at), 'done' => $p->done_at !== null];
    }

    private function time(Carbon $at): string
    {
        return $at->copy()->setTimezone(self::ZONE)->format('j M, H:i');
    }
}
