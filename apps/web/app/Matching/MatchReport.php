<?php

declare(strict_types=1);

namespace App\Matching;

use App\Access\Ability;
use App\Bills\Bill;
use App\Bills\OpenBills;
use App\Bills\Payment;
use App\Bills\PayWay;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Claims\Claim;
use App\Claims\ClaimAnswer;
use App\Country\Country;
use App\Finance\BankFile;
use App\Finance\BankLine;
use App\Finance\BankMatch;
use App\Finance\Matcher;
use App\Look\Looks;
use App\OwnPart\OwnMoney;
use App\OwnPart\OwnPartReport;
use App\Patients\Patient;
use App\Refusal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Payments that found their place, and those that did not, in the shape that screens need. */
final readonly class MatchReport
{
    private const int MOST = 60;

    private const int MONTHS = 6;

    public function __construct(private MatchRules $rules, private RemitDesk $desk, private LineFinder $finder, private PlanDesk $plans, private OwnMoney $money, private OwnPartReport $own, private Looks $looks) {}

    /** @return array<string, mixed> */
    public function page(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = $this->names();
        $open = RemitLine::query()->toBase()->where('state', 'open')->selectRaw('remit_id, count(*) as n')->groupBy('remit_id')->pluck('n', 'remit_id');
        $aside = RemitLine::query()->toBase()->where('state', 'aside')->selectRaw('remit_id, count(*) as n')->groupBy('remit_id')->pluck('n', 'remit_id');
        $remits = Remit::query()->orderByRaw('(line_id is null and cents <> 0) desc')->orderByRaw("exists (select 1 from remit_lines l where l.remit_id = remits.id and l.state = 'open') desc")->orderByDesc('paid_on')->orderByDesc('id')->limit(self::MOST)->get();
        $lost = BankMatch::query()->where('kind', 'remit')->whereNull('undone_at')->sum('cents');
        $free = BankLine::query()->where('cents', '>', 0)->whereNotIn('id', BankMatch::query()->whereNull('undone_at')->select('line_id'));
        $rate = $this->rate($country);
        // Nobody can do anything with these claims before the bank shows the money.
        $unseen = Remit::query()->whereNull('line_id')->where('cents', '<>', 0)->pluck('id');

        return [
            'remits' => array_values($remits->map(fn (Remit $r): array => [...$this->remit($r), 'open' => (int) ($open[$r->id] ?? 0), 'aside' => (int) ($aside[$r->id] ?? 0)])->all()),
            'numbers' => ['rate' => $rate['percent'], 'all' => $rate['all'], 'goal' => $this->rules->number('goal'), 'open' => (int) $open->except($unseen->all())->sum(), 'lost' => (int) $lost + (int) (clone $free)->sum('cents'), 'lostLines' => (clone $free)->count(), 'waiting' => $unseen->count()],
            'months' => $rate['months'], 'schemes' => $this->short($country), 'days' => $this->paidAfter($country), 'reportDays' => $this->rules->number('reportDays'),
            'rest' => $this->rest($centre), 'letGo' => $this->letGo($names, $me, $country), 'bankDays' => $this->bankDays($country, $names),
            'known' => array_values(Remit::query()->toBase()->distinct()->orderBy('scheme')->limit(40)->pluck('scheme')->map(fn (mixed $s): string => (string) $s)->all()),
            'today' => $country->today()->toDateString(), 'may' => ['bank' => $me->may(Ability::SeeFinance), 'yes' => $me->may(Ability::CorrectBills)],
        ];
    }

    /** @return array<string, mixed> */
    public function one(string $id, Centre $centre): array
    {
        $country = Country::of($centre->country);
        $remit = Remit::query()->findOrFail($id);
        $lines = RemitLine::query()->where('remit_id', $remit->id)->orderBy('n')->get()->toBase();
        $names = $this->names();
        $found = $this->finder->find($remit, $lines->where('state', 'open')->values());
        $bills = Bill::query()->whereKey($lines->pluck('bill_id')->filter()->unique()->all())->with(['payments', 'creditNote'])->get()->keyBy('id');
        $bank = $remit->line_id === null ? null : BankLine::query()->find($remit->line_id);
        $row = function (RemitLine $l) use ($found, $bills, $names): array {
            $f = $found[$l->id] ?? null;
            $bill = $f['bill'] ?? $bills->get((string) $l->bill_id);

            return [
                'id' => $l->id, 'n' => $l->n, ...$l->said, 'asked' => $l->asked, 'cents' => $l->cents, 'state' => $l->state, 'how' => $l->how, 'by' => (string) $names->get($l->done_by),
                'bill' => $bill === null ? null : ['id' => $bill->id, 'number' => $bill->number, 'patient' => (string) $bill->details['patient'], 'day' => $bill->day, 'total' => $bill->total_cents, 'open' => $bill->open()],
                'sure' => $f['sure'] ?? false, 'why' => $f['why'] ?? [], 'but' => $f['but'] ?? [],
            ];
        };
        $rows = $lines->map($row);

        return [
            ...$this->remit($remit), 'today' => $country->today()->toDateString(), 'lines' => array_values($rows->sortBy(fn (array $r): array => [['open' => 0, 'aside' => 1, 'done' => 2][$r['state']], $r['n']])->all()),
            'bank' => $bank === null ? null : ['day' => $bank->day, 'words' => $bank->words, 'cents' => $bank->cents, 'itself' => $remit->tied_itself],
            'ties' => $bank !== null || $remit->cents <= 0 ? [] : ($this->desk->ties(collect([$remit]))[$remit->id] ?? []),
            'sum' => ['done' => (int) $lines->where('state', 'done')->sum('cents'), 'itself' => $lines->where('how', 'itself')->count(), 'person' => $lines->where('how', 'person')->count(), 'open' => $lines->where('state', 'open')->count(), 'aside' => $lines->where('state', 'aside')->count(), 'less' => (int) $lines->filter(fn (RemitLine $l): bool => $l->asked !== null)->sum(fn (RemitLine $l): int => max(0, $l->asked - max(0, $l->cents)))],
            'notes' => array_values(RemitNote::query()->where('remit_id', $remit->id)->orderByDesc('id')->limit(100)->get()->map(fn (RemitNote $n): array => ['id' => $n->id, 'words' => $n->words, 'by' => (string) $names->get($n->by_id), 'at' => $n->created_at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i')])->all()),
        ];
    }

    /** Somebody says: the money of this day is at the bank. Only when it is so. */
    public function closeDay(string $day, Centre $centre, StaffMember $me): void
    {
        $row = collect($this->bankDays(Country::of($centre->country), $this->names()))->firstWhere('day', $day);
        $row !== null && $row['state'] === 'fits' || throw new Refusal('This day does not fit yet. Look what is open.');
        BankDay::create(['day' => $day, 'cents' => $row['seen'], 'by_id' => $me->id]);
    }

    /** @return array<string, mixed> Patients who have something to pay, and their plans */
    public function plans(Centre $centre): array
    {
        $country = Country::of($centre->country);
        $plans = PayPlan::query()->with(['days', 'bills'])->orderByRaw("case state when 'agreed' then 0 when 'offered' then 1 else 2 end")->orderByDesc('created_at')->orderByDesc('id')->limit(300)->get()->toBase();
        $stands = $this->plans->stand($plans, $country);
        $running = $plans->filter(fn (PayPlan $p): bool => in_array($stands[$p->id]['state'], ['offered', 'agreed', 'broken'], true));
        $ids = $this->owing();
        $patients = Patient::query()->withoutGlobalScope('real')->whereKey([...$ids->keys()->all(), ...$plans->pluck('patient_id')->all()])->get()->keyBy('id');
        $has = $running->pluck('patient_id')->flip();
        $rows = $ids->map(fn (array $o, string $id): array => ['id' => $id, 'name' => (string) $patients->get($id)?->name(), 'phone' => $patients->get($id)?->phone, ...$o, 'plan' => $has->has($id)])->filter(fn (array $r): bool => $r['name'] !== '')->sortByDesc('cents')->values();
        $front = fn (PayPlan $p): array => [
            'id' => $p->id, 'patientId' => $p->patient_id, 'name' => (string) $patients->get($p->patient_id)?->name(), 'phone' => $patients->get($p->patient_id)?->phone, 'cents' => $p->cents, 'way' => $p->way, 'made' => $p->created_at->copy()->setTimezone($country->timezone)->toDateString(), 'why' => (string) $p->why, ...$stands[$p->id],
        ];
        $over = array_count_values(array_column($stands, 'state'));

        return [
            'rows' => $rows->take(self::MOST)->all(), 'plans' => array_values($plans->sortBy(fn (PayPlan $p): int => ['broken' => 0, 'agreed' => 1, 'offered' => 2, 'kept' => 3, 'no' => 4, 'ended' => 5][$stands[$p->id]['state']])->take(self::MOST)->map($front)->all()),
            'numbers' => ['owe' => (int) $rows->sum('cents'), 'people' => $rows->count(), 'running' => ($over['agreed'] ?? 0) + ($over['broken'] ?? 0), 'broken' => $over['broken'] ?? 0, 'kept' => $over['kept'] ?? 0, 'ended' => $over['ended'] ?? 0, 'promised' => (int) $running->sum(fn (PayPlan $p): int => $stands[$p->id]['state'] === 'offered' ? 0 : $p->cents - $stands[$p->id]['paid'])],
            'months' => $this->promised($plans, $stands, $country), 'rules' => $this->rules->plan, 'today' => $country->today()->toDateString(),
        ];
    }

    /** @return array<string, mixed> One paper for a patient: what to pay, and nothing of what was done */
    public function statement(string $patientId, Centre $centre): array
    {
        $country = Country::of($centre->country);
        $patient = Patient::query()->findOrFail($patientId);
        $bills = $this->plans->owed($patient);
        $shares = $this->money->shares($bills);
        $plan = PayPlan::query()->with(['days', 'bills'])->whereIn('patient_id', CareBook::files($patient))->where('state', 'agreed')->latest()->first();
        $look = $this->looks->of($centre);
        $own = fn (Bill $b): int => (int) $b->payments->filter(fn (Payment $p): bool => $p->way !== PayWay::MedicalAid)->sum('amount_cents');

        return [
            'patient' => ['id' => $patient->id, 'name' => $patient->name(), 'file' => $patient->file_number], 'centre' => $look->name(), 'look' => $look->front(), 'day' => $country->today()->toDateString(),
            // The account of the centre stands on the newest bill, as the centre typed it.
            'bank' => $bills->last()?->details['bank'] ?? null, 'address' => $bills->last()?->details['address'] ?? null,
            'rows' => array_values($bills->map(fn (Bill $b): array => ['id' => $b->id, 'number' => $b->number, 'day' => $b->day, 'total' => $b->total_cents, 'aid' => $shares[$b->id]['aid'], 'paid' => $own($b), 'due' => $shares[$b->id]['due']])->all()),
            'total' => (int) $bills->sum(fn (Bill $b): int => $shares[$b->id]['due']), 'plan' => $plan === null ? null : ['cents' => $plan->cents, ...$this->plans->stand(collect([$plan]), $country)[$plan->id]],
        ];
    }

    /** @return array{id: string, scheme: string, reference: string, on: string, cents: int, many: int, atBank: bool} */
    private function remit(Remit $r): array
    {
        return ['id' => $r->id, 'scheme' => $r->scheme, 'reference' => $r->reference, 'on' => $r->paid_on, 'cents' => $r->cents, 'many' => $r->many, 'atBank' => $r->line_id !== null || $r->cents === 0];
    }

    /**
     * Without typing: every claim in a payment of a medical aid that is at the bank, and every line with money that came in.
     *
     * @return array{percent: ?int, all: int, months: array{labels: list<string>, itself: list<int>, person: list<int>, open: list<int>}}
     */
    private function rate(Country $country): array
    {
        $first = $country->today()->startOfMonth()->subMonthsNoOverflow(self::MONTHS - 1);
        $since = $country->today()->subDays($this->rules->number('reportDays'))->toDateString();
        $from = min($first->toDateString(), $since);
        $rows = RemitLine::query()->toBase()->join('remits as r', 'r.id', '=', 'remit_lines.remit_id')->where('r.paid_on', '>=', $from)->whereRaw('(r.line_id is not null or r.cents = 0)')->selectRaw("r.paid_on as day, case when remit_lines.state = 'open' then 'open' when remit_lines.how = 'itself' then 'itself' else 'person' end as how, count(*) as n")->groupByRaw('1, 2')->get()
            ->concat(BankLine::query()->toBase()->where('cents', '>', 0)->where('day', '>=', $from)->leftJoinSub(BankMatch::query()->toBase()->whereNull('undone_at')->selectRaw('line_id, bool_or(by_itself) as itself')->groupBy('line_id'), 'm', 'm.line_id', '=', 'bank_lines.id')->selectRaw("day, case when m.line_id is null then 'open' when m.itself then 'itself' else 'person' end as how, count(*) as n")->groupByRaw('1, 2')->get());
        $months = array_map(fn (int $i): string => $first->copy()->addMonthsNoOverflow($i)->format('Y-m'), range(0, self::MONTHS - 1));
        $of = fn (string $how): array => array_map(fn (string $m): int => (int) $rows->filter(fn (object $r): bool => $r->how === $how && str_starts_with((string) $r->day, $m))->sum('n'), $months);
        $late = $rows->filter(fn (object $r): bool => (string) $r->day >= $since);
        $all = (int) $late->sum('n');

        return ['percent' => $all === 0 ? null : (int) floor(100 * $late->where('how', 'itself')->sum('n') / $all), 'all' => $all, 'months' => ['labels' => array_map(fn (string $m): string => Carbon::parse("{$m}-01")->format('M'), $months), 'itself' => $of('itself'), 'person' => $of('person'), 'open' => $of('open')]];
    }

    /** @return list<array{name: string, value: int, note: string}> What each medical aid did not pay */
    private function short(Country $country): array
    {
        return array_values(RemitLine::query()->toBase()->join('remits as r', 'r.id', '=', 'remit_lines.remit_id')->where('remit_lines.state', 'done')->where('r.paid_on', '>=', $country->today()->subDays($this->rules->number('reportDays'))->toDateString())->whereNotNull('asked')->whereColumn('asked', '>', 'remit_lines.cents')->where('remit_lines.cents', '>=', 0)
            ->selectRaw('r.scheme as name, sum(asked - remit_lines.cents) as value, count(*) as n')->groupBy('r.scheme')->orderByDesc('value')->limit(8)->get()->map(fn (object $r): array => ['name' => (string) $r->name, 'value' => (int) $r->value, 'note' => $r->n === 1 ? '1 claim' : "{$r->n} claims"])->all());
    }

    /** @return list<array{name: string, value: int, note: string}> Days from sending a claim to the money, the middle one */
    private function paidAfter(Country $country): array
    {
        $rows = RemitLine::query()->join('remits as r', 'r.id', '=', 'remit_lines.remit_id')->where('remit_lines.state', 'done')->where('remit_lines.cents', '>', 0)->where('r.paid_on', '>=', $country->today()->subDays($this->rules->number('reportDays'))->toDateString())->orderByDesc('r.paid_on')->limit(1000)->get(['remit_lines.id', 'remit_lines.centre_id', 'remit_lines.bill_id', 'r.scheme', 'r.paid_on'])->toBase();
        $claims = Claim::query()->whereIn('bill_id', $rows->pluck('bill_id')->unique()->all())->whereNot('state', 'gone')->get(['id', 'centre_id', 'bill_id', 'given'])->keyBy('bill_id');
        $days = [];

        foreach ($rows as $r) {
            $sent = $claims->get((string) $r->bill_id)->given['on'] ?? null;
            $sent === null || $days[(string) $r->getAttribute('scheme')][] = max(0, (int) Carbon::parse($sent)->diffInDays(Carbon::parse((string) $r->getAttribute('paid_on'))));
        }

        $out = array_map(function (string $name, array $d): array {
            sort($d);

            return ['name' => $name, 'value' => $d[intdiv(count($d), 2)], 'note' => count($d) === 1 ? '1 claim' : count($d).' claims'];
        }, array_keys($days), $days);
        usort($out, fn (array $a, array $b): int => $b['value'] <=> $a['value']);

        return array_slice($out, 0, 8);
    }

    /** @return list<array<string, mixed>> Paid short, and nobody has said what happens with the rest */
    private function rest(Centre $centre): array
    {
        if (! $this->money->on($centre)) {
            return [];
        }

        /** @var list<array{id: string, number: int, day: string, patient: string, open: int, aid: int, total: int}> $rows */
        $rows = $this->own->page($centre)['rest'];
        $asked = LetGo::query()->where('state', 'asked')->pluck('bill_id')->flip();
        $claims = Claim::query()->whereIn('bill_id', array_column($rows, 'id'))->whereNot('state', 'gone')->get()->keyBy('bill_id');
        $answers = ClaimAnswer::query()->whereKey($claims->pluck('answer_id')->filter()->all())->get()->keyBy('claim_id');

        return array_values(array_map(function (array $r) use ($claims, $answers): array {
            $claim = $claims->get($r['id']);
            $body = $claim === null ? null : $answers->get($claim->id)?->body;

            return ['id' => $r['id'], 'number' => $r['number'], 'day' => $r['day'], 'patient' => $r['patient'], 'open' => $r['open'], 'aid' => $r['aid'], 'total' => $r['total'], 'claimId' => $claim?->id, 'why' => $body === null ? '' : ($body['words'] !== '' ? $body['words'] : (string) (collect($body['lines'])->first(fn (array $l): bool => $l['words'] !== '')['words'] ?? ''))];
        }, array_filter($rows, fn (array $r): bool => ! $asked->has($r['id']))));
    }

    /**
     * @param  Collection<string, string>  $names
     * @return list<array<string, mixed>>
     */
    private function letGo(Collection $names, StaffMember $me, Country $country): array
    {
        $rows = LetGo::query()->where(fn ($q) => $q->where('state', 'asked')->orWhere('said_at', '>', now()->subDays(30)))->orderByRaw("case state when 'asked' then 0 else 1 end")->orderByDesc('created_at')->orderByDesc('id')->limit(30)->get();
        $bills = Bill::query()->whereKey($rows->pluck('bill_id')->unique()->all())->get()->keyBy('id');
        $may = $me->may(Ability::CorrectBills);
        $alone = $may && LetGoDesk::alone($me);

        return array_values($rows->map(fn (LetGo $l): array => ['id' => $l->id, 'billId' => $l->bill_id, 'number' => $bills[$l->bill_id]->number, 'patient' => (string) $bills[$l->bill_id]->details['patient'], 'cents' => $l->cents, 'why' => $l->why, 'state' => $l->state, 'by' => (string) $names->get($l->asked_by), 'said' => $l->said_by === null ? '' : (string) $names->get($l->said_by), 'on' => $l->created_at->copy()->setTimezone($country->timezone)->toDateString(), 'alone' => $l->alone, 'mayAnswer' => $l->state === 'asked' && $may && ($l->asked_by !== $me->id || $alone)])->all());
    }

    /**
     * All money of a day that is not cash. It fits when the bank shows all of it.
     *
     * @param  Collection<string, string>  $names
     * @return list<array{day: string, cents: int, seen: int, open: int, state: string, by: string}>
     */
    private function bankDays(Country $country, Collection $names): array
    {
        $from = $country->today()->subDays($this->rules->number('openDays'))->toDateString();
        $until = (string) BankFile::query()->max('to_on');
        $closed = BankDay::query()->where('day', '>=', $from)->orderBy('id')->get()->keyBy('day');
        $rows = Payment::query()->toBase()->where('way', '<>', PayWay::Cash->value)->where('day', '>=', $from)->whereNotIn('id', Matcher::never())->leftJoinSub(Matcher::seen()->toBase(), 's', 's.target_id', '=', 'payments.id')
            ->selectRaw('day, sum(amount_cents) as cents, coalesce(sum(amount_cents) filter (where s.target_id is not null), 0) as seen, count(*) filter (where s.target_id is null) as open')->groupBy('day')->orderByDesc('day')->get();

        return array_values($rows->map(function (object $r) use ($closed, $names, $until): array {
            $day = Carbon::parse((string) $r->day)->toDateString();
            $said = $closed->get($day);
            $fits = (int) $r->open === 0;

            return ['day' => $day, 'cents' => (int) $r->cents, 'seen' => (int) $r->seen, 'open' => (int) $r->open, 'by' => $said === null ? '' : (string) $names->get($said->by_id), 'state' => match (true) {
                // Closed, and then something changed: it is open again by itself.
                $fits && $said !== null && $said->cents === (int) $r->seen => 'closed', $fits => 'fits', $until < $day => 'wait', default => 'open',
            }];
        })->all());
    }

    /** @return Collection<string, array{cents: int, bills: int, since: string}> By patient */
    private function owing(): Collection
    {
        $bills = Bill::query()->whereIn('id', OpenBills::query()->whereRaw(OpenBills::OPEN.' > 0')->select('b.id'))->with(['payments', 'creditNote'])->orderBy('day')->orderBy('id')->limit(3000)->get()->toBase();
        $shares = $this->money->shares($bills);

        return $bills->filter(fn (Bill $b): bool => $shares[$b->id]['due'] > 0)->groupBy('patient_id')->mapWithKeys(fn (Collection $of, int|string $id): array => [(string) $id => ['cents' => (int) $of->sum(fn (Bill $b): int => $shares[$b->id]['due']), 'bills' => $of->count(), 'since' => (string) $of->min('day')]]);
    }

    /**
     * @param  Collection<int, PayPlan>  $plans
     * @param  array<string, array{paid: int, state: string, days: list<array{due: string, cents: int, paid: int, state: string}>, next: mixed, missed: int}>  $stands
     * @return array{labels: list<string>, promised: list<int>, paid: list<int>}
     */
    private function promised(Collection $plans, array $stands, Country $country): array
    {
        $first = $country->today()->startOfMonth()->subMonthsNoOverflow(3);
        $months = array_map(fn (int $i): string => $first->copy()->addMonthsNoOverflow($i)->format('Y-m'), range(0, self::MONTHS));
        $days = $plans->filter(fn (PayPlan $p): bool => $p->state === 'agreed')->flatMap(fn (PayPlan $p): array => $stands[$p->id]['days']);
        $of = fn (string $what): array => array_map(fn (string $m): int => (int) $days->filter(fn (array $d): bool => str_starts_with($d['due'], $m))->sum($what), $months);

        return ['labels' => array_map(fn (string $m): string => Carbon::parse("{$m}-01")->format('M'), $months), 'promised' => $of('cents'), 'paid' => $of('paid')];
    }

    /** @return Collection<string, string> */
    private function names(): Collection
    {
        return StaffMember::query()->get()->toBase()->mapWithKeys(fn (StaffMember $m): array => [$m->id => $m->name]);
    }
}
