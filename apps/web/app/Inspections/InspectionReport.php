<?php

declare(strict_types=1);

namespace App\Inspections;

use App\Access\Ability;
use App\Bills\BillSettings;
use App\Booking\CareLink;
use App\Booking\LinkedFiles;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Identity\Account;
use App\Look\Looks;
use App\Patients\Patient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Inspections in the shape that screens need. */
final readonly class InspectionReport
{
    private const int MOST = 100;

    public function __construct(private InspectionRules $rules, private InspectionDesk $desk, private Looks $looks) {}

    /** Findings of this person, and for who looks after it: questions, files to release, and repairs to look at. */
    public function waiting(StaffMember $me, Centre $centre): int
    {
        $soon = Carbon::parse($this->desk->today($centre))->addDays(7)->toDateString();

        return InspectionFinding::query()->where(['for_id' => $me->id, 'state' => 'open'])->count()
            + ($me->may(Ability::KeepInspections) ? InspectionAsk::query()->whereNull('answered_at')->whereIn('inspection_id', Inspection::query()->where('state', 'open')->select('id'))->count() + InspectionFinding::query()->where('state', 'open')->where('for_id', '<>', $me->id)->where('due_on', '<=', $soon)->count() + InspectionFinding::query()->where('state', 'open')->whereNull('for_id')->count() : 0)
            + ($me->may(Ability::SeeInspections) && $me->may(Ability::ReadNotes) ? $this->toRelease()->count() : 0);
    }

    /** @return ?array{waiting: int} Null: nothing for this person */
    public function short(StaffMember $me, Centre $centre): ?array
    {
        return ! $this->desk->on($centre) || (! $me->may(Ability::SeeInspections) && ! InspectionFinding::query()->where('for_id', $me->id)->exists()) ? null : ['waiting' => $this->waiting($me, $centre)];
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = Carbon::parse($country->today()->toDateString());
        $sees = $me->may(Ability::SeeInspections);
        $visits = ! $sees ? collect() : Inspection::query()->orderByRaw("case state when 'open' then 0 else 1 end")->latest('from')->latest('number')->limit(self::MOST)->get()->toBase();
        $names = StaffMember::query()->pluck('name', 'id');
        $open = InspectionFinding::query()->whereNot('state', 'closed')->when(! $sees, fn ($q) => $q->where('for_id', $me->id))->orderBy('due_on')->orderBy('id')->limit(self::MOST)->get()->toBase();
        $numbers = Inspection::query()->pluck('number', 'id');
        $since = $today->copy()->subDays($this->rules->number('days'))->toDateString();
        $all = ! $sees ? collect() : InspectionFinding::query()->where('created_at', '>=', $since)->get(['id', 'centre_id', 'subject', 'state', 'due_on', 'done_on', 'created_at', 'weight'])->toBase();
        $repaired = $all->whereNotNull('done_on');
        $counts = InspectionFinding::query()->whereIn('inspection_id', $visits->pluck('id')->all())->get(['id', 'centre_id', 'inspection_id', 'state'])->groupBy('inspection_id');

        return [
            'may' => ['keep' => $me->may(Ability::KeepInspections), 'see' => $sees], 'today' => $today->toDateString(), 'country' => $centre->country,
            'visits' => array_values($visits->map(fn (Inspection $i): array => ['id' => $i->id, 'number' => $i->number, 'office' => $i->about['office'], 'name' => $i->about['name'], 'from' => $i->from, 'until' => $i->until, 'state' => $i->state, 'page' => $this->page($i, $today->toDateString()), 'open' => ($of = $counts->get($i->id, collect()))->whereNotIn('state', ['closed'])->count(), 'all' => $of->count(), 'answerUntil' => $i->answered_on !== null ? null : $this->rules->answerUntil($i->office, $i->report_on, $centre->country)])->all()),
            'findings' => array_values($open->map(fn (InspectionFinding $f): array => [...$this->finding($f, $names, $today), 'inspection' => $f->inspection_id, 'visit' => (int) $numbers->get($f->inspection_id)])->all()),
            'release' => $sees && $me->may(Ability::ReadNotes) ? array_values($this->toRelease()->limit(self::MOST)->get()->map(fn (InspectionFile $f): array => ['id' => $f->id, 'inspection' => $f->inspection_id, 'number' => $f->number, 'visit' => (int) $numbers->get($f->inspection_id)])->all()) : [],
            'numbers' => ['visits' => ! $sees ? 0 : Inspection::query()->where('from', '>=', $since)->count(), 'open' => $open->where('state', 'open')->count(), 'late' => $open->filter(fn (InspectionFinding $f): bool => $f->state === 'open' && $f->due_on < $today->toDateString())->count(), 'look' => $open->where('state', 'done')->count(), 'repaired' => $repaired->count(), 'inTime' => $repaired->filter(fn (InspectionFinding $f): bool => $f->done_on <= $f->due_on)->count()],
            'months' => $this->months($today, $all, $country), 'subjects' => $this->subjects($all),
        ];
    }

    /** @return array<string, mixed> */
    public function form(Centre $centre): array
    {
        $today = Country::of($centre->country)->today();

        return ['offices' => array_map(fn (string $k, array $o): array => ['key' => $k, ...$o], array_keys($this->rules->offices($centre->country)), array_values($this->rules->offices($centre->country))), 'today' => $today->toDateString(), 'recordsFrom' => $today->copy()->subMonthsNoOverflow($this->rules->number('periodMonths'))->toDateString()];
    }

    /** @return array<string, mixed> One inspection for the centre */
    public function one(Inspection $i, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = StaffMember::query()->pluck('name', 'id');
        $today = Carbon::parse($country->today()->toDateString());
        $at = fn (Carbon $t): string => $t->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
        $reads = $me->may(Ability::ReadNotes);
        $files = InspectionFile::query()->where('inspection_id', $i->id)->whereNot('state', 'off')->orderBy('number')->get();
        $patients = Patient::query()->withoutGlobalScope('real')->whereKey($files->pluck('patient_id')->unique()->all())->get()->keyBy('id');
        $looks = InspectionLook::query()->where('inspection_id', $i->id)->latest('id')->limit(200)->get();

        return [
            ...$this->head($i, $today->toDateString()), 'number' => $i->number, 'about' => $i->about, 'subjects' => $i->subjects, 'called' => $i->called, 'checkedBy' => (string) $names->get($i->checked_by), 'checkedAt' => $at($i->checked_at), 'stopped' => $i->stopped_why, 'today' => $today->toDateString(),
            'may' => ['keep' => $me->may(Ability::KeepInspections), 'read' => $reads, 'alone' => FindingDesk::alone($me)], 'me' => $me->id,
            'reportOn' => $i->report_on, 'answeredOn' => $i->answered_on, 'answerUntil' => $this->rules->answerUntil($i->office, $i->report_on, $centre->country), 'answerDays' => $this->rules->offices($centre->country)[$i->office]['answerDays'] ?? null,
            'files' => array_values($files->map(fn (InspectionFile $f): array => ['id' => $f->id, 'number' => $f->number, 'patient' => $patients->get($f->patient_id)?->name(), 'parts' => $f->parts, 'from' => $f->from, 'until' => $f->until, 'why' => $f->why, 'named' => $f->named, 'quiet' => $f->quiet, 'state' => $f->state, 'by' => (string) $names->get($f->done_by ?? $f->asked_by), 'looks' => $looks->where('file_id', $f->id)->count()])->all()),
            'findings' => array_values(InspectionFinding::query()->where('inspection_id', $i->id)->orderBy('number')->get()->map(fn (InspectionFinding $f): array => $this->finding($f, $names, $today))->all()),
            'asks' => $this->asks($i, $at), 'looks' => array_values($looks->map(fn (InspectionLook $l): array => ['id' => $l->id, 'what' => $l->what, 'file' => $files->firstWhere('id', $l->file_id)?->number, 'at' => $at($l->created_at)])->all()),
            'history' => array_values(InspectionLine::query()->where('inspection_id', $i->id)->latest('id')->limit(200)->get()->map(fn (InspectionLine $l): array => ['id' => $l->id, 'words' => $l->words, 'by' => $l->actor, 'finding' => $l->finding_id, 'at' => $at($l->created_at)])->all()),
            'team' => ! $me->may(Ability::KeepInspections) ? [] : array_values(StaffMember::query()->where('status', 'active')->orderBy('created_at')->orderBy('id')->get()->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all()),
        ];
    }

    /** @return array<string, mixed> What the inspector sees. No name of a patient, no name of who repairs */
    public function outside(Inspection $i, Centre $centre): array
    {
        $country = Country::of($centre->country);
        $today = Carbon::parse($country->today()->toDateString());
        $at = fn (Carbon $t): string => $t->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');

        return [
            ...$this->head($i, $today->toDateString()), 'about' => array_diff_key($i->about, ['card' => 0]), 'centre' => $this->looks->of($centre)->name(), 'address' => BillSettings::current()->address, 'look' => $this->looks->of($centre)->front(), 'today' => $today->toDateString(),
            'lists' => array_map(fn (string $s): array => ['key' => $s, ...$this->rules->subjects[$s]], $i->subjects),
            'files' => array_values(InspectionFile::query()->where(['inspection_id' => $i->id, 'state' => 'ready'])->orderBy('number')->get()->map(fn (InspectionFile $f): array => ['id' => $f->id, 'number' => $f->number, 'parts' => $f->parts, 'from' => $f->from, 'until' => $f->until])->all()),
            'findings' => array_values(InspectionFinding::query()->where('inspection_id', $i->id)->orderBy('number')->get()->map(fn (InspectionFinding $f): array => array_diff_key($this->finding($f, collect(), $today), ['for' => 0, 'forId' => 0]))->all()), 'asks' => $this->asks($i, $at),
        ];
    }

    /** @return array<string, mixed> The written answer: each finding, and what was done */
    public function paper(Inspection $i, Centre $centre): array
    {
        $names = collect();
        $today = Carbon::parse(Country::of($centre->country)->today()->toDateString());

        return ['about' => array_diff_key($i->about, ['card' => 0]), 'number' => $i->number, 'from' => $i->from, 'until' => $i->until, 'reportOn' => $i->report_on, 'today' => $today->toDateString(), 'centre' => $this->looks->of($centre)->name(), 'address' => BillSettings::current()->address, 'look' => $this->looks->of($centre)->front(),
            'findings' => array_values(InspectionFinding::query()->where('inspection_id', $i->id)->orderBy('number')->get()->map(fn (InspectionFinding $f): array => $this->finding($f, $names, $today))->all())];
    }

    /** @return array{rows: list<array<string, mixed>>} In the account of the patient: which inspector could read parts of the file, why, and when somebody did */
    public function mine(Account $account): array
    {
        $rows = [];

        foreach (CareLink::query()->with('person')->whereIn('person_id', $account->people()->select('id'))->oldest()->get() as $link) {
            if (! $link->seesAll()) {
                continue;
            }

            array_push($rows, ...(app(LinkedFiles::class)->inside($link, function (Centre $centre) use ($link): array {
                $patient = $this->desk->on($centre) ? Patient::query()->find($link->patient_id) : null;

                if ($patient === null) {
                    return [];
                }

                $files = InspectionFile::query()->whereIn('patient_id', CareBook::files($patient))->where('done_at', '<>', null)->whereNot('state', 'no')->latest('done_at')->latest('id')->limit(20)->get();
                $visits = Inspection::query()->whereKey($files->pluck('inspection_id')->all())->get()->keyBy('id');
                $looks = InspectionLook::query()->whereIn('file_id', $files->modelKeys())->latest('id')->get()->groupBy('file_id');
                $zone = Country::of($centre->country)->timezone;

                return array_values($files->filter(fn (InspectionFile $f): bool => $f->quiet === null || $visits[$f->inspection_id]->state === 'closed')->map(fn (InspectionFile $f): array => ['id' => $f->id, 'who' => $link->person->first_name, 'centre' => $this->looks->of($centre)->name(), 'office' => $visits[$f->inspection_id]->about['office'], 'law' => $visits[$f->inspection_id]->about['law'], 'why' => $f->why, 'parts' => $f->parts, 'named' => $f->named, 'at' => (string) $f->done_at?->copy()->setTimezone($zone)->format('Y-m-d H:i'), 'looks' => array_values($looks->get($f->id, collect())->take(20)->map(fn (InspectionLook $l): string => $l->created_at->copy()->setTimezone($zone)->format('Y-m-d H:i'))->all())])->all());
            }) ?? []));
        }

        return ['rows' => $rows];
    }

    /** @return Builder<InspectionFile> */
    private function toRelease(): Builder
    {
        return InspectionFile::query()->where('state', 'wanted')->whereIn('inspection_id', Inspection::query()->where('state', 'open')->select('id'))->orderBy('created_at')->orderBy('id');
    }

    /** @return array<string, mixed> */
    private function head(Inspection $i, string $today): array
    {
        return ['id' => $i->id, 'recordsFrom' => $i->records_from, 'recordsUntil' => $i->records_until, 'from' => $i->from, 'until' => $i->until, 'state' => $i->state, 'page' => $this->page($i, $today)];
    }

    /** none, early, open, over or stopped */
    private function page(Inspection $i, string $today): string
    {
        return match (true) {
            $i->code_print === null => 'none', $i->stopped_at !== null || $i->state === 'closed' => 'stopped', $i->until < $today => 'over', $i->from > $today => 'early', default => 'open',
        };
    }

    /**
     * @param  Collection<array-key, mixed>  $names
     * @return array<string, mixed>
     */
    private function finding(InspectionFinding $f, Collection $names, Carbon $today): array
    {
        return ['id' => $f->id, 'number' => $f->number, 'subject' => $f->subject, 'weight' => $f->weight, 'words' => $f->words, 'byInspector' => $f->by_inspector, 'due' => $f->due_on, 'days' => (int) $today->diffInDays(Carbon::parse($f->due_on), false), 'forId' => $f->for_id, 'for' => $f->for_id === null ? null : (string) $names->get($f->for_id), 'state' => $f->state, 'proof' => $f->proof, 'doneOn' => $f->done_on, 'doneBy' => $f->done_by, 'closedByInspector' => $f->closed_by_inspector];
    }

    /**
     * @param  callable(Carbon): string  $at
     * @return list<array<string, mixed>>
     */
    private function asks(Inspection $i, callable $at): array
    {
        return array_values(InspectionAsk::query()->where('inspection_id', $i->id)->oldest()->oldest('id')->get()->map(fn (InspectionAsk $a): array => ['id' => $a->id, 'words' => $a->words, 'answer' => $a->answer, 'at' => $at($a->created_at)])->all());
    }

    /**
     * @param  Collection<int, InspectionFinding>  $all
     * @return array{labels: list<string>, found: list<int>, repaired: list<int>}
     */
    private function months(Carbon $today, Collection $all, Country $country): array
    {
        $months = array_map(fn (int $n): string => $today->copy()->startOfMonth()->subMonths($this->rules->number('months') - 1 - $n)->format('Y-m'), range(0, $this->rules->number('months') - 1));
        $found = $all->countBy(fn (InspectionFinding $f): string => $f->created_at->copy()->setTimezone($country->timezone)->format('Y-m'));
        $repaired = $all->whereNotNull('done_on')->countBy(fn (InspectionFinding $f): string => substr((string) $f->done_on, 0, 7));

        return ['labels' => array_map(fn (string $m): string => Carbon::parse("{$m}-01")->format('M Y'), $months), 'found' => array_map(fn (string $m): int => (int) $found->get($m, 0), $months), 'repaired' => array_map(fn (string $m): int => (int) $repaired->get($m, 0), $months)];
    }

    /**
     * @param  Collection<int, InspectionFinding>  $all
     * @return list<array{key: string, open: int, all: int}>
     */
    private function subjects(Collection $all): array
    {
        return array_values($all->groupBy('subject')->map(fn (Collection $g, string|int $key): array => ['key' => (string) $key, 'open' => $g->where('state', 'open')->count(), 'all' => $g->count()])->sortByDesc('all')->all());
    }
}
