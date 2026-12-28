<?php

declare(strict_types=1);

namespace App\Claims;

use App\Bills\Bill;
use App\Bills\OpenBills;
use App\Bills\Payment;
use App\Bills\PayWay;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\OwnPart\OwnPart;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Answers of medical aids in the shape that screens need. Amounts and reasons, never the code of an illness. */
final readonly class AnswerReport
{
    private const int MOST = 200;

    public function __construct(private ClaimRules $rules, private ClaimAnswers $answers, private LastDays $days, private ClaimCheck $check, private SendTogether $together, private ClaimLink $link) {}

    /** Answers that nobody has read yet. */
    public function waiting(): int
    {
        return Claim::query()->where('state', 'given')->whereIn('answer_id', ClaimAnswer::query()->whereNull('confirmed_at')->select('id'))->count();
    }

    /** @return ?array{waiting: int, soon: int} Null: the function is off */
    public function short(Centre $centre): ?array
    {
        return ! $this->answers->on($centre) ? null : ['waiting' => $this->waiting(), 'soon' => count(array_filter($this->days->rows($centre), $this->soon(...)))];
    }

    /** @return ?array<string, mixed> On the page of one claim. Null: the function is off, or the claim is not sent */
    public function of(Claim $claim, Centre $centre): ?array
    {
        if (! $this->answers->on($centre) || $claim->state !== 'given') {
            return null;
        }

        $country = Country::of($centre->country);
        $bill = $claim->bill->loadMissing(['payments', 'creditNote']);
        $all = ClaimAnswer::query()->where('claim_id', $claim->id)->orderByDesc('created_at')->orderByDesc('id')->limit(10)->get();
        $names = StaffMember::query()->pluck('name', 'id');
        $open = max(0, $bill->open());

        return [
            'open' => $open, 'paid' => (int) $bill->payments->filter(fn (Payment $p): bool => $p->way === PayWay::MedicalAid)->sum('amount_cents'), 'today' => $country->today()->toDateString(),
            'due' => $claim->answer_id === null ? Carbon::parse($claim->given['on'] ?? $claim->day)->addDays($this->rules->answers['waitDays'])->toDateString() : null,
            'now' => ($now = $all->firstWhere('id', $claim->answer_id)) === null ? null : [...$this->answer($now, $names, $country), 'suggest' => min($now->cents, $open)],
            'before' => array_values($all->where('id', '<>', $claim->answer_id)->map(fn (ClaimAnswer $a): array => $this->answer($a, $names, $country))->all()),
        ];
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre): array
    {
        $country = Country::of($centre->country);
        $today = Carbon::parse($country->today()->toDateString());
        $ready = Claim::query()->with(['bill.lines', 'bill.payments'])->where('state', 'ready')->orderByRaw('coalesce(back_until, until)')->limit($this->rules->answers['mostSend'])->get()->toBase();
        $problems = $this->check->of($ready, $today->toDateString());
        $given = Claim::query()->with('bill')->where('state', 'given')->whereNull('answer_id')->limit(2000)->get()->toBase();
        $answered = Claim::query()->with('bill')->where('state', 'given')->whereNotNull('answer_id')->latest('updated_at')->limit(1000)->get()->toBase();
        $answers = ClaimAnswer::query()->whereKey($answered->pluck('answer_id')->all())->get()->keyBy('id');
        $open = OpenBills::query()->whereIn('b.id', $answered->pluck('bill_id')->all())->selectRaw('b.id, '.OpenBills::OPEN.' as open')->pluck('open', 'id');
        $own = OwnPart::query()->whereNull('gone_at')->whereIn('bill_id', $answered->pluck('bill_id')->all())->pluck('bill_id')->flip();
        $patients = ClaimCheck::patients($ready->concat($given)->concat($answered));
        $row = fn (Claim $c): array => ['id' => $c->id, 'bill' => $c->bill->number, 'billId' => $c->bill_id, 'patient' => $patients[$c->patient_id]->name(), 'scheme' => (string) ($c->bill->details['medicalAid']['scheme'] ?? ''), 'day' => $c->day, 'cents' => $c->bill->total_cents];
        $work = $answered->map(function (Claim $c) use ($answers, $open, $own, $row): array {
            $a = $answers[$c->answer_id] ?? null;

            return [...$row($c), 'kind' => $c->answer_kind, 'said' => $a->cents ?? 0, 'reason' => $a === null ? '' : $this->reason($a), 'answered' => $a?->day, 'open' => (int) ($open[$c->bill_id] ?? 0),
                'step' => match (true) {
                    $a === null => 'done', $a->kind === 'needs' => 'needs', $a->confirmed_at === null => 'read', (int) ($open[$c->bill_id] ?? 0) > 0 && ! $own->has($c->bill_id) => 'rest', default => 'done',
                }];
        });
        $last = array_values(array_filter($this->days->rows($centre), $this->soon(...)));
        $since = $today->copy()->subDays($this->rules->answers['reasonDays'])->toDateString();
        $lately = ClaimAnswer::query()->where('day', '>=', $since)->latest('day')->limit(5000)->get()->toBase();

        return [
            'works' => $this->link->begins($centre), 'most' => $this->rules->answers['mostSend'],
            'ready' => array_values($ready->map(fn (Claim $c): array => [...$row($c), 'why' => $this->together->why($c, array_column($problems[$c->id] ?? [], 'key'))])->all()),
            'work' => array_values($work->where('step', '<>', 'done')->sortBy(fn (array $r): string => ['needs' => '0', 'read' => '1', 'rest' => '2'][$r['step']].$r['answered'])->take(self::MOST)->all()),
            'last' => array_slice($last, 0, self::MOST),
            'numbers' => [
                'waiting' => $given->count(), 'waitingCents' => (int) $given->sum(fn (Claim $c): int => $c->bill->total_cents), 'work' => $work->where('step', '<>', 'done')->count(),
                'soon' => count(array_filter($last, fn (array $r): bool => $r['kind'] !== 'wait')), 'late' => count(array_filter($last, fn (array $r): bool => $r['kind'] === 'wait' && $r['days'] < 0)), 'days' => $this->middle($lately),
            ],
            'weeks' => $this->weeks($country), 'reasons' => $this->reasons($lately), 'schemes' => $this->schemes($lately),
            'groups' => array_values(ClaimBatch::query()->latest('number')->limit(5)->get()->map(fn (ClaimBatch $b): array => ['number' => $b->number, 'many' => $b->many, 'cents' => $b->cents, 'at' => $b->created_at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i'), ...$this->group($b)])->all()),
        ];
    }

    /** @param  array{days: int, kind: string}  $r */
    private function soon(array $r): bool
    {
        return $r['kind'] === 'wait' ? $r['days'] < 0 : $r['days'] <= $this->rules->soonDays;
    }

    /** @return array{arrived: int, refused: int, answered: int} */
    private function group(ClaimBatch $b): array
    {
        $jobs = LinkJob::query()->where('batch_id', $b->id)->get(['id', 'centre_id', 'state', 'claim_id']);

        return ['arrived' => $jobs->where('state', 'done')->count(), 'refused' => $jobs->where('state', 'refused')->count(), 'answered' => Claim::query()->whereKey($jobs->pluck('claim_id')->all())->whereNotNull('answer_id')->count()];
    }

    /**
     * @param  Collection<array-key, mixed>  $names
     * @return array<string, mixed>
     */
    private function answer(ClaimAnswer $a, Collection $names, Country $country): array
    {
        return [
            'id' => $a->id, 'kind' => $a->kind, 'way' => $a->way, 'day' => $a->day, 'until' => $a->until, 'cents' => $a->cents, ...$a->body, 'by' => $a->made_by === null ? null : (string) $names->get($a->made_by),
            'confirmed' => $a->confirmed_at === null ? null : ['by' => (string) $names->get($a->confirmed_by), 'at' => $a->confirmed_at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i'), 'cents' => $a->payment_id === null ? 0 : (int) Payment::query()->whereKey($a->payment_id)->value('amount_cents')],
        ];
    }

    /** The first reason, in the words of the medical aid. */
    private function reason(ClaimAnswer $a): string
    {
        return $a->body['words'] !== '' ? $a->body['words'] : (string) (collect($a->body['lines'])->first(fn (array $l): bool => $l['words'] !== '')['words'] ?? '');
    }

    /**
     * @param  Collection<int, ClaimAnswer>  $answers
     * @return list<array{name: string, value: int, note: string}> Money that did not come, for each reason
     */
    private function reasons(Collection $answers): array
    {
        $sums = [];

        foreach ($answers->whereIn('kind', ['less', 'none']) as $a) {
            foreach ($a->body['lines'] as $l) {
                if ($l['cents'] < $l['asked']) {
                    $name = $l['words'] !== '' ? $l['words'] : ($l['code'] !== '' ? "Code {$l['code']}, without words" : 'No reason was given');
                    $sums[$name] = ['value' => ($sums[$name]['value'] ?? 0) + $l['asked'] - $l['cents'], 'many' => ($sums[$name]['many'] ?? 0) + 1];
                }
            }
        }

        uasort($sums, fn (array $a, array $b): int => $b['value'] <=> $a['value']);

        return array_map(fn (string|int $name): array => ['name' => (string) $name, 'value' => $sums[$name]['value'], 'note' => $sums[$name]['many'] === 1 ? 'once' : "{$sums[$name]['many']} times"], array_slice(array_keys($sums), 0, 6));
    }

    /**
     * @param  Collection<int, ClaimAnswer>  $answers
     * @return list<array{name: string, value: int, note: string}> How much of each R100 each medical aid pays
     */
    private function schemes(Collection $answers): array
    {
        $claims = Claim::query()->whereKey($answers->pluck('claim_id')->unique()->all())->pluck('bill_id', 'id');
        $bills = Bill::query()->whereKey($claims->values()->unique()->all())->get()->keyBy('id');
        $sums = [];

        foreach ($answers->whereIn('kind', ['paid', 'less', 'none']) as $a) {
            $scheme = (string) ($bills->get($claims[$a->claim_id] ?? '')?->details['medicalAid']['scheme'] ?? '') ?: 'Without a name';
            $sums[$scheme] = [($sums[$scheme][0] ?? 0) + $a->cents, ($sums[$scheme][1] ?? 0) + array_sum(array_column($a->body['lines'], 'asked')), ($sums[$scheme][2] ?? 0) + 1];
        }

        uasort($sums, fn (array $a, array $b): int => $b[1] <=> $a[1]);

        return array_map(fn (string|int $s): array => ['name' => (string) $s, 'value' => $sums[$s][1] === 0 ? 0 : (int) round(100 * $sums[$s][0] / $sums[$s][1]), 'note' => $sums[$s][2] === 1 ? '1 answer' : "{$sums[$s][2]} answers"], array_slice(array_keys($sums), 0, 8));
    }

    /**
     * From the day it was sent until somebody saw the money.
     *
     * @param  Collection<int, ClaimAnswer>  $answers
     */
    private function middle(Collection $answers): ?int
    {
        $booked = $answers->filter(fn (ClaimAnswer $a): bool => $a->payment_id !== null && $a->confirmed_at !== null)->take(500);
        $given = Claim::query()->whereKey($booked->pluck('claim_id')->all())->get(['id', 'centre_id', 'given'])->keyBy('id');
        $days = $booked->map(fn (ClaimAnswer $a): ?int => ($on = $given->get($a->claim_id)?->given['on'] ?? null) === null || $a->confirmed_at === null ? null : max(0, (int) Carbon::parse($on)->diffInDays($a->confirmed_at)))->filter(fn (?int $d): bool => $d !== null);

        return $days->isEmpty() ? null : (int) round((float) $days->median());
    }

    /** @return array{labels: list<string>, asked: list<int>, paid: list<int>} By the day of the answer: what was asked for, and what is paid */
    private function weeks(Country $country): array
    {
        $from = Carbon::parse($country->today()->toDateString())->startOfWeek()->subWeeks($this->rules->weeks - 1);
        $weeks = array_map(fn (int $i): string => $from->copy()->addWeeks($i)->toDateString(), range(0, $this->rules->weeks - 1));
        $by = ClaimAnswer::query()->where('day', '>=', $from->toDateString())->where('kind', '<>', 'needs')->limit(10_000)->get()->toBase()->groupBy(fn (ClaimAnswer $a): string => Carbon::parse($a->day)->startOfWeek()->toDateString());
        $sum = fn (callable $of): array => array_map(fn (string $w): int => (int) ($by->get($w)?->sum($of) ?? 0), $weeks);

        return ['labels' => array_map(fn (string $w): string => Carbon::parse($w)->format('j M'), $weeks), 'asked' => $sum(fn (ClaimAnswer $a): int => array_sum(array_column($a->body['lines'], 'asked'))), 'paid' => $sum(fn (ClaimAnswer $a): int => $a->cents)];
    }
}
