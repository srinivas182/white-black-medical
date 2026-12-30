<?php

declare(strict_types=1);

namespace App\Claims;

use App\Access\Ability;
use App\Bills\BillLine;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\ClaimStart\OwnChecks;
use App\ClaimTrial\SideBySide;
use App\Country\Country;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Patients\Patient;
use App\Prices\Service;
use App\Proof\ProofDesk;
use App\Proof\ProofReport;
use App\StayClaims\StayClaimBook;
use App\StayClaims\StayClaimDesk;
use App\StayClaims\StayCode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** What the pages of claims show. Codes only for who works with claims, and for the person who treated. */
final readonly class ClaimReport
{
    public function __construct(private ClaimRules $rules, private ClaimCheck $check, private ClaimDesk $desk, private CodeBook $codes, private ClaimNumbers $numbers, private LinkReport $link, private AnswerReport $answers) {}

    /** The number in the menu: codes that wait for this person, and claims that somebody can work on. */
    public function waiting(StaffMember $me): int
    {
        return ($me->may(Ability::ConfirmCodes) ? Claim::query()->where(['state' => 'open', 'person_id' => $me->id])->whereNull('confirmed_at')->count() : 0)
            + ($me->may(Ability::WorkClaims) ? Claim::query()->where('state', 'open')->whereNotNull('confirmed_at')->count() + $this->answers->waiting() : 0) + $this->proof($me);
    }

    /** Papers and letters that wait for this person. Nothing while the function is off. */
    private function proof(StaffMember $me): int
    {
        return app(ProofDesk::class)->on(Centre::query()->findOrFail($me->centre_id)) ? app(ProofReport::class)->waiting($me) : 0;
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        [$work, $confirm, $check] = [$me->may(Ability::WorkClaims), $me->may(Ability::ConfirmCodes), $me->may(Ability::CheckBenefits)];
        $claims = ! $work && ! $confirm ? collect() : Claim::query()->with(['bill.lines', 'bill.payments'])->when(! $work, fn ($q) => $q->where('person_id', $me->id))
            ->where(fn ($q) => $q->whereIn('state', ['open', 'ready', 'going'])->orWhere('updated_at', '>=', now()->subDays(30)))->orderByRaw("case state when 'open' then 0 when 'ready' then 1 when 'going' then 2 else 3 end")->orderByRaw('coalesce(back_until, until)')->limit(300)->get()->toBase();
        $rows = $this->rows($claims, $country, $me);
        $open = array_filter($rows, fn (array $r): bool => $r['state'] === 'open');
        $has = fn (array $r, bool $stop): bool => array_filter($r['problems'], fn (array $p): bool => $this->rules->problems[$p['key']]['stop'] === $stop) !== [];
        $missing = array_count_values(array_merge(...array_map(fn (array $r): array => array_values(array_unique(array_column($r['problems'], 'key'))), array_values($open))));
        arsort($missing);
        $setup = $this->numbers->typed();

        return [
            'may' => ['work' => $work, 'confirm' => $confirm, 'check' => $check, 'setup' => $work], 'rows' => $rows, 'toCheck' => $check ? $this->toCheck($country) : [], 'older' => $work ? $this->desk->older($centre)->count() : 0,
            'numbers' => [
                'doctor' => count(array_filter($open, fn (array $r): bool => ! $r['confirmed'])), 'repair' => count(array_filter($open, fn (array $r): bool => $r['confirmed'] && $has($r, true))),
                'ready' => count(array_filter($rows, fn (array $r): bool => $r['state'] === 'ready')), 'soon' => count(array_filter($rows, fn (array $r): bool => in_array($r['state'], ['open', 'ready'], true) && $r['days'] <= $this->rules->soonDays)),
            ],
            // Null: not here.
            'answers' => $work ? $this->answers->short($centre) : null,
            'link' => $work || $check ? $this->link->short($centre) : null,
            'proof' => $work || $confirm ? (app(ProofDesk::class)->on($centre) ? app(ProofReport::class)->short($me) : null) : null,
            'better' => $work && app(OwnChecks::class)->on($centre), 'side' => $work && app(SideBySide::class)->on($centre), 'learns' => app(CodeHints::class)->on($centre) && ($confirm || $me->may(Ability::SeeCodeNumbers)), 'openCents' => array_sum(array_column(array_filter($rows, fn (array $r): bool => in_array($r['state'], ['open', 'ready'], true)), 'cents')),
            'missing' => array_map(fn (int|string $k): array => ['key' => (string) $k, 'count' => $missing[$k]], array_slice(array_keys($missing), 0, 8)),
            'weeks' => $this->weeks($country, $work ? null : $me->id),
            'setup' => ['number' => $setup['centre'] !== '', 'codes' => ClaimService::query()->where('code', '<>', '')->count(), 'services' => Service::query()->where('offered', true)->count(), 'list' => $this->codes->now() !== null],
        ];
    }

    /** @return array<string, mixed> */
    public function claim(Claim $claim, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $row = $this->rows(collect([$claim]), $country, $me)[0];
        $confirm = $this->desk->mayConfirm($claim, $me);
        $patient = ClaimCheck::patients(collect([$claim]))[$claim->patient_id];
        $services = ClaimService::query()->get()->keyBy('service_id');
        $stay = app(StayClaimDesk::class)->on($centre) && app(StayClaimBook::class)->final($claim) !== null;
        $stayCodes = $stay ? StayCode::query()->pluck('code', 'item_id') : new Collection;
        $extra = $claim->extra ?? ['auth' => '', 'authUntil' => null, 'referral' => ''];
        $answer = $this->check->answer($claim);
        $at = fn (Carbon $t): string => $t->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
        $total = $claim->bill->total_cents;
        $aid = $answer->cents ?? ($answer?->left_over === 'none' ? 0 : null);

        return [
            ...$row, 'stay' => $stay && $me->may(Ability::SeeStayClaims), 'codes' => $claim->codes ?? [], 'confirmedBy' => $claim->confirmed_by === null ? '' : (string) StaffMember::query()->find($claim->confirmed_by)?->name, 'confirmedAt' => $claim->confirmed_at === null ? null : $at($claim->confirmed_at), 'question' => $claim->question ?? '',
            'lines' => array_values($claim->bill->lines->map(fn (BillLine $l): array => ['id' => (string) $l->getKey(), 'name' => $l->name, 'code' => $services->get($l->service_id)->code ?? (string) $stayCodes->get($l->service_id), 'quantity' => $l->quantity, 'cents' => $l->amount_cents])->all()),
            'auth' => $extra['auth'], 'authUntil' => $extra['authUntil'], 'referral' => $extra['referral'],
            'needs' => ['auth' => $claim->bill->lines->contains(fn (BillLine $l): bool => $services->get($l->service_id)->auth ?? false), 'referral' => $claim->bill->lines->contains(fn (BillLine $l): bool => $services->get($l->service_id)->referral ?? false)],
            'aid' => $claim->bill->details['medicalAid'] ?? null, 'member' => (string) ClaimPerson::query()->where('patient_id', $patient->id)->first()?->member, 'check' => $answer === null ? null : $this->answer($answer),
            // Only a hint. The medical aid decides.
            'share' => $aid === null || $answer === null || $answer->active !== 'yes' ? null : ['aid' => min($aid, $total), 'patient' => max(0, $total - $aid)],
            'looked' => $claim->looked, 'ready' => $claim->ready_at === null ? null : ['by' => (string) StaffMember::query()->find($claim->ready_by)?->name, 'at' => $at($claim->ready_at)],
            'given' => $claim->given === null ? null : [...$claim->given, 'way' => $this->rules->words('giveWays')[$claim->given['way']] ?? 'Through the link'], 'backUntil' => $claim->back_until, 'closed' => $claim->closed === null ? '' : $this->rules->words('closeReasons')[$claim->closed],
            'history' => array_values(ClaimLine::query()->where('claim_id', $claim->id)->latest('id')->get()->map(fn (ClaimLine $l): array => ['id' => $l->id, 'words' => $l->words, 'by' => $l->actor, 'at' => $at($l->created_at)])->all()),
            'may' => ['work' => $me->may(Ability::WorkClaims), 'confirm' => $confirm, 'codes' => true, 'check' => $me->may(Ability::CheckBenefits)],
            'note' => $confirm && $me->may(Ability::ReadNotes) ? $this->thought($claim, $patient, $me) : null, 'before' => $confirm ? $this->before($claim, $patient) : [], 'often' => $confirm ? $this->often($me) : [], 'hasList' => $this->codes->now() !== null,
            // The words are compared by an own request, so the page is quick.
            'hints' => $confirm && $claim->state === 'open' && app(CodeHints::class)->on($centre), 'learns' => app(CodeHints::class)->on($centre), 'proof' => $claim->state === 'given' && app(ProofDesk::class)->on($centre) && ($me->may(Ability::WorkClaims) || $this->desk->mayConfirm($claim, $me)), 'link' => $this->link->sending($claim, $centre), 'takeBack' => $claim->state === 'gone' && $me->may(Ability::WorkClaims) ? $this->link->taking($claim, $centre) : null, 'answer' => $me->may(Ability::WorkClaims) ? $this->answers->of($claim, $centre) : null,
        ];
    }

    /** @return array<string, mixed> */
    public function person(Patient $patient, Centre $centre): array
    {
        $person = ClaimPerson::query()->where('patient_id', $patient->id)->first();

        return [
            'patient' => ['id' => $patient->id, 'name' => $patient->name(), 'number' => $patient->file_number, 'birthDate' => $patient->birth_date], 'aid' => $patient->payer === 'medical_aid' ? $patient->medical_aid : null, 'member' => $person->member ?? '',
            'agreed' => $person?->agreed === null ? null : ($person->agreed ? 'yes' : 'no'), 'agreedOn' => $person?->agreed_on, 'agreedWay' => $person?->agreed_way === null ? null : $this->rules->words('agreeWays')[$person->agreed_way], 'agreedBy' => $person?->agreed_by === null ? '' : (string) StaffMember::query()->find($person->agreed_by)?->name,
            'link' => $this->link->question($patient, $centre),
            'checks' => array_values(BenefitCheck::query()->where('patient_id', $patient->id)->latest('id')->limit(12)->get()->map($this->answer(...))->all()), 'today' => Country::of($centre->country)->today()->toDateString(),
        ];
    }

    /** @return array<string, mixed> */
    public function setup(Centre $centre): array
    {
        $country = Country::of($centre->country);
        $people = StaffMember::query()->where('status', '<>', 'stopped')->get()->filter(fn (StaffMember $m): bool => $m->may(Ability::ConfirmCodes))->sortBy('name');
        $typed = $this->numbers->typed();
        $known = $this->numbers->of(array_values($people->modelKeys()))['people'];
        $codes = ClaimService::query()->get()->keyBy('service_id');

        return [
            'centre' => $typed['centre'], 'hint' => $country->practiceNumberHint, 'mostBytes' => $this->rules->listMostBytes,
            'people' => array_values($people->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name, ...($typed['people'][$m->id] ?? ['practice' => '', 'registration' => '']), 'known' => $known[$m->id]])->all()),
            'services' => array_values(Service::query()->where('offered', true)->orderBy('name')->get()->map(fn (Service $s): array => ['id' => $s->id, 'name' => $s->name, 'code' => $codes->get($s->id)->code ?? '', 'auth' => $codes->get($s->id)->auth ?? false, 'referral' => $codes->get($s->id)->referral ?? false])->all()),
            'lists' => array_values(CodeList::query()->whereIn('state', ['on', 'look'])->latest()->limit(5)->get()->map(fn (CodeList $l): array => ['id' => $l->id, 'title' => $l->title, 'source' => $l->source, 'rows' => $l->rows, 'state' => $l->state, 'sample' => $l->sample, 'columns' => $l->columns, 'on' => $l->created_at->copy()->setTimezone($country->timezone)->toDateString(), 'by' => (string) StaffMember::query()->find($l->loaded_by)?->name])->all()),
        ];
    }

    /**
     * @param  Collection<int, Claim>  $claims
     * @return list<array<string, mixed>>
     */
    private function rows(Collection $claims, Country $country, StaffMember $me): array
    {
        $today = $country->today();
        $problems = $this->check->of($claims->whereIn('state', ['open', 'ready'])->values(), $today->toDateString());
        $patients = ClaimCheck::patients($claims);
        $names = StaffMember::query()->pluck('name', 'id');

        return array_values($claims->map(function (Claim $c) use ($problems, $patients, $today, $me, $names): array {
            $d = $c->bill->details;
            $until = $c->back_until ?? $c->until;

            return [
                'id' => $c->id, 'bill' => $c->bill->number, 'billId' => $c->bill_id, 'patient' => $patients[$c->patient_id]->name(), 'patientId' => $patients[$c->patient_id]->id, 'file' => $patients[$c->patient_id]->file_number, 'scheme' => (string) ($d['medicalAid']['scheme'] ?? ''), 'person' => (string) (($d['doctor'] ?? '') ?: $names->get((string) $c->person_id)), 'mine' => $c->person_id === $me->id,
                'day' => $c->day, 'cents' => $c->bill->total_cents, 'state' => $c->state, 'confirmed' => $c->confirmed_at !== null, 'asked' => $c->question !== null, 'problems' => $problems[$c->id] ?? [], 'until' => $until, 'days' => (int) Carbon::parse($today->toDateString())->diffInDays(Carbon::parse($until), false),
            ];
        })->all());
    }

    /** @return array<string, mixed> */
    private function answer(BenefitCheck $b): array
    {
        return ['id' => $b->id, 'day' => $b->day, 'way' => $b->way, 'active' => $b->active, 'left' => $b->left_over, 'cents' => $b->cents, 'reference' => $b->words['reference'] ?? '', 'words' => $b->words['words'] ?? '', 'by' => $b->asked_by === null ? 'the program' : (string) StaffMember::query()->find($b->asked_by)?->name];
    }

    /** @return list<array<string, string>> Who comes in the next days with a medical aid that nobody has asked */
    private function toCheck(Country $country): array
    {
        $visits = Visit::query()->where('state', VisitState::Booked)->whereBetween('starts_at', [$country->today()->utc(), $country->today()->addDays($this->rules->aheadDays)->utc()])->orderBy('starts_at')->limit(200)->get();
        $patients = Patient::query()->whereKey($visits->pluck('patient_id')->unique()->all())->where('payer', 'medical_aid')->get()->keyBy('id');
        $asked = BenefitCheck::query()->whereIn('patient_id', $patients->keys()->all())->where('day', '>=', $country->today()->subDays($this->rules->checkDays)->toDateString())->get()->groupBy('patient_id');

        return array_values($visits->filter(fn (Visit $v): bool => $patients->has($v->patient_id) && ! ($asked[$v->patient_id] ?? new Collection)->contains(fn (BenefitCheck $b): bool => $b->member === ClaimCheck::membership($patients[$v->patient_id]->medical_aid ?? ['scheme' => '', 'member' => ''])))->unique('patient_id')->take(20)
            ->map(fn (Visit $v): array => ['visitId' => $v->id, 'patientId' => $v->patient_id, 'patient' => $patients[$v->patient_id]->name(), 'scheme' => (string) ($patients[$v->patient_id]->medical_aid['scheme'] ?? ''), 'at' => Carbon::parse($v->starts_at)->setTimezone($country->timezone)->format('Y-m-d H:i')])->all());
    }

    /** What the person who treated wrote on that day: a help to find the code. Nobody else sees it here. */
    private function thought(Claim $claim, Patient $patient, StaffMember $me): ?string
    {
        $note = CodeHints::note($claim, $patient, $me);

        return $note === null || ($note->body['think'] ?? '') === '' ? null : $note->body['think'];
    }

    /** @return list<array{code: string, words: string}> Confirmed for this patient before */
    private function before(Claim $claim, Patient $patient): array
    {
        return $this->most(Claim::query()->whereIn('patient_id', [$claim->patient_id, ...CareBook::files($patient)])->where('id', '<>', $claim->id)->whereNotNull('confirmed_at')->latest('day')->limit(10)->get()->toBase(), 6);
    }

    /** @return list<array{code: string, words: string}> What this person confirms most */
    private function often(StaffMember $me): array
    {
        return $this->most(Claim::query()->where('confirmed_by', $me->id)->latest('confirmed_at')->limit(150)->get()->toBase(), 6);
    }

    /**
     * @param  Collection<int, Claim>  $claims
     * @return list<array{code: string, words: string}>
     */
    private function most(Collection $claims, int $many): array
    {
        $codes = $claims->flatMap(fn (Claim $c): array => $c->codes ?? []);

        return array_values($codes->groupBy('code')->sortByDesc(fn (Collection $g): int => $g->count())->take($many)->map(fn (Collection $g): array => $g->firstOrFail())->all());
    }

    /** @return array{labels: list<string>, made: list<int>, ready: list<int>} */
    private function weeks(Country $country, ?string $person): array
    {
        $from = Carbon::now($country->timezone)->startOfWeek()->subWeeks($this->rules->weeks - 1);
        $weeks = array_map(fn (int $i): string => $from->copy()->addWeeks($i)->toDateString(), range(0, $this->rules->weeks - 1));
        $count = fn (string $of): array => Claim::query()->when($person !== null, fn ($q) => $q->where('person_id', $person))->where($of, '>=', $from->copy()->utc())->toBase()->pluck($of)
            ->countBy(fn (string $t): string => Carbon::parse($t)->setTimezone($country->timezone)->startOfWeek()->toDateString())->all();
        [$made, $ready] = [$count('created_at'), $count('first_ready_at')];

        return ['labels' => array_map(fn (string $w): string => Carbon::parse($w)->format('j M'), $weeks), 'made' => array_map(fn (string $w): int => (int) ($made[$w] ?? 0), $weeks), 'ready' => array_map(fn (string $w): int => (int) ($ready[$w] ?? 0), $weeks)];
    }
}
