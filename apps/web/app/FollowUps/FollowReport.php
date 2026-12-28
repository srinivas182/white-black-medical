<?php

declare(strict_types=1);

namespace App\FollowUps;

use App\Access\Ability;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Imaging\ReadReport;
use App\Lab\LabOrder;
use App\Lab\LabSample;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\Patients\Patient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What somebody has to do for patients, what waits without a result, and who has a result that cannot wait. */
final readonly class FollowReport
{
    public function __construct(private FollowRules $rules, private ResultHands $hands, private ReadReport $pictures) {}

    /**
     * Due today or late, what nobody has, and results that cannot wait and stand with this person.
     *
     * @param  bool  $results  False: results have a list of their own in the menu
     */
    public function waiting(Centre $centre, StaffMember $me, bool $results = true): int
    {
        $today = Country::of($centre->country)->today();

        $mine = $this->open()->where('due_on', '<=', $today->toDateString())->where(fn (Builder $q) => $this->mineOrStray($q, $me, $today))->count();

        return $results ? $mine + LabWork::query()->where(['call' => 'open', 'holder_id' => $me->id])->count() + $this->pictures->toRead($centre, $me) : $mine;
    }

    /** @return array<string, mixed> */
    public function page(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $rows = $this->open()->where(fn (Builder $q) => $this->mineOrStray($q, $me, $today))->orderBy('due_on')->limit(200)->get();
        $made = $this->open()->where('made_by', $me->id)->where('for_id', '<>', $me->id)->orderBy('due_on')->limit(100)->get();
        $all = $this->rows($rows->toBase()->merge($made)->unique('id'), $country, $me);
        $here = $rows->modelKeys();
        $day = $today->toDateString();
        $tests = $this->withoutResult($me, $country);
        $urgent = $me->may(Ability::OrderTests) ? $this->urgent($me, $country) : [];

        return [
            'today' => $day, 'people' => $this->people(),
            'rows' => array_values(array_filter($all, fn (array $r): bool => in_array($r['id'], $here, true))),
            'given' => array_values(array_filter($all, fn (array $r): bool => ! in_array($r['id'], $here, true))),
            'urgent' => $urgent, 'tests' => $tests, 'reports' => $this->pictures->fresh($centre, $me),
            'numbers' => ['late' => $rows->where('due_on', '<', $day)->count(), 'today' => $rows->where('due_on', $day)->count(), 'later' => $rows->where('due_on', '>', $day)->count(), 'tests' => count($tests)],
            'weeks' => $this->weeks($me, $country),
            'duty' => $me->may(Ability::ShowResults) || $me->may(Ability::SetUpLab) ? $this->hands->people($country) : null,
            'minutes' => $this->rules->handMinutes,
        ];
    }

    /**
     * On the story of one patient.
     *
     * @return list<array<string, mixed>>
     */
    public function of(Patient $patient, Country $country, StaffMember $me): array
    {
        return $this->rows($this->open()->whereIn('patient_id', CareBook::files($patient))->orderBy('due_on')->limit(30)->get()->toBase(), $country, $me);
    }

    /** @return list<array{id: string, name: string}> */
    public function people(): array
    {
        return array_values(StaffMember::query()->where('status', 'active')->get()->filter(fn (StaffMember $m): bool => $m->may(Ability::FollowUp))->sortBy('name')->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all());
    }

    /** @return Builder<FollowUp> */
    private function open(): Builder
    {
        return FollowUp::query()->whereNull('done_at');
    }

    /**
     * The own ones. And for doctors: what is late for days, and what belongs to somebody who has left.
     *
     * @param  Builder<FollowUp>  $query
     * @return Builder<FollowUp>
     */
    private function mineOrStray(Builder $query, StaffMember $me, Carbon $today): Builder
    {
        $query->where('for_id', $me->id);

        return $me->may(Ability::ShowResults) ? $query->orWhere('due_on', '<=', $today->copy()->subDays($this->rules->strayDays)->toDateString())->orWhereNotIn('for_id', StaffMember::query()->where('status', 'active')->select('id')) : $query;
    }

    /**
     * @param  Collection<int, FollowUp>  $found
     * @return list<array<string, mixed>>
     */
    private function rows(Collection $found, Country $country, StaffMember $me): array
    {
        $names = StaffMember::query()->pluck('name', 'id');
        $patients = Patient::query()->withoutGlobalScope('real')->whereKey($found->pluck('patient_id')->unique()->all())->get()->keyBy('id');
        $lines = FollowLine::query()->whereIn('follow_id', $found->pluck('id')->all())->orderBy('id')->get()->groupBy('follow_id');
        // Somebody who has a visit already does not need a call.
        $visits = Visit::query()->whereIn('patient_id', $found->pluck('patient_id')->unique()->all())->where('state', VisitState::Booked)->where('starts_at', '>', now())->orderByDesc('starts_at')->pluck('starts_at', 'patient_id');
        $today = $country->today();

        return array_values($found->map(function (FollowUp $f) use ($names, $patients, $lines, $visits, $country, $today, $me): array {
            $p = $patients[$f->patient_id];
            $booked = $visits->get($f->patient_id);

            return [
                'id' => $f->id, 'patientId' => $p->merged_into ?? $p->id, 'patient' => $p->name(), 'file' => $p->file_number, 'phone' => $p->phone, 'title' => $f->title, 'due' => $f->due_on, 'late' => max(0, (int) Carbon::parse($f->due_on, $country->timezone)->diffInDays($today)),
                'who' => (string) $names->get($f->for_id), 'whoId' => $f->for_id, 'mine' => $f->for_id === $me->id, 'by' => (string) $names->get($f->made_by), 'source' => $f->source, 'workId' => $f->work_id !== null && $me->may(Ability::OrderTests) ? $f->work_id : null,
                'booked' => $booked === null ? null : Carbon::parse($booked)->setTimezone($country->timezone)->toDateString(),
                'lines' => array_values(($lines[$f->id] ?? collect())->map(fn (FollowLine $l): array => ['id' => $l->id, 'words' => $l->words, 'by' => $l->actor, 'at' => $l->created_at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i')])->all()),
            ];
        })->all());
    }

    /** @return list<array<string, mixed>> Results that cannot wait: mine, and those that I asked for */
    private function urgent(StaffMember $me, Country $country): array
    {
        $names = StaffMember::query()->pluck('name', 'id');

        return array_values(LabWork::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->where('call', 'open')->when(! $me->may(Ability::ShowResults), fn ($q) => $q->where(fn ($q) => $q->where('holder_id', $me->id)->orWhere('ordered_by', $me->id)))->orderBy('released_at')->limit(50)->get()
            ->map(fn (LabWork $w): array => ['id' => $w->id, 'patientId' => $w->patient->merged_into ?? $w->patient_id, 'patient' => $w->patient->name(), 'test' => $w->careful ? StoryOrders::CAREFUL : $w->test, 'minutes' => (int) ($w->released_at ?? now())->diffInMinutes(now()), 'holder' => (string) $names->get((string) $w->holder_id), 'mine' => $w->holder_id === $me->id, 'hands' => $this->hands->story($w, $country)])->sortBy(fn (array $r): int => $r['mine'] ? 0 : 1)->all());
    }

    /** @return list<array<string, mixed>> What this person ordered and what has no result yet */
    private function withoutResult(StaffMember $me, Country $country): array
    {
        if (! $me->may(Ability::OrderTests)) {
            return [];
        }

        $orders = LabOrder::query()->where('ordered_by', $me->id)->whereBetween('created_at', [now()->subDays(90), now()->subDays($this->rules->openDays)])->pluck('created_at', 'id');
        $careful = LabTest::query()->where('careful', true)->pluck('id')->all();
        $works = LabWork::query()->whereIn('sample_id', LabSample::query()->whereIn('order_id', $orders->keys()->all())->select('id'))->get(['id', 'centre_id', 'sample_id', 'state', 'released_id'])->groupBy('sample_id');

        return array_values(LabSample::query()->with(['lab', 'patient' => fn ($q) => $q->withoutGlobalScope('real')])->whereIn('order_id', $orders->keys()->all())->where('state', '<>', 'off')->where('settled', false)->oldest()->limit(300)->get()
            // Out of our sight when it has reached another laboratory: then a follow-up looks for the paper.
            ->filter(fn (LabSample $s): bool => $s->state !== 'here' || ($s->lab->own && ($works[$s->id] ?? collect())->contains(fn (LabWork $w): bool => $w->released_id === null && ! in_array($w->state, ['off', 'pilot'], true))))
            ->map(fn (LabSample $s): array => ['id' => $s->id, 'patientId' => $s->patient->merged_into ?? $s->patient_id, 'patient' => $s->patient->name(), 'tests' => array_intersect($s->test_ids ?? [], $careful) === [] ? $s->tests : [StoryOrders::CAREFUL], 'days' => (int) $s->created_at->diffInDays(now()), 'state' => $s->state, 'ordered' => $s->created_at->copy()->setTimezone($country->timezone)->toDateString()])->take(60)->all());
    }

    /** @return array{labels: list<string>, inTime: list<int>, late: list<int>} */
    private function weeks(StaffMember $me, Country $country): array
    {
        $from = Carbon::now($country->timezone)->startOfWeek()->subWeeks($this->rules->weeks - 1);
        $rows = DB::table('follow_ups')->where('for_id', $me->id)->whereIn('ended', ['done', 'again'])->where('done_at', '>=', $from->copy()->utc())
            ->selectRaw("date_trunc('week', done_at at time zone ?)::date as week, count(*) as n, count(*) filter (where (done_at at time zone ?)::date <= due_on) as good", [$country->timezone, $country->timezone])->groupByRaw('1')->get()->keyBy('week');
        $weeks = array_map(fn (int $i): Carbon => $from->copy()->addWeeks($i), range(0, $this->rules->weeks - 1));

        return ['labels' => array_map(fn (Carbon $w): string => $w->format('j M'), $weeks), 'inTime' => array_map(fn (Carbon $w): int => (int) ($rows->get($w->toDateString())->good ?? 0), $weeks), 'late' => array_map(fn (Carbon $w): int => (int) ($rows->get($w->toDateString())->n ?? 0) - (int) ($rows->get($w->toDateString())->good ?? 0), $weeks)];
    }
}
