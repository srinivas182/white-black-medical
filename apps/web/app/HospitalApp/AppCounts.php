<?php

declare(strict_types=1);

namespace App\HospitalApp;

use App\AfterHome\AfterLine;
use App\BeforeOperation\Operation;
use App\BeforeOperation\OperationLine;
use App\Centres\Centre;
use App\Country\Country;
use App\GoingHome\HomePages;
use App\GoingHome\HomePaper;
use App\GoingHome\HomeTold;
use App\HospitalDay\PatientNeed;
use App\HospitalDay\RoundQuestion;
use App\Wards\Stay;
use App\Wards\StayAnswer;
use App\Wards\StayForm;
use App\Wards\StayPaper;
use App\Wards\StayPlan;
use App\Wards\StayThing;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * How patients of one hospital get along with the app, week by week. Sums only.
 * It counts what somebody did or did not do. It never reads what they wrote.
 */
final class AppCounts
{
    /** @var array<string, array<string, array{of: int, done: int, waits: list<int>}>> By week, then by step or kind of question */
    private array $weeks = [];

    private Country $country;

    public function __construct(private readonly AppRules $rules, private readonly HomePages $pages) {}

    /** The Monday of the oldest week that is shown. */
    public static function first(Country $country, AppRules $rules): Carbon
    {
        return $country->today()->startOfWeek()->subWeeks($rules->number('weeks') - 1);
    }

    /** @return array<string, array<string, array{of: int, done: int, waits: list<int>}>> */
    public function of(Centre $centre): array
    {
        $this->weeks = [];
        $this->country = Country::of($centre->country);
        $from = self::first($this->country, $this->rules);
        $this->before($from);
        $this->inside($from);
        $this->after($from);

        return $this->weeks;
    }

    private function before(Carbon $from): void
    {
        $plans = StayPlan::query()->whereIn('state', ['planned', 'here'])->whereBetween('day', [$from->toDateString(), $this->country->today()->toDateString()])->get(['id', 'patient_id', 'day']);
        // Who does not have the app cannot stop in it.
        $app = $this->pages->inApp(array_values($plans->pluck('patient_id')->unique()->all()));
        $plans = $plans->filter(fn (StayPlan $p): bool => $app->has($p->patient_id))->keyBy('id');
        $ids = $plans->keys()->all();
        $forms = StayForm::query()->whereIn('plan_id', $ids)->get(['plan_id', 'packed', 'filled_at', 'written_by'])->keyBy('plan_id');
        $papers = StayPaper::query()->where('active', true)->pluck('id');
        $answers = StayAnswer::query()->whereIn('plan_id', $ids)->whereIn('paper_id', $papers)->distinct()->get(['plan_id', 'paper_id'])->countBy('plan_id');
        $things = StayThing::query()->where('active', true)->exists();

        foreach ($plans as $id => $p) {
            $week = $this->week($p->day);
            $form = $forms->get($id);
            $this->step($week, 'form', $form?->filled_at !== null && $form->written_by === null);
            $papers->isEmpty() || $this->step($week, 'papers', ($answers[$id] ?? 0) >= $papers->count());
            $things && $this->step($week, 'pack', ($form->packed ?? []) !== []);
        }

        $operations = Operation::query()->whereNull('off_at')->whereIn('plan_id', $ids)->get(['id', 'plan_id']);
        $lines = OperationLine::query()->whereIn('operation_id', $operations->pluck('id'))->whereNull('staff_id')->whereIn('kind', ['answers', 'times', 'read'])->distinct()->get(['operation_id', 'kind'])->groupBy('operation_id');

        foreach ($operations as $o) {
            $week = $this->week($plans[$o->plan_id]->day);
            $did = $lines->get($o->id)?->pluck('kind')->all() ?? [];

            foreach (['answers' => 'questions', 'times' => 'times', 'read' => 'read'] as $kind => $key) {
                $this->step($week, $key, in_array($kind, $did, true));
            }
        }

        $this->asked('operation', OperationLine::query()->whereIn('kind', ['ask', 'reply'])->where('created_at', '>=', $from)->orderBy('id')->get());
    }

    private function inside(Carbon $from): void
    {
        foreach (RoundQuestion::query()->whereNull('off_at')->where('created_at', '>=', $from)->get(['id', 'created_at', 'answered_at']) as $q) {
            $this->ask('round', $q->created_at, $q->answered_at);
        }

        // Taken back by the patient: nobody of the ward had to come.
        foreach (PatientNeed::query()->where('created_at', '>=', $from)->where(fn ($q) => $q->whereNull('done_at')->orWhereNotNull('done_by'))->get(['id', 'kind', 'created_at', 'coming_at', 'done_at']) as $n) {
            $this->ask($n->kind, $n->created_at, $n->coming_at ?? $n->done_at);
        }
    }

    private function after(Carbon $from): void
    {
        $papers = HomePaper::query()->whereNull('off_at')->where('signed_at', '>=', $from)->get(['id', 'stay_id', 'signed_at']);
        $asked = AfterLine::query()->where('kind', 'asked')->where('created_at', '>=', $from)->get(['id', 'stay_id', 'created_at']);
        $patients = Stay::query()->whereKey($papers->pluck('stay_id')->merge($asked->pluck('stay_id'))->unique()->all())->pluck('patient_id', 'id');
        $app = $this->pages->inApp(array_values($patients->unique()->all()));
        $has = fn (string $stay): bool => isset($patients[$stay]) && $app->has($patients[$stay]);
        $read = HomeTold::query()->whereIn('paper_id', $papers->pluck('id'))->where('kind', 'read')->whereNull('staff_id')->pluck('paper_id')->flip();
        $said = AfterLine::query()->whereIn('stay_id', $asked->pluck('stay_id'))->where('kind', 'said')->whereNull('staff_id')->pluck('stay_id')->flip();

        foreach ($papers as $p) {
            $p->signed_at !== null && $has($p->stay_id) && $this->step($this->week($p->signed_at), 'page', $read->has($p->id));
        }

        foreach ($asked as $l) {
            $has($l->stay_id) && $this->step($this->week($l->created_at), 'after', $said->has($l->stay_id));
        }

        $this->asked('home', HomeTold::query()->whereIn('kind', ['ask', 'reply'])->where('created_at', '>=', $from)->orderBy('id')->get());
    }

    /** @param  Collection<int, OperationLine>|Collection<int, HomeTold>  $lines  Questions and replies */
    private function asked(string $key, Collection $lines): void
    {
        $replies = $lines->where('kind', 'reply')->keyBy(fn (OperationLine|HomeTold $l): int => (int) $l->body['of']);

        foreach ($lines->where('kind', 'ask') as $l) {
            $this->ask($key, $l->created_at, $replies->get($l->id)?->created_at);
        }
    }

    private function step(string $week, string $key, bool $done): void
    {
        $was = $this->weeks[$week][$key] ?? ['of' => 0, 'done' => 0, 'waits' => []];
        $this->weeks[$week][$key] = ['of' => $was['of'] + 1, 'done' => $was['done'] + ($done ? 1 : 0), 'waits' => []];
    }

    private function ask(string $kind, Carbon $at, ?Carbon $answered): void
    {
        $week = $this->week($at);
        $was = $this->weeks[$week][$kind] ?? ['of' => 0, 'done' => 0, 'waits' => array_fill(0, count($this->rules->waits) + 1, 0)];
        $group = $answered === null ? count($this->rules->waits) : self::group($at->diffInHours($answered), $this->rules->waits);
        $was['waits'][$group]++;
        $this->weeks[$week][$kind] = ['of' => $was['of'] + 1, 'done' => $was['done'] + ($answered === null ? 0 : 1), 'waits' => array_values($was['waits'])];
    }

    /** @param  list<int>  $limits */
    private static function group(float $hours, array $limits): int
    {
        foreach ($limits as $n => $limit) {
            if ($hours < $limit) {
                return $n;
            }
        }

        return count($limits);
    }

    private function week(Carbon|string $at): string
    {
        // A day has no time zone. A moment has one.
        return (is_string($at) ? Carbon::parse($at) : $at->copy()->setTimezone($this->country->timezone))->startOfWeek()->toDateString();
    }
}
