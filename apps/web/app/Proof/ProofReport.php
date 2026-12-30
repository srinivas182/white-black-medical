<?php

declare(strict_types=1);

namespace App\Proof;

use App\Access\Ability;
use App\Bills\Bill;
use App\Bills\Payment;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Claims\Claim;
use App\Claims\ClaimAnswer;
use App\Claims\ClaimCheck;
use App\Claims\CodeHints;
use App\Country\Country;
use App\Look\Looks;
use App\Patients\Deaths;
use App\StayClaims\StayClaimPapers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Papers, letters and pages in the shape that screens need. */
final readonly class ProofReport
{
    private const int MOST = 100;

    public function __construct(private ProofRules $rules, private ProofDesk $desk, private AppealDesk $appeals) {}

    /** What waits: papers for the person who treated, and for the desk questions, papers to give and letters. */
    public function waiting(StaffMember $me): int
    {
        return ($me->may(Ability::ConfirmCodes) ? $this->mine($me)->count() : 0) + ($me->may(Ability::WorkClaims) ? $this->deskWaits() : 0);
    }

    /** @return array{waiting: int} */
    public function short(StaffMember $me): array
    {
        return ['waiting' => $this->waiting($me)];
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = Carbon::parse($country->today()->toDateString());
        $work = $me->may(Ability::WorkClaims);
        $asks = ClaimAsk::query()->where('state', 'open')->when(! $work, fn ($q) => $q->whereIn('id', $this->mine($me)->pluck('id')))->orderBy('until')->orderBy('id')->limit(self::MOST)->get()->toBase();
        $letters = ! $work ? collect() : ClaimAppeal::query()->whereIn('state', AppealDesk::OPEN)->oldest()->oldest('id')->limit(self::MOST)->get()->toBase();
        $questions = ! $work ? collect() : ClaimQuestion::query()->whereNull('answered_at')->oldest()->oldest('id')->limit(self::MOST)->get()->toBase();
        $doors = ! $work ? collect() : ClaimDoor::query()->where(fn ($q) => $q->where(fn ($o) => $o->whereNull('stopped_at')->where('until', '>', now()))->orWhereIn('id', $questions->pluck('door_id')->all()))->oldest('until')->oldest('id')->limit(self::MOST)->get()->toBase();
        $claims = Claim::query()->with('bill')->whereKey([...$asks->pluck('claim_id'), ...$letters->pluck('claim_id'), ...$doors->pluck('claim_id')])->get()->toBase()->keyBy('id');
        $patients = ClaimCheck::patients($claims->values());
        $papers = ClaimProof::query()->whereIn('ask_id', $asks->pluck('id')->all())->get()->groupBy('ask_id');
        $about = fn (string $id): array => ['claimId' => $id, 'bill' => $claims[$id]->bill->number, 'patient' => $patients[$claims[$id]->patient_id]->name(), 'scheme' => (string) ($claims[$id]->bill->details['medicalAid']['scheme'] ?? ''), 'cents' => $claims[$id]->bill->total_cents];
        $since = $today->copy()->subDays($this->rules->number('days'))->toDateString();
        $past = ! $work ? collect() : ClaimAsk::query()->where('state', 'given')->where('given_on', '>=', $since)->get(['id', 'centre_id', 'until', 'given_on'])->toBase();
        $done = ! $work ? collect() : ClaimAppeal::query()->whereIn('state', ['won', 'part', 'lost', 'silent'])->where('result_on', '>=', $since)->limit(2000)->get()->toBase();

        return [
            'work' => $work,
            'asks' => array_values($asks->map(fn (ClaimAsk $a): array => [...$about($a->claim_id), 'id' => $a->id, 'until' => $a->until, 'days' => (int) $today->diffInDays(Carbon::parse($a->until), false), 'step' => $this->step($a, $papers->get($a->id, collect())), 'ready' => $papers->get($a->id, collect())->where('state', '<>', 'wanted')->count(), 'all' => $papers->get($a->id, collect())->count()])->all()),
            'letters' => array_values($letters->map(fn (ClaimAppeal $a): array => [...$about($a->claim_id), 'id' => $a->id, 'state' => $a->state, 'open' => $a->cents, 'to' => $a->body['to'], 'due' => $due = $a->given_on === null ? null : Carbon::parse($a->given_on)->addDays($this->rules->number('answerDays'))->toDateString(), 'days' => $due === null ? null : (int) $today->diffInDays(Carbon::parse($due), false)])->all()),
            'doors' => array_values($doors->map(fn (ClaimDoor $d): array => [...$about($d->claim_id), 'id' => $d->id, 'who' => $d->who['name'], 'company' => $d->who['company'], 'until' => $d->until->copy()->setTimezone($country->timezone)->format('Y-m-d H:i'), 'questions' => $questions->where('door_id', $d->id)->count()])->all()),
            'numbers' => ['open' => $asks->count(), 'late' => $asks->filter(fn (ClaimAsk $a): bool => $a->until < $today->toDateString())->count(), 'given' => $past->count(), 'inTime' => $past->filter(fn (ClaimAsk $a): bool => $a->given_on <= $a->until)->count(), 'asked' => $done->count(), 'won' => $done->whereIn('state', ['won', 'part'])->count(), 'wonCents' => (int) $done->sum('won_cents'), 'bankCents' => $this->inBank($done), 'questions' => $questions->count()],
            'weeks' => $this->weeks($today, $past), 'schemes' => $this->group($done, fn (ClaimAppeal $a): string => $a->body['scheme'] ?: 'Without a name'), 'reasons' => $this->group($done, fn (ClaimAppeal $a): string => $a->body['reason'] ?: 'No reason was given'),
        ];
    }

    /** @return array<string, mixed> Everything about the proof for one claim */
    public function claim(Claim $claim, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = StaffMember::query()->pluck('name', 'id');
        $at = fn (Carbon $t): string => $t->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
        [$work, $treated] = [$me->may(Ability::WorkClaims), $this->desk->mayRelease($claim, $me)];
        $patient = ClaimCheck::patients(collect([$claim]))[$claim->patient_id];
        $asks = ClaimAsk::query()->where('claim_id', $claim->id)->whereNot('state', 'gone')->latest()->latest('id')->limit(10)->get();
        $papers = ClaimProof::query()->whereIn('ask_id', $asks->modelKeys())->orderBy('id')->get()->groupBy('ask_id');
        $answer = $claim->state === 'given' ? ClaimAnswer::query()->find($claim->answer_id) : null;
        $open = $asks->firstWhere('state', 'open');
        $wants = $open !== null && $treated && $papers->get($open->id, collect())->contains('state', 'wanted');
        $letters = ! $work ? collect() : ClaimAppeal::query()->where('claim_id', $claim->id)->whereNot('state', 'off')->latest()->latest('id')->get()->toBase();
        $step = $work ? $this->appeals->step($claim, $answer, $centre) : null;
        $writes = $answer !== null && ($step !== null || $letters->contains('state', 'draft'));

        return [
            'claim' => ['id' => $claim->id, 'bill' => $claim->bill->number, 'patient' => $patient->name(), 'scheme' => (string) ($claim->bill->details['medicalAid']['scheme'] ?? ''), 'day' => $claim->day, 'cents' => $claim->bill->total_cents, 'open' => max(0, $claim->bill->open()), 'state' => $claim->state],
            'may' => ['work' => $work, 'release' => $treated], 'kinds' => $this->rules->kinds($this->desk->ofStay($claim, $centre)), 'died' => Deaths::has($claim->patient_id), 'today' => $country->today()->toDateString(), 'country' => $centre->country,
            'answer' => $answer === null || ! $work ? null : ['kind' => $answer->kind, 'day' => $answer->day, 'until' => $answer->until, 'words' => $this->appeals->reason($answer), 'read' => $answer->confirmed_at !== null],
            'asks' => array_values($asks->map(fn (ClaimAsk $a): array => [
                'id' => $a->id, 'day' => $a->day, 'until' => $a->until, 'days' => (int) Carbon::parse($country->today()->toDateString())->diffInDays(Carbon::parse($a->until), false), 'words' => $a->words, 'state' => $a->state, 'by' => (string) $names->get($a->made_by),
                'papers' => array_values($papers->get($a->id, collect())->map(fn (ClaimProof $p): array => ['id' => $p->id, 'kind' => $p->kind, 'state' => $p->state, 'why' => $p->why, 'by' => (string) $names->get($p->done_by), 'at' => $p->done_at === null ? null : $at($p->done_at)])->all()),
                'health' => $this->desk->hasHealth($papers->get($a->id, collect())), 'agreed' => $a->agreed, 'agreedWay' => $a->agreed_way, 'agreedAt' => $a->agreed_at === null ? null : $at($a->agreed_at), 'missing' => $a->state === 'open' ? $this->desk->missing($a) : [], 'givenWay' => $a->given_way, 'givenOn' => $a->given_on,
            ])->all()),
            'drafts' => (object) ($wants && $this->desk->ofStay($claim, $centre) ? app(StayClaimPapers::class)->drafts($claim, array_values($papers->get($open->id, collect())->where('state', 'wanted')->pluck('kind')->all()), $centre) : []),
            'sources' => $wants ? $this->desk->sources($claim, $centre) : null, 'note' => $wants && $me->may(Ability::ReadNotes) ? (CodeHints::note($claim, $patient, $me)->body['think'] ?? null) : null,
            'letters' => array_values($letters->map(fn (ClaimAppeal $a): array => ['id' => $a->id, 'step' => $a->step, 'state' => $a->state, 'cents' => $a->cents, 'to' => $a->body['to'], 'keys' => array_column($a->body['parts'], 'key'), 'own' => $a->body['own'], 'signer' => $a->body['signer'], 'givenOn' => $a->given_on, 'due' => $a->given_on === null ? null : Carbon::parse($a->given_on)->addDays($this->rules->number('answerDays'))->toDateString(), 'resultOn' => $a->result_on, 'won' => $a->won_cents])->all()),
            'step' => $step, 'sentences' => $writes ? $this->appeals->sentences($claim, $answer, $centre) : [],
            'doors' => $this->doors($claim->id, $country, $work),
        ];
    }

    /** @return array<string, mixed> One paper as it was released */
    public function paper(ClaimProof $paper, Centre $centre): array
    {
        $claim = Claim::query()->with('bill')->findOrFail(ClaimAsk::query()->findOrFail($paper->ask_id)->claim_id);
        $d = $claim->bill->details;

        return ['kind' => $paper->kind, 'body' => $paper->body, 'patient' => $d['patient'], 'member' => $d['medicalAid']['member'] ?? '', 'bill' => $claim->bill->number, 'day' => $claim->day, 'at' => $paper->done_at?->copy()->setTimezone(Country::of($centre->country)->timezone)->format('Y-m-d H:i'), 'look' => app(Looks::class)->of($centre)->front(), 'centre' => app(Looks::class)->of($centre)->name()];
    }

    /** @return array<string, mixed> */
    public function letter(ClaimAppeal $a, Centre $centre): array
    {
        return ['id' => $a->id, 'claimId' => $a->claim_id, 'state' => $a->state, 'step' => $a->step, 'cents' => $a->cents, ...$a->body, 'signedAt' => $a->signed_at?->copy()->setTimezone(Country::of($centre->country)->timezone)->format('Y-m-d H:i'), 'today' => Country::of($centre->country)->today()->toDateString(), 'seen' => $this->appeals->fingerprint($a), 'look' => app(Looks::class)->of($centre)->front()];
    }

    /**
     * One bill in the account of the patient: what is asked for, the papers to read, who may look, and who did.
     *
     * @return ?array{asks: list<array<string, mixed>>, doors: list<array<string, mixed>>} Null: nothing of this kind
     */
    public function forPatient(Bill $bill, Centre $centre): ?array
    {
        $claim = ! $this->desk->on($centre) ? null : Claim::query()->where('bill_id', $bill->id)->first();

        if ($claim === null) {
            return null;
        }

        $country = Country::of($centre->country);
        $asks = ClaimAsk::query()->where('claim_id', $claim->id)->whereNot('state', 'gone')->latest()->latest('id')->limit(10)->get();
        $papers = ClaimProof::query()->whereIn('ask_id', $asks->modelKeys())->orderBy('id')->get()->groupBy('ask_id');
        // While a paper is still being written, there is nothing to read.
        $rows = $asks->filter(fn (ClaimAsk $a): bool => ! $papers->get($a->id, collect())->contains('state', 'wanted') && $this->desk->hasHealth($papers->get($a->id, collect())));
        $doors = $this->doors($claim->id, $country, false);

        return $rows->isEmpty() && $doors === [] ? null : [
            'asks' => array_values($rows->map(fn (ClaimAsk $a): array => ['id' => $a->id, 'day' => $a->day, 'agreed' => $a->agreed, 'given' => $a->given_on, 'papers' => array_values($papers->get($a->id, collect())->where('state', 'ready')->map(fn (ClaimProof $p): array => ['kind' => $p->kind, 'body' => $this->rules->isHealth($p->kind) ? $p->body : null])->all())])->all()),
            'doors' => $doors,
        ];
    }

    /**
     * Bills with papers that the patient can read now, and has not answered.
     *
     * @param  list<string>  $bills
     * @return list<string>
     */
    public function undecided(array $bills, Centre $centre): array
    {
        $claims = ! $this->desk->on($centre) ? collect() : Claim::query()->whereIn('bill_id', $bills)->pluck('bill_id', 'id');
        $asks = $claims->isEmpty() ? collect() : ClaimAsk::query()->whereIn('claim_id', $claims->keys())->where('state', 'open')->whereNull('agreed')->get()->toBase();

        return array_values($asks->filter(fn (ClaimAsk $a): bool => ! ($papers = $this->desk->papers($a))->contains('state', 'wanted') && $this->desk->hasHealth($papers))->map(fn (ClaimAsk $a): string => (string) $claims[$a->claim_id])->all());
    }

    /** @return list<array<string, mixed>> */
    private function doors(string $claimId, Country $country, bool $work): array
    {
        $doors = ClaimDoor::query()->where('claim_id', $claimId)->latest()->latest('id')->limit(10)->get();
        $looks = ClaimLook::query()->whereIn('door_id', $doors->modelKeys())->latest('id')->limit(500)->get()->toBase()->groupBy('door_id');
        $questions = ! $work ? collect() : ClaimQuestion::query()->whereIn('door_id', $doors->modelKeys())->oldest()->oldest('id')->get()->toBase()->groupBy('door_id');
        $at = fn (Carbon $t): string => $t->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');

        return array_values($doors->map(fn (ClaimDoor $d): array => [
            'id' => $d->id, 'who' => $d->who['name'], 'company' => $d->who['company'], 'until' => $at($d->until), 'live' => $d->stopped_at === null && $d->until->isFuture(), 'stopped' => $d->stopped_why,
            'looks' => array_values($looks->get($d->id, collect())->take(50)->map(fn (ClaimLook $l): array => ['id' => $l->id, 'what' => $l->what, 'at' => $at($l->created_at)])->all()),
            'questions' => array_values($questions->get($d->id, collect())->map(fn (ClaimQuestion $q): array => ['id' => $q->id, 'words' => $q->words, 'answer' => $q->answer, 'at' => $at($q->created_at)])->all()),
        ])->all());
    }

    /** @return Builder<ClaimAsk> Where this person has to release a paper */
    private function mine(StaffMember $me): Builder
    {
        return ClaimAsk::query()->where('state', 'open')->whereIn('id', ClaimProof::query()->where('state', 'wanted')->select('ask_id'))
            ->whereIn('claim_id', Claim::query()->where(fn ($q) => $q->where('person_id', $me->id)->orWhereIn('person_id', StaffMember::query()->where('status', 'stopped')->select('id')))->select('id'));
    }

    /** Papers that can go or need the yes at the desk, questions, and letters to sign, to send or without an answer. */
    private function deskWaits(): int
    {
        $asks = ClaimAsk::query()->where('state', 'open')->whereNotIn('id', ClaimProof::query()->where('state', 'wanted')->select('ask_id'))->count();
        $late = now()->subDays($this->rules->number('answerDays'))->toDateString();

        return $asks + ClaimQuestion::query()->whereNull('answered_at')->count() + ClaimAppeal::query()->where(fn ($q) => $q->whereIn('state', ['draft', 'signed'])->orWhere(fn ($o) => $o->where('state', 'given')->where('given_on', '<', $late)))->count();
    }

    /** @param  Collection<int, ClaimProof>  $papers */
    private function step(ClaimAsk $ask, Collection $papers): string
    {
        return match (true) {
            $papers->contains('state', 'wanted') => 'doctor', $this->desk->hasHealth($papers) && $ask->agreed === null => 'patient', $this->desk->hasHealth($papers) && $ask->agreed === 'no' => 'no', default => 'give',
        };
    }

    /** @param  Collection<int, ClaimAppeal>  $done */
    private function inBank(Collection $done): int
    {
        return (int) Payment::query()->whereKey(ClaimAnswer::query()->whereKey($done->pluck('result_id')->filter()->all())->whereNotNull('payment_id')->pluck('payment_id')->all())->sum('amount_cents');
    }

    /**
     * @param  Collection<int, ClaimAsk>  $past
     * @return array{labels: list<string>, inTime: list<int>, late: list<int>}
     */
    private function weeks(Carbon $today, Collection $past): array
    {
        $from = $today->copy()->startOfWeek()->subWeeks($this->rules->number('weeks') - 1);
        $weeks = array_map(fn (int $i): string => $from->copy()->addWeeks($i)->toDateString(), range(0, $this->rules->number('weeks') - 1));
        $by = $past->groupBy(fn (ClaimAsk $a): string => Carbon::parse((string) $a->given_on)->startOfWeek()->toDateString());
        $count = fn (bool $late): array => array_map(fn (string $w): int => $by->get($w, collect())->filter(fn (ClaimAsk $a): bool => ($a->given_on > $a->until) === $late)->count(), $weeks);

        return ['labels' => array_map(fn (string $w): string => Carbon::parse($w)->format('j M'), $weeks), 'inTime' => $count(false), 'late' => $count(true)];
    }

    /**
     * @param  Collection<int, ClaimAppeal>  $done
     * @param  callable(ClaimAppeal): string  $of
     * @return list<array{name: string, all: int, won: int, cents: int}>
     */
    private function group(Collection $done, callable $of): array
    {
        $rows = $done->groupBy($of)->map(fn (Collection $g, string|int $name): array => ['name' => (string) $name, 'all' => $g->count(), 'won' => $g->whereIn('state', ['won', 'part'])->count(), 'cents' => (int) $g->sum('won_cents')]);

        return array_values($rows->sortByDesc('all')->take(8)->all());
    }
}
