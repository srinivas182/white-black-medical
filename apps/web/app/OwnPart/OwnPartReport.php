<?php

declare(strict_types=1);

namespace App\OwnPart;

use App\Bills\Bill;
use App\Bills\OpenBills;
use App\Bills\PayWay;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Claims\ClaimDesk;
use App\Country\Country;
use App\Patients\Patient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** For the desk: who still pays an own part, where nobody has decided the rest, and who has a question. */
final readonly class OwnPartReport
{
    private const int MOST = 100;

    public function __construct(private OwnPartRules $rules, private OwnMoney $money, private ClaimDesk $claims) {}

    /** What the desk has to do now. For the page of bills. */
    public function waiting(Centre $centre): int
    {
        return count($this->undecided($centre)) + count($this->asked());
    }

    /** @return array<string, mixed> */
    public function page(Centre $centre): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $open = $this->load(array_values(OwnPart::query()->whereNull('gone_at')->whereIn('bill_id', OpenBills::query()->whereRaw(OpenBills::OPEN.' > 0')->select('b.id'))->oldest()->limit(500)->pluck('bill_id')->all()));
        $shares = $this->money->shares($open);
        $rows = array_values(array_filter($this->rows($open, $shares, $today), fn (array $r): bool => $r['due'] > 0));
        usort($rows, fn (array $a, array $b): int => $b['days'] <=> $a['days']);
        $rest = $this->load(array_slice($this->undecided($centre), 0, self::MOST));
        $asked = $this->asked();
        $said = [];

        foreach (BillTalk::query()->whereIn('bill_id', $asked)->orderBy('id')->get() as $t) {
            $said[$t->bill_id] = ['words' => $t->words, 'name' => $t->name, 'at' => $t->created_at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i')];
        }

        $questions = $this->load(array_slice($asked, 0, self::MOST));
        $ages = [0, 0, 0];

        foreach ($rows as $r) {
            $ages[$r['days'] < 8 ? 0 : ($r['days'] <= $this->rules->lateDays ? 1 : 2)] += $r['due'];
        }

        return [
            'rows' => array_slice($rows, 0, self::MOST), 'rest' => $this->rows($rest, $this->money->shares($rest), $today),
            'questions' => array_map(fn (array $r): array => [...$r, ...$said[$r['id']]], $this->rows($questions, $this->money->shares($questions), $today)),
            'numbers' => ['open' => array_sum(array_column($rows, 'due')), 'count' => count($rows), 'rest' => count($this->undecided($centre)), 'questions' => count($asked), 'late' => count(array_filter($rows, fn (array $r): bool => $r['days'] > $this->rules->lateDays))],
            'ages' => [['name' => 'Up to a week', 'value' => $ages[0]], ['name' => "Up to {$this->rules->lateDays} days", 'value' => $ages[1]], ['name' => 'Longer', 'value' => $ages[2]]],
            'weeks' => $this->weeks($country), 'lateDays' => $this->rules->lateDays,
        ];
    }

    /** @return array<string, mixed> Beside one bill */
    public function side(Bill $bill, Centre $centre): array
    {
        $country = Country::of($centre->country);
        $share = $this->money->shares(collect([$bill]))[$bill->id];
        $names = StaffMember::query()->pluck('name', 'id');

        return [
            'due' => $share['due'], 'state' => $share['state'], 'aid' => $share['aid'], 'byAid' => $share['claim'] !== null && $share['claim']->state !== 'closed', 'why' => $this->rules->why,
            'part' => $share['part'] === null ? null : ['amount' => $share['part']->amount_cents, 'why' => $this->rules->why[$share['part']->why], 'words' => $share['part']->words, 'by' => (string) $names->get($share['part']->set_by), 'on' => $share['part']->created_at->copy()->setTimezone($country->timezone)->toDateString()],
            'talk' => array_values(BillTalk::query()->where('bill_id', $bill->id)->orderBy('id')->get()->map(fn (BillTalk $t): array => ['id' => $t->id, 'mine' => $t->side === 'centre', 'words' => $t->words, 'name' => $t->name, 'at' => $t->created_at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i')])->all()),
        ];
    }

    /** @return list<string> The medical aid has paid a part, something is open, and nobody has said who pays it */
    private function undecided(Centre $centre): array
    {
        return ! $this->claims->on($centre) ? [] : array_values(OpenBills::query()->join('claims as k', 'k.bill_id', '=', 'b.id')->whereNotIn('k.state', ['gone', 'closed'])->whereRaw(OpenBills::OPEN.' > 0')
            ->where(fn ($w) => $w->whereExists(fn ($q) => $q->selectRaw('1')->from('payments as x')->whereColumn('x.bill_id', 'b.id')->where('x.way', PayWay::MedicalAid->value)->groupBy('x.bill_id')->havingRaw('sum(x.amount_cents) > 0'))
                // It pays nothing, and somebody here has read that.
                ->orWhereExists(fn ($q) => $q->selectRaw('1')->from('claim_answers as a')->whereColumn('a.id', 'k.answer_id')->where('a.kind', 'none')->whereNotNull('a.confirmed_at')))
            // While somebody asks the medical aid again, nobody asks the patient.
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('claim_appeals as l')->whereColumn('l.claim_id', 'k.id')->whereIn('l.state', ['draft', 'signed', 'given']))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('own_parts as o')->whereColumn('o.bill_id', 'b.id')->whereNull('o.gone_at'))->orderBy('b.day')->limit(500)->pluck('b.id')->map(fn (mixed $id): string => (string) $id)->all());
    }

    /** @return list<string> Bills where the last word is of the patient, the oldest first */
    private function asked(): array
    {
        return array_values(DB::table('bill_talks as t')->where('side', 'patient')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('bill_talks as n')->whereColumn('n.bill_id', 't.bill_id')->whereColumn('n.id', '>', 't.id'))->orderBy('t.id')->limit(500)->pluck('t.bill_id')->map(fn (mixed $id): string => (string) $id)->all());
    }

    /**
     * @param  list<string>  $ids
     * @return Collection<int, Bill> In the same order
     */
    private function load(array $ids): Collection
    {
        $place = array_flip($ids);

        return Bill::query()->whereKey($ids)->with(['payments', 'creditNote'])->get()->toBase()->sortBy(fn (Bill $b): int => $place[$b->id])->values();
    }

    /**
     * @param  Collection<int, Bill>  $bills
     * @param  array<string, array{due: int, state: string, part: ?OwnPart, claim: mixed, aid: int}>  $shares
     * @return list<array<string, mixed>>
     */
    private function rows(Collection $bills, array $shares, Carbon $today): array
    {
        $phones = Patient::query()->withoutGlobalScope('real')->whereKey($bills->pluck('patient_id')->unique()->all())->get()->keyBy('id');

        return array_values($bills->map(function (Bill $b) use ($shares, $phones, $today): array {
            $s = $shares[$b->id];
            $since = $s['part'] === null ? Carbon::parse($b->day) : $s['part']->created_at;

            return ['id' => $b->id, 'number' => $b->number, 'day' => $b->day, 'patient' => $b->details['patient'], 'patientId' => $b->patient_id, 'phone' => $phones->get($b->patient_id)?->phone, 'total' => $b->total_cents, 'aid' => $s['aid'], 'open' => $b->open(), 'due' => $s['due'], 'state' => $s['state'], 'days' => max(0, (int) $since->diffInDays($today->copy()->endOfDay()))];
        })->all());
    }

    /** @return array{labels: list<string>, asked: list<int>, paid: list<int>} In cents: own parts that were written down, and what patients paid for them */
    private function weeks(Country $country): array
    {
        $from = Carbon::now($country->timezone)->startOfWeek()->subWeeks($this->rules->weeks - 1);
        $week = "date_trunc('week', created_at at time zone ?)::date";
        $asked = DB::table('own_parts')->whereNull('gone_at')->where('created_at', '>=', $from->copy()->utc())->selectRaw("{$week} as week, sum(amount_cents) as n", [$country->timezone])->groupByRaw('1')->pluck('n', 'week');
        $paid = DB::table('payments')->where('way', '<>', PayWay::MedicalAid->value)->whereIn('bill_id', DB::table('own_parts')->whereNull('gone_at')->select('bill_id'))->where('created_at', '>=', $from->copy()->utc())->selectRaw("{$week} as week, sum(amount_cents) as n", [$country->timezone])->groupByRaw('1')->pluck('n', 'week');
        $weeks = array_map(fn (int $i): Carbon => $from->copy()->addWeeks($i), range(0, $this->rules->weeks - 1));

        return ['labels' => array_map(fn (Carbon $w): string => $w->format('j M'), $weeks), 'asked' => array_map(fn (Carbon $w): int => (int) ($asked[$w->toDateString()] ?? 0), $weeks), 'paid' => array_map(fn (Carbon $w): int => max(0, (int) ($paid[$w->toDateString()] ?? 0)), $weeks)];
    }
}
