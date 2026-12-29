<?php

declare(strict_types=1);

namespace App\Wards;

use App\Booking\CareLink;
use App\Booking\LinkedFiles;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\Person;
use App\Look\Looks;
use App\Passport\OwnRecords;
use App\Privacy\AccountEvents;
use App\Refusal;
use Illuminate\Support\Carbon;

/** What a patient prepares at home, for the website and the app. Only for yourself and your young children. */
final readonly class MyStays
{
    public function __construct(private LinkedFiles $files, private PlanDesk $desk, private WardBook $book, private OwnRecords $records, private Looks $looks, private AccountEvents $events) {}

    /** @return array{rows: list<array<string, mixed>>, now: list<array<string, mixed>>} */
    public function page(Account $account): array
    {
        $rows = [];
        $now = [];

        foreach ($this->links($account) as $link) {
            array_push($now, ...$this->goesOn($link));
            array_push($rows, ...($this->files->inside($link, fn (Centre $centre): array => $this->desk->on($centre) ? $this->rows($centre, $link) : []) ?? []));
        }

        usort($rows, fn (array $a, array $b): int => [$a['day'], $a['id']] <=> [$b['day'], $b['id']]);

        return ['rows' => $rows, 'now' => $now];
    }

    /** Somebody is in hospital now, and may read what it costs. */
    public function now(Account $account): bool
    {
        foreach ($this->links($account) as $link) {
            if ($this->goesOn($link) !== []) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array<string, mixed>> Stays that go on, with what they cost until now */
    private function goesOn(CareLink $link): array
    {
        return $this->files->inside($link, fn (Centre $centre): array => array_map(fn (array $s): array => [...$s, 'who' => $link->person->first_name, 'centre' => $this->looks->of($centre)->name()], app(CaseReport::class)->forPatient($link->patient_id, $centre))) ?? [];
    }

    /** @return ?int How many are not ready. Null: nothing is planned */
    public function waits(Account $account): ?int
    {
        $rows = array_filter($this->page($account)['rows'], fn (array $r): bool => $r['state'] === 'planned');

        return $rows === [] ? null : count(array_filter($rows, fn (array $r): bool => ! $r['ready']));
    }

    /**
     * @param  array{medicines: string, allergies: string, more: string}  $health
     * @param  array{callName: string, callPhone: string, callWho: string, food: string, help: string}  $about
     */
    public function fill(Account $account, string $link, string $id, array $health, array $about): void
    {
        $centre = $this->change($account, $link, $id, function (StayPlan $plan, Centre $centre) use ($health, $about): string {
            StayForm::query()->updateOrCreate(['plan_id' => $plan->id], ['health' => $health, 'about' => $about, 'filled_at' => now(), 'written_by' => null, 'told_by' => null]);

            return $this->looks->of($centre)->name();
        });
        $this->events->add($account, 'stay_form', ['centre' => $centre]);
    }

    public function answer(Account $account, string $link, string $id, string $paper, bool $yes): void
    {
        $me = $account->people()->where('relation', 'self')->first();
        [$title, $centre] = $this->change($account, $link, $id, function (StayPlan $plan, Centre $centre, CareLink $link) use ($paper, $yes, $me): array {
            $of = StayPaper::query()->where('active', true)->find($paper) ?? throw new Refusal('The words of this paper have changed. Read them again.');
            // Kept beside the old answer, so everybody can see what was said when.
            $last = StayAnswer::query()->where(['plan_id' => $plan->id, 'paper_id' => $of->id])->orderByDesc('id')->first();
            $last?->answer === $yes || StayAnswer::create(['plan_id' => $plan->id, 'paper_id' => $of->id, 'answer' => $yes, 'by' => self::whoSays($me, $link->person)]);

            return [$of->title, $this->looks->of($centre)->name()];
        });
        $this->events->add($account, 'stay_answer', ['paper' => $title, 'centre' => $centre, 'answer' => $yes ? 'yes' : 'no']);
    }

    /** @param  list<string>  $things */
    public function packed(Account $account, string $link, string $id, array $things): void
    {
        $this->change($account, $link, $id, function (StayPlan $plan) use ($things): bool {
            $known = StayThing::query()->where('active', true)->whereKey($things)->pluck('id')->all();
            StayForm::query()->updateOrCreate(['plan_id' => $plan->id], ['packed' => array_values($known)]);

            return true;
        });
    }

    /** @return list<array<string, mixed>> For "download my data" */
    public function export(Account $account): array
    {
        return array_map(fn (array $r): array => [
            'person' => $r['who'], 'centre' => $r['centre'], 'day' => $r['day'], 'time' => $r['time'], 'medicines_allergies' => $r['health'], 'about' => $r['about'], 'cost' => $r['cost'], 'deposit' => $r['deposit'], 'permission_of_the_medical_aid' => $r['aid'],
            'papers' => array_map(fn (array $p): array => ['title' => $p['title'], 'words' => $p['body'], 'answer' => $p['answer'] === null ? null : ($p['answer'] ? 'yes' : 'no'), 'at' => $p['at']], $r['papers']),
        ], $this->page($account)['rows']);
    }

    /** A code from the desk was typed, and it is about you or your young child. */
    public static function sees(CareLink $link): bool
    {
        return $link->seesAll() && ($link->person->relation === 'self' || ! $link->person->isAdult());
    }

    /** @return list<array<string, mixed>> */
    private function rows(Centre $centre, CareLink $link): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $plans = StayPlan::query()->where('patient_id', $link->patient_id)->whereIn('state', ['planned', 'off'])->where('day', '>=', $today->toDateString())->orderBy('day')->orderBy('id')->limit(10)->get();

        if ($plans->isEmpty()) {
            return [];
        }

        $states = app(PlanReport::class)->states($plans->modelKeys());
        $papers = StayPaper::query()->where('active', true)->orderBy('place')->orderBy('id')->get();
        $things = StayThing::query()->where('active', true)->orderBy('place')->orderBy('id')->get();
        $answers = StayAnswer::query()->whereIn('plan_id', $plans->modelKeys())->orderBy('id')->get()->keyBy(fn (StayAnswer $a): string => "{$a->plan_id}/{$a->paper_id}");
        $forms = StayForm::query()->whereIn('plan_id', $plans->modelKeys())->get()->keyBy('plan_id');
        $costs = StayCost::query()->whereIn('plan_id', $plans->modelKeys())->orderBy('id')->get()->keyBy('plan_id');
        // How it was counted, when the hospital made it from its prices.
        $made = StayEstimate::query()->whereIn('cost_id', $costs->pluck('id'))->whereIn('plan_id', $plans->modelKeys())->get()->keyBy('cost_id');
        $doctors = StaffMember::query()->whereKey($plans->pluck('doctor_id')->filter()->all())->pluck('name', 'id');
        $before = app(AdmissionReport::class)->forPatient(array_values($plans->modelKeys()), $centre);
        $time = fn (?Carbon $at): ?string => $at?->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');

        return array_values($plans->map(function (StayPlan $p) use ($centre, $link, $today, $country, $states, $papers, $things, $answers, $forms, $costs, $doctors, $before, $made, $time): array {
            $form = $forms->get($p->id);
            $cost = $costs->get($p->id);

            return [
                'id' => $p->id, 'link' => $link->id, 'who' => $link->person->first_name, 'centre' => $this->looks->of($centre)->name(), 'state' => $p->state, 'day' => $p->day, 'time' => $p->time === null ? null : substr($p->time, 0, 5), 'days' => (int) $today->diffInDays(Carbon::parse($p->day, $country->timezone)),
                'nights' => $p->nights, 'doctor' => $p->doctor_id === null ? null : ($doctors[$p->doctor_id] ?? null), 'form' => $states[$p->id]['form'], 'ready' => $states[$p->id]['ready'], 'health' => $form?->health, 'about' => $form?->about, 'own' => $form?->health === null ? $this->records->forForm($link->person_id) : null,
                'papers' => array_values($papers->map(function (StayPaper $x) use ($p, $answers, $time): array {
                    $a = $answers->get("{$p->id}/{$x->id}");

                    return ['id' => $x->id, 'title' => $x->title, 'body' => $x->body, 'no' => $x->no, 'answer' => $a?->answer, 'at' => $time($a?->created_at)];
                })->all()),
                // Null: nothing was asked.
                'deposit' => $before[$p->id]['deposit'] ?? null, 'aid' => $before[$p->id]['aid'] ?? null,
                'cost' => $cost === null ? null : ['total' => $cost->total_cents, 'least' => $cost->least_cents, 'most' => $cost->most_cents, 'words' => $cost->words, 'at' => $time($cost->created_at), 'lines' => $made->get($cost->id)->lines ?? []],
                'things' => array_values($things->map(fn (StayThing $t): array => ['id' => $t->id, 'words' => $t->words, 'packed' => in_array($t->id, $form->packed ?? [], true)])->all()),
            ];
        })->all());
    }

    /**
     * @template T
     *
     * @param  callable(StayPlan, Centre, CareLink): T  $work
     * @return T
     */
    private function change(Account $account, string $linkId, string $id, callable $work): mixed
    {
        $link = CareLink::mine($account, $linkId);
        abort_unless(self::sees($link), 404);

        return $this->files->inside($link, function (Centre $centre, CareLink $link) use ($id, $work): mixed {
            abort_unless($this->desk->on($centre), 404);

            return $this->book->alone(function () use ($id, $work, $centre, $link): mixed {
                $plan = StayPlan::query()->where('patient_id', $link->patient_id)->findOrFail($id);
                $plan->state === 'planned' && $plan->day >= Country::of($centre->country)->today()->toDateString() || throw new Refusal('This can not be changed any more. Tell the people at the hospital.');

                return $work($plan, $centre, $link);
            });
        }) ?? abort(404);
    }

    /** @return list<CareLink> */
    private function links(Account $account): array
    {
        return array_values(CareLink::query()->with('person')->whereIn('person_id', $account->people()->select('id'))->oldest()->orderBy('id')->get()->filter(self::sees(...))->all());
    }

    private static function whoSays(?Person $me, Person $about): string
    {
        $name = $me === null ? 'The account of the patient' : "{$me->first_name} {$me->last_name}";

        return $about->relation === 'self' ? $name : "{$name}, for {$about->first_name}";
    }
}
