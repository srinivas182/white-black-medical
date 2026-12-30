<?php

declare(strict_types=1);

namespace App\StayFinal;

use App\Access\Ability;
use App\Bills\Bill;
use App\Bills\BillSettings;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Matching\PayPlan;
use App\Matching\PlanDesk;
use App\Matching\RemitDesk;
use App\MoneyDay\MoneyDayPages;
use App\OwnPart\OwnMoney;
use App\Patients\Patient;
use App\Prices\VatSettings;
use App\Specialists\SpecialistBook;
use App\Wards\Admission;
use App\Wards\CaseCount;
use App\Wards\CaseDesk;
use App\Wards\DepositDesk;
use App\Wards\PriceDesk;
use App\Wards\Stay;
use App\Wards\StayBill;
use App\Wards\StayCost;
use App\Wards\StayItem;
use App\Wards\StayList;
use App\Wards\StayListPrice;
use App\Wards\StayMoney;
use App\Wards\StayPlan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** Who writes and who closes the bills of stays, and what a patient reads about it. */
final readonly class FinalPages
{
    public function __construct(private FinalDesk $desk, private Found $found, private FinalLimits $limits, private CaseDesk $cases, private OwnMoney $money, private SpecialistBook $people, private RemitDesk $plans, private PlanDesk $parts) {}

    /** For the menu: stays that are over and have no bill. */
    public function waiting(): int
    {
        $stays = $this->over()->pluck('id');
        $finals = StayFinal::query()->whereIn('stay_id', $stays)->whereNull('off_at')->get(['id', 'centre_id', 'bill_id', 'none_why']);
        $bills = Bill::query()->with('creditNote')->whereIn('id', $finals->pluck('bill_id')->filter())->get()->reject(FinalDesk::gone(...))->pluck('id')->flip();

        return $stays->count() - $finals->filter(fn (StayFinal $f): bool => $f->none_why !== null || $bills->has((string) $f->bill_id))->count();
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $stays = $this->over()->union(Stay::query()->where('state', 'in')->whereNotNull('ready_at'))->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->get()->toBase();
        $finals = StayFinal::query()->whereIn('stay_id', $stays->pluck('id'))->whereNull('off_at')->get()->keyBy('stay_id');
        $bills = Bill::query()->with(['payments', 'creditNote'])->whereIn('id', $finals->pluck('bill_id')->filter())->get()->toBase()->keyBy('id');
        $shares = $this->money->shares($bills->values());
        $admissions = Admission::query()->whereIn('stay_id', $stays->pluck('id'))->pluck('stay_id', 'id');
        $held = StayMoney::query()->whereIn('admission_id', $admissions->keys())->get(['id', 'admission_id', 'amount_cents'])->toBase()->groupBy(fn (StayMoney $m): string => (string) $admissions[$m->admission_id])->map(fn ($of): int => (int) $of->sum('amount_cents'));
        $rows = [];

        foreach ($stays as $s) {
            $f = $finals->get($s->id);
            $bill = $f?->bill_id === null ? null : $bills->get($f->bill_id);
            $share = $bill === null ? null : $shares[$bill->id];
            $gone = $s->ended_at === null ? null : CaseDesk::day($s->ended_at, $country);
            $rows[] = [
                'id' => $s->id, 'number' => $s->number, 'name' => $s->patient->name(), 'gone' => $gone, 'days' => $gone === null ? null : (int) Carbon::parse($gone)->diffInDays(Carbon::parse($today->toDateString())), 'aid' => $s->patient->payer === 'medical_aid', 'died' => $s->way === 'died',
                'state' => $bill !== null && ! FinalDesk::gone($bill) ? 'closed' : ($f?->none_why !== null ? 'none' : ($f !== null && $bill === null ? 'draft' : ($s->state === 'in' ? 'here' : 'write'))), 'open' => $f === null || $bill !== null ? 0 : count(array_filter($f->left_out, fn (array $l): bool => $l['why'] === '')),
                'total' => $f?->total_cents, 'bill' => $bill?->number, 'due' => $share['due'] ?? null, 'money' => $share['state'] ?? null, 'held' => max(0, (int) ($held[$s->id] ?? 0)),
            ];
        }

        usort($rows, fn (array $a, array $b): int => [$b['days'] ?? -1, $a['number']] <=> [$a['days'] ?? -1, $b['number']]);
        $days = array_map(fn (int $n): Carbon => $today->copy()->subDays($n), range($this->limits->number('chartDays') - 1, 0));
        $went = array_count_values(array_filter(array_column($rows, 'gone')));
        $closed = array_count_values(array_values($finals->whereNotNull('closed_at')->map(fn (StayFinal $f): string => $f->closed_at === null ? '' : CaseDesk::day($f->closed_at, $country))->all()));

        return ['rows' => $rows, 'mayClose' => $me->may(Ability::MakeBills), 'mayCheck' => $me->may(Ability::CheckBills), 'chart' => ['labels' => array_map(fn (Carbon $d): string => $d->format('j M'), $days), 'went' => array_map(fn (Carbon $d): int => $went[$d->toDateString()] ?? 0, $days), 'closed' => array_map(fn (Carbon $d): int => $closed[$d->toDateString()] ?? 0, $days)]];
    }

    /** @return array<string, mixed> */
    public function file(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $s = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->whereNotNull('in_at')->findOrFail($id);
        abort_if($s->way === 'mistake', 404);
        $this->people->read('final', $s->patient, $me);
        $names = StaffMember::query()->pluck('name', 'id');
        $f = StayFinal::query()->where('stay_id', $s->id)->whereNull('off_at')->first();
        $live = FinalDesk::live($f);
        $lists = $this->cases->lists($s->in_at ?? $s->asked_at, $country);
        $prices = StayListPrice::query()->whereIn('list_id', $lists->pluck('id'))->get()->toBase()->groupBy('list_id');
        $found = $this->found->of($s, $centre, $country);
        $aid = $s->patient->payer === 'medical_aid' ? $s->patient->medical_aid : null;
        $admission = Admission::query()->where('stay_id', $s->id)->first();
        $file = $s->patient->merged_into ?? $s->patient_id;

        return [
            'id' => $s->id, 'number' => $s->number, 'here' => $s->state === 'in', 'died' => $s->way === 'died', 'from' => CaseDesk::day($s->in_at ?? $s->asked_at, $country), 'until' => $s->ended_at === null ? null : CaseDesk::day($s->ended_at, $country), 'nights' => array_sum(CaseDesk::spent($s, $country)['nights']),
            'patient' => $this->people->who($s->patient), 'file' => $file, 'aid' => $aid === null ? null : $aid['scheme'], 'live' => $live, 'back' => $f?->bill_id !== null && ! $live,
            'found' => ['counts' => (object) $found['counts'], 'holes' => $found['holes'], 'typed' => $found['typed']], 'fits' => PriceDesk::fits($lists, $aid)?->id,
            'lists' => array_values($lists->map(fn (StayList $l): array => ['id' => $l->id, 'name' => PriceDesk::name($l), 'prices' => (object) ($prices->get($l->id)?->pluck('cents', 'item_id')->all() ?? [])])->all()),
            'items' => array_values(StayItem::query()->where(fn ($q) => $q->where('active', true)->orWhereIn('id', array_keys($found['counts'])))->orderBy('name')->orderBy('id')->get()->map(fn (StayItem $i): array => ['id' => $i->id, 'name' => $i->name, 'unit' => $i->unit])->all()),
            'none' => $f?->none_why === null ? null : ['why' => $f->none_why, 'by' => (string) $names->get($f->made_by), 'at' => $this->time($f->created_at, $country)],
            'draft' => $f === null || $live || $f->none_why !== null ? null : ['id' => $f->id, 'list' => $f->list_id, 'lines' => $f->lines, 'left' => $f->left_out, 'words' => $f->words, 'total' => $f->total_cents, 'by' => (string) $names->get($f->made_by), 'at' => $this->time($f->created_at, $country), 'stops' => $f->bill_id === null ? $this->desk->stops($f, $s, $centre) : 'The old bill was taken back. Look at it once more, and save it again.', 'vat' => FinalDesk::withoutVat($f)],
            'closed' => $live && $f !== null ? $this->closed($f, (string) $names->get((string) $f->closed_by), $country) : null,
            'others' => $this->others($s, $country), 'told' => $this->told($s), 'held' => $admission === null ? 0 : array_sum(DepositDesk::held($admission->id)), 'admission' => $admission?->id,
            'address' => VatSettings::current()->registered ? ['above' => $country->fullInvoiceAbove, 'ours' => BillSettings::current()->address !== null] : null,
            'plan' => $live && $s->way !== 'died' && $this->plans->on($centre) && $me->may(Ability::MakeBills) ? ['owes' => $this->owes($file), 'has' => PayPlan::query()->where('patient_id', $file)->whereIn('state', ['offered', 'agreed'])->exists(), 'today' => $country->today()->toDateString()] : null,
            'look' => app(MoneyDayPages::class)->look($f, $centre, $me), 'mayLook' => $me->may(Ability::CheckBills),
            'can' => ['write' => $me->may(Ability::WriteStayBills), 'close' => $me->may(Ability::MakeBills), 'vat' => $me->may(Ability::ManagePrices)],
        ];
    }

    /** @return ?array{from: string, until: string, nights: int, words: ?string, told: ?array{least: int, most: int}, units: array<string, string>} What the patient reads above the lines. Null: not the bill of a stay */
    public function forPatient(Bill $bill, Country $country): ?array
    {
        $f = StayFinal::query()->where('bill_id', $bill->id)->first();

        if ($f === null) {
            return null;
        }

        $s = Stay::query()->findOrFail($f->stay_id);

        return ['from' => CaseDesk::day($s->in_at ?? $s->asked_at, $country), 'until' => CaseDesk::day($s->ended_at ?? now(), $country), 'nights' => array_sum(CaseDesk::spent($s, $country)['nights']), 'words' => $f->words, 'told' => $this->told($s), 'units' => array_column($f->lines, 'unit', 'item')];
    }

    /**
     * Bills of stays that ended with a death. They do not come up in an account by themselves.
     *
     * @return Builder<StayFinal>
     */
    public static function quiet(): Builder
    {
        return StayFinal::query()->whereNotNull('bill_id')->whereIn('stay_id', Stay::query()->where('way', 'died')->select('id'))->select('bill_id');
    }

    /** @return array<string, mixed> */
    private function closed(StayFinal $f, string $by, Country $country): array
    {
        $bill = Bill::query()->with(['payments', 'creditNote'])->findOrFail($f->bill_id);
        $share = $this->money->shares(collect([$bill]))[$bill->id];

        return ['bill' => $bill->id, 'number' => $bill->number, 'total' => $bill->total_cents, 'open' => $bill->open(), 'due' => $share['due'], 'state' => $share['state'], 'aid' => $share['aid'], 'part' => $share['part']?->amount_cents, 'by' => $by, 'at' => $this->time($f->closed_at ?? $f->created_at, $country), 'lines' => $f->lines, 'left' => $f->left_out, 'words' => $f->words];
    }

    /** @return list<array{id: string, number: int, day: string, total: int, lines: list<string>}> Other bills from the days of the stay. Something could stand on both */
    private function others(Stay $s, Country $country): array
    {
        $files = [$s->patient_id, ...Patient::query()->withoutGlobalScope('real')->where('merged_into', $s->patient_id)->pluck('id')->all(), ...($s->patient->merged_into === null ? [] : [$s->patient->merged_into])];

        $by = StayBill::query()->whereIn('plan_id', StayPlan::query()->where('stay_id', $s->id)->select('id'))->select('bill_id');
        $days = fn (Builder $q): Builder => $q->where('day', '>=', CaseDesk::day($s->in_at ?? $s->asked_at, $country))->when($s->ended_at !== null, fn ($q) => $q->where('day', '<=', CaseDesk::day(($s->ended_at ?? now())->copy()->addDays(1), $country)));

        // Also those that somebody has written to this stay by hand.
        return array_values(Bill::query()->with(['lines', 'creditNote'])->whereIn('patient_id', $files)->whereNull('corrects_id')->where(fn (Builder $q): Builder => $q->where($days)->orWhereIn('id', $by))->whereNotIn('id', StayFinal::query()->where('stay_id', $s->id)->whereNotNull('bill_id')->select('bill_id'))->orderBy('number')->get()
            ->reject(FinalDesk::gone(...))->map(fn (Bill $b): array => ['id' => $b->id, 'number' => $b->number, 'day' => $b->day, 'total' => $b->total_cents, 'lines' => array_values($b->lines->pluck('name')->map(strval(...))->all())])->all());
    }

    /** A plan is about everything that this patient pays now, not only this bill. */
    private function owes(string $file): int
    {
        $bills = $this->parts->owed(Patient::query()->findOrFail($file));
        $shares = $this->money->shares($bills);

        return (int) $bills->sum(fn (Bill $b): int => $shares[$b->id]['due']);
    }

    /** @return ?array{least: int, most: int} What the patient heard last about the own part: while the stay went on, or before it */
    private function told(Stay $s): ?array
    {
        $c = CaseCount::query()->where('stay_id', $s->id)->orderByDesc('created_at')->orderByDesc('id')->first() ?? StayCost::query()->whereIn('plan_id', StayPlan::query()->where('stay_id', $s->id)->select('id'))->orderByDesc('id')->first();

        return $c === null ? null : ['least' => $c->least_cents, 'most' => $c->most_cents];
    }

    /** @return Builder<Stay> */
    private function over(): Builder
    {
        return Stay::query()->where('state', 'gone')->where('way', '<>', 'mistake')->whereNotNull('in_at')->where('ended_at', '>', now()->subDays($this->limits->number('boardDays')));
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
