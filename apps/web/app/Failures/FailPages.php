<?php

declare(strict_types=1);

namespace App\Failures;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Checks\PolicyReport;
use App\Country\Country;
use App\Quality\QualityTask;
use App\Wards\PaperDesk;
use App\Wards\PaperPages;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Plans, practices and calls to the support, on the pages of a hospital. */
final readonly class FailPages
{
    public function __construct(private FailRules $rules, private NightReport $nights, private PaperDesk $paper, private PaperPages $papers) {}

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = $this->names();
        $today = $country->today();
        $all = FailPractice::query()->with('plan')->orderByDesc('created_at')->orderByDesc('id')->limit(200)->get();
        $running = $all->firstWhere('ended_at', null);
        $over = $all->whereNotNull('ended_at')->values();
        $open = $over->mapWithKeys(fn (FailPractice $p): array => [$p->id => $this->left($p)]);
        $rows = $over->take($this->rules->number('boardShows'))->map(fn (FailPractice $p): array => $this->row($p, (int) $open->get($p->id), $names, $country))->values();
        $calls = NightCall::query()->with('alarm.taker')->where('for_centre_id', $centre->id)->orderByDesc('created_at')->limit(8)->get();
        $now = $this->nights->open($centre);
        $chart = $rows->where('stopped', false)->reverse()->values();
        $paper = $this->paper->on($centre) ? $this->papers->board($centre, $me) : null;

        return [
            'today' => $today->toDateString(), 'running' => $running === null ? null : ['id' => $running->id, 'kind' => $running->plan->kind, 'places' => $running->places, 'lead' => (string) $names->get($running->made_by)],
            'kinds' => array_map(function (string $kind) use ($over, $names, $me, $country, $today): array {
                $plan = FailDesk::agreed($kind);
                $waits = FailPlan::query()->where(['kind' => $kind, 'state' => 'waits'])->first();
                // A practice that was stopped by something real does not count as practised.
                $last = $over->first(fn (FailPractice $p): bool => $p->plan->kind === $kind && ! $p->stopped);
                $day = $last?->created_at->copy()->setTimezone($country->timezone)->toDateString();
                $next = $plan === null ? null : ($day === null ? $today->toDateString() : Carbon::parse($day)->addDays($plan->days)->toDateString());

                return ['kind' => $kind, 'plan' => $plan === null ? null : $this->plan($plan, $names, $me), 'waits' => $waits === null ? null : $this->plan($waits, $names, $me), 'last' => $day, 'next' => $next, 'due' => $next !== null && $next <= $today->toDateString()];
            }, array_keys($this->rules->kinds)),
            'rows' => $rows->all(), 'open' => (int) $open->sum(), 'call' => $now === null ? null : $this->nights->view($now, $country), 'calls' => array_values($calls->map(fn (NightCall $c): array => $this->nights->view($c, $country))->all()),
            // What each ward has practised by itself stands on the page Without network. It is only shown here, not typed twice.
            'wards' => $paper === null ? null : array_map(fn (array $w): array => ['name' => $w['name'], 'printed' => $w['printed']['at'] ?? null, 'drill' => $w['drill']], $paper['wards']), 'numbers' => $paper === null ? null : count($paper['numbers']),
            'team' => $this->team(), 'can' => ['lead' => $me->may(Ability::LeadFailures), 'paper' => $me->may(Ability::UseWardPaper) || $me->may(Ability::SetWardPaper)],
            'chart' => ['labels' => array_column($chart->all(), 'day'), 'worked' => array_column($chart->all(), 'worked'), 'missed' => array_map(fn (array $r): int => $r['all'] - $r['worked'], $chart->all())],
        ];
    }

    /** @return array<string, mixed> The plan to print. When the program is gone, it hangs on the wall */
    public function sheet(string $id, Centre $centre, StaffMember $me): array
    {
        $plan = FailPlan::query()->where('state', 'agreed')->findOrFail($id);
        $card = $this->papers->card($centre);

        return ['centre' => $card['centre'], 'day' => $card['day'], 'plan' => $this->plan($plan, $this->names(), $me), 'numbers' => $this->paper->on($centre) ? $card['numbers'] : [], 'newer' => FailDesk::agreed($plan->kind)?->id !== $plan->id];
    }

    /** @return array<string, mixed> */
    public function practice(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = $this->names();
        $p = FailPractice::query()->with('plan')->findOrFail($id);
        $call = NightCall::query()->with('alarm.taker')->where(['for_centre_id' => $centre->id, 'practice_id' => $p->id])->orderByDesc('created_at')->first();
        $tasks = QualityTask::query()->where('practice_id', $p->id)->get()->keyBy('line');
        $alone = PolicyReport::alone($me);
        $today = $country->today()->toDateString();

        return [
            'id' => $p->id, 'kind' => $p->plan->kind, 'places' => $p->places, 'lead' => (string) $names->get($p->made_by), 'people' => array_map(fn (string $m): string => (string) $names->get($m), $p->people), 'began' => $p->created_at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i'),
            'start' => $p->created_at->toIso8601ZuluString('millisecond'), 'tick' => ($p->ended_at ?? now())->toIso8601ZuluString('millisecond'), 'on' => $p->ended_at === null, 'stopped' => $p->stopped, 'minutes' => (int) $p->created_at->diffInMinutes($p->ended_at ?? now()), 'words' => $p->words,
            'steps' => array_values(FailDesk::steps($p)->map(fn (array $s): array => ['key' => $s['key'], 'words' => $s['words'], 'who' => $s['who'], 'minutes' => $s['minutes'], 'state' => $s['state'], 'after' => $s['at'] === null ? null : (int) $p->created_at->diffInMinutes($s['at']), 'said' => $s['said'], 'by' => $s['by'] === null ? null : (string) $names->get($s['by'])])->all()),
            'points' => array_values(FailDesk::points($p)->map(function (array $s) use ($tasks, $names, $alone, $me, $today): array {
                $t = $tasks->get($s['key']);

                return ['key' => $s['key'], 'words' => $s['words'], 'said' => $s['said'], 'task' => $t === null ? null : ['id' => $t->id, 'title' => $t->title, 'who' => (string) $names->get($t->for_id), 'due' => $t->due_on, 'late' => $t->done_at === null && $t->due_on < $today, 'state' => $t->done_at === null ? 'open' : ($t->look === 'wait' ? 'look' : 'fine'), 'mayLook' => $t->look === 'wait' && $me->may(Ability::LeadFailures) && ($alone || $t->done_by !== $me->id), 'note' => $t->note]];
            })->all()),
            'call' => $call === null ? null : $this->nights->view($call, $country),
        ];
    }

    /** @return list<array{id: string, name: string}> */
    public function team(): array
    {
        return array_values(StaffMember::query()->where('status', 'active')->orderBy('id')->get()->sortBy('name')->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all());
    }

    /**
     * @param  Collection<array-key, string>  $names
     * @return array<string, mixed>
     */
    private function row(FailPractice $p, int $open, Collection $names, Country $country): array
    {
        $steps = FailDesk::steps($p);

        return ['id' => $p->id, 'kind' => $p->plan->kind, 'places' => $p->places, 'day' => $p->created_at->copy()->setTimezone($country->timezone)->toDateString(), 'minutes' => (int) $p->created_at->diffInMinutes($p->ended_at ?? now()), 'worked' => $steps->where('state', 'done')->count(), 'all' => $steps->count(), 'open' => $open, 'stopped' => $p->stopped, 'lead' => (string) $names->get($p->made_by)];
    }

    /** What nobody has repaired and looked at yet. */
    private function left(FailPractice $p): int
    {
        $fine = QualityTask::query()->where('practice_id', $p->id)->whereNotNull('done_at')->where('look', '<>', 'wait')->pluck('line')->all();

        return FailDesk::points($p)->except($fine)->count();
    }

    /**
     * @param  Collection<array-key, string>  $names
     * @return array<string, mixed>
     */
    private function plan(FailPlan $p, Collection $names, StaffMember $me): array
    {
        return ['id' => $p->id, 'kind' => $p->kind, 'steps' => $p->steps, 'days' => $p->days, 'words' => $p->words, 'by' => (string) $names->get($p->made_by), 'at' => $p->created_at->toDateString(), 'mine' => $p->made_by === $me->id, 'agreed' => $p->state !== 'agreed' || $p->answered_at === null ? null : ['by' => (string) $names->get((string) $p->answered_by), 'at' => $p->answered_at->toDateString()]];
    }

    /** @return Collection<array-key, string> */
    private function names(): Collection
    {
        return StaffMember::query()->pluck('name', 'id')->toBase();
    }
}
