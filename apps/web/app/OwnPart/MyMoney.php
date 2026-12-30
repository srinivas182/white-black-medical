<?php

declare(strict_types=1);

namespace App\OwnPart;

use App\Bills\Bill;
use App\Bills\BillLine;
use App\Bills\Payment;
use App\Bills\PayWay;
use App\Booking\BookingSettings;
use App\Booking\CareLink;
use App\Booking\LinkedFiles;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Claims\Claim;
use App\Country\Country;
use App\Identity\Account;
use App\LocalMoney\WayDesk;
use App\Look\Looks;
use App\Matching\PayPlan;
use App\Matching\PlanDesk;
use App\Matching\RemitDesk;
use App\Online\PayLinks;
use App\Patients\Patient;
use App\Privacy\AccountEvents;
use App\Proof\ClaimAsk;
use App\Proof\ProofDesk;
use App\Proof\ProofReport;
use App\Refusal;
use App\StayFinal\FinalPages;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/** Bills in the account of a patient, from all centres. Never the code of an illness. Of a child from 12 years on nothing: a bill says where somebody has been. */
final readonly class MyMoney
{
    private const int MOST = 40;

    public function __construct(private LinkedFiles $files, private OwnMoney $money, private PayLinks $links, private Looks $looks, private OwnPartRules $rules) {}

    /** @return array{rows: list<array<string, mixed>>, plans: list<array<string, mixed>>} */
    public function page(Account $account): array
    {
        [$rows, $plans] = [[], []];

        foreach (CareLink::query()->with('person')->whereIn('person_id', $account->people()->select('id'))->oldest()->get() as $link) {
            $link->seesAll() && array_push($rows, ...($this->files->inside($link, fn (Centre $centre): array => $this->money->on($centre) ? $this->rows($link, $centre, $this->bills($link)) : []) ?? []));
            $link->seesAll() && array_push($plans, ...($this->files->inside($link, fn (Centre $centre): array => $this->money->on($centre) && app(RemitDesk::class)->on($centre) ? $this->plans($link, $centre) : []) ?? []));
        }

        usort($rows, fn (array $a, array $b): int => [$b['due'] > 0, $b['day'], $b['number']] <=> [$a['due'] > 0, $a['day'], $a['number']]);

        return ['rows' => $rows, 'plans' => $plans];
    }

    /** @return ?int How many bills wait for this person. Null: no bill at all */
    public function waits(Account $account): ?int
    {
        ['rows' => $rows, 'plans' => $plans] = $this->page($account);

        return $rows === [] ? null : count(array_filter($plans, fn (array $p): bool => $p['state'] === 'offered')) + count(array_filter($rows, fn (array $r): bool => $r['due'] > 0 || $r['answered'] || $r['decide']));
    }

    /** @return array<string, mixed> */
    public function one(Account $account, string $link, string $bill): array
    {
        return $this->inside($account, $link, $bill, function (Centre $centre, CareLink $link, Bill $bill): array {
            $zone = Country::of($centre->country)->timezone;
            $phone = BookingSettings::current()->phone;
            $stay = app(FinalPages::class)->forPatient($bill, Country::of($centre->country));

            return ['bill' => [
                ...$this->rows($link, $centre, collect([$bill]))[0], 'phone' => $phone === '' ? null : $phone,
                // Added in 2027.13: other ways to pay, with the own number of the centre.
                'ways' => app(WayDesk::class)->ready($centre),
                'lines' => array_values($bill->lines->map(fn (BillLine $l): array => ['name' => $l->name, 'quantity' => $l->quantity, 'amount' => $l->amount_cents, 'price' => $l->price_cents, 'unit' => $stay['units'][$l->service_id] ?? null])->all()),
                // Null: not the bill of a stay in hospital.
                'stay' => $stay === null ? null : Arr::except($stay, 'units'),
                'payments' => array_values($bill->payments->map(fn (Payment $p): array => ['id' => $p->id, 'aid' => $p->way === PayWay::MedicalAid, 'way' => $p->way->value, 'amount' => $p->amount_cents, 'day' => $p->day])->all()),
                'talk' => array_values(BillTalk::query()->where('bill_id', $bill->id)->orderBy('id')->get()->map(fn (BillTalk $t): array => ['id' => $t->id, 'mine' => $t->side === 'patient', 'words' => $t->words, 'name' => $t->name, 'at' => $t->created_at->copy()->setTimezone($zone)->format('Y-m-d H:i')])->all()),
                // Null: no papers were asked for.
                'proof' => app(ProofReport::class)->forPatient($bill, $centre),
            ]];
        });
    }

    /** Yes or no to paying in parts. Only then it counts. */
    public function agree(Account $account, string $linkId, string $planId, bool $yes): void
    {
        $link = CareLink::mine($account, $linkId);
        abort_unless($link->seesAll(), 404);
        $done = $this->files->inside($link, function (Centre $centre) use ($link, $planId, $yes): bool {
            abort_unless(app(RemitDesk::class)->on($centre), 404);
            app(PlanDesk::class)->agree(PayPlan::query()->whereIn('patient_id', CareBook::files(Patient::query()->findOrFail($link->patient_id)))->findOrFail($planId), $yes, 'app');

            return true;
        });
        $done === null && throw new Refusal('This centre is closed now.');
    }

    /** @return list<array<string, mixed>> */
    private function plans(CareLink $link, Centre $centre): array
    {
        $patient = Patient::query()->find($link->patient_id);
        $plans = $patient === null ? collect() : PayPlan::query()->with(['days', 'bills'])->whereIn('patient_id', CareBook::files($patient))->whereIn('state', ['offered', 'agreed'])->latest()->limit(5)->get()->toBase();
        $stands = app(PlanDesk::class)->stand($plans, Country::of($centre->country));
        $phone = BookingSettings::current()->phone;

        return array_values($plans->filter(fn (PayPlan $p): bool => $stands[$p->id]['state'] !== 'kept')->map(fn (PayPlan $p): array => ['id' => $p->id, 'link' => $link->id, 'who' => $link->person->first_name, 'centre' => $this->looks->of($centre)->name(), 'phone' => $phone === '' ? null : $phone, 'cents' => $p->cents, ...$stands[$p->id]])->all());
    }

    public function ask(Account $account, string $link, string $bill, string $words, string $key): void
    {
        $this->inside($account, $link, $bill, fn (Centre $centre, CareLink $link, Bill $bill) => $this->money->ask($bill, $words, $link->person->first_name, $key));
    }

    public function papers(Account $account, string $link, string $bill, string $ask, bool $yes): void
    {
        $centre = $this->inside($account, $link, $bill, function (Centre $centre, CareLink $link, Bill $bill) use ($ask, $yes): string {
            $desk = app(ProofDesk::class);
            abort_unless($desk->on($centre), 404);
            $id = ClaimAsk::query()->whereIn('claim_id', Claim::query()->where('bill_id', $bill->id)->select('id'))->findOrFail($ask)->id;
            $desk->agree($id, $yes, 'app', null);

            return $this->looks->of($centre)->name();
        });
        app(AccountEvents::class)->add($account, $yes ? 'proof_yes' : 'proof_no', ['centre' => $centre]);
    }

    /** @return string The page to pay on. It shows no name and nothing of what was done */
    public function pay(Account $account, string $link, string $bill): string
    {
        return $this->inside($account, $link, $bill, fn (Centre $centre, CareLink $link, Bill $bill): string => $this->links->make($bill));
    }

    /**
     * @param  Collection<int, Bill>  $bills
     * @return list<array<string, mixed>>
     */
    private function rows(CareLink $link, Centre $centre, Collection $bills): array
    {
        $shares = $this->money->shares($bills);
        $online = $bills->contains(fn (Bill $b): bool => $this->links->possible($b));
        $last = BillTalk::query()->whereIn('bill_id', $bills->pluck('id')->all())->orderBy('id')->get(['id', 'centre_id', 'bill_id', 'side', 'created_at'])->keyBy('bill_id');
        $name = $this->looks->of($centre)->name();
        $decide = app(ProofReport::class)->undecided(array_values($bills->pluck('id')->all()), $centre);

        return array_values($bills->map(function (Bill $b) use ($shares, $online, $last, $link, $name, $decide): array {
            $s = $shares[$b->id];

            return [
                'link' => $link->id, 'id' => $b->id, 'who' => $link->person->first_name, 'centre' => $name, 'number' => $b->number, 'day' => $b->day, 'total' => $b->total_cents, 'due' => $s['due'], 'state' => $s['state'], 'aid' => $s['aid'],
                'byAid' => $s['claim'] !== null, 'scheme' => $s['claim'] === null ? null : ($b->details['medicalAid']['scheme'] ?? null), 'sent' => $s['claim']->given['on'] ?? null,
                'part' => $s['part'] === null ? null : ['amount' => $s['part']->amount_cents, 'why' => $this->rules->why[$s['part']->why], 'words' => $s['part']->words],
                'decide' => in_array($b->id, $decide, true), 'online' => $online && $s['due'] > 0, 'asked' => $last->get($b->id)?->side === 'patient', 'answered' => $last->get($b->id)?->side === 'centre' && $last->get($b->id)->created_at->gt(now()->subDays($this->rules->sureDays)),
            ];
        })->all());
    }

    /** @return Collection<int, Bill> */
    private function bills(CareLink $link): Collection
    {
        $patient = Patient::query()->find($link->patient_id);

        return $patient === null ? collect() : Bill::query()->whereIn('patient_id', CareBook::files($patient))->whereNull('corrects_id')->whereNotIn('id', FinalPages::quiet())->with(['payments', 'creditNote'])->orderByDesc('number')->limit(self::MOST)->get()->toBase();
    }

    /**
     * @template T
     *
     * @param  callable(Centre, CareLink, Bill): T  $work
     * @return T
     */
    private function inside(Account $account, string $linkId, string $billId, callable $work): mixed
    {
        $link = CareLink::mine($account, $linkId);
        abort_unless($link->seesAll(), 404);
        $done = $this->files->inside($link, function (Centre $centre) use ($link, $billId, $work): array {
            abort_unless($this->money->on($centre), 404);
            $files = CareBook::files(Patient::query()->findOrFail($link->patient_id));

            return [$work($centre, $link, Bill::query()->whereIn('patient_id', $files)->whereNull('corrects_id')->whereNotIn('id', FinalPages::quiet())->with(['payments', 'creditNote', 'lines'])->findOrFail($billId))];
        });

        return $done === null ? throw new Refusal('This centre is closed now.') : $done[0];
    }
}
