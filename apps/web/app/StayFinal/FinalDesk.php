<?php

declare(strict_types=1);

namespace App\StayFinal;

use App\Activity\ActivityLog;
use App\Bills\Bill;
use App\Bills\BillDraft;
use App\Bills\BillMaker;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\MoneyDay\MoneyGate;
use App\OwnPart\OwnMoney;
use App\Patients\Deaths;
use App\Patients\Patient;
use App\Prices\Money;
use App\Prices\VatSettings;
use App\Refusal;
use App\StayClaims\StayClaimDesk;
use App\Updates\Updates;
use App\Wards\Admission;
use App\Wards\CaseDesk;
use App\Wards\DepositDesk;
use App\Wards\Stay;
use App\Wards\StayBill;
use App\Wards\StayItem;
use App\Wards\StayList;
use App\Wards\StayListPrice;
use App\Wards\StayPlan;
use App\Wards\WardBook;
use Illuminate\Validation\ValidationException;

/**
 * One bill for a stay. The program finds, a person checks, and only a person closes it. The money goes straight to the hospital.
 *
 * @phpstan-import-type Line from StayFinal
 * @phpstan-import-type Left from StayFinal
 */
final readonly class FinalDesk
{
    public const string UPDATE = 'stay-final';

    public const string FAMILY = 'This person has died. Nothing about money goes out by itself. Talk with the family first, and give them the paper.';

    public function __construct(private WardBook $book, private CaseDesk $cases, private Updates $updates, private Found $found, private BillMaker $bills, private DepositDesk $deposits, private OwnMoney $money, private ActivityLog $log, private MoneyGate $gate) {}

    public function on(Centre $centre): bool
    {
        return $this->cases->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    /**
     * @param  array{list: string, lines: list<array{item: string, count: int, why: string}>, left: array<string, string>, words: ?string, key: string}  $said
     */
    public function write(string $stayId, array $said, Centre $centre, StaffMember $me): void
    {
        $this->book->alone(function () use ($stayId, $said, $centre, $me): void {
            if (StayFinal::query()->where('key', $said['key'])->exists()) {
                return;
            }

            $country = Country::of($centre->country);
            $stay = $this->stay($stayId);
            $this->mayStart($stay);
            $list = $this->list($stay, $said['list'], $country);
            $found = $this->found->of($stay, $centre, $country);
            $prices = StayListPrice::query()->where('list_id', $list->id)->pluck('cents', 'item_id');
            $items = StayItem::query()->whereIn('id', [...array_column($said['lines'], 'item'), ...array_keys($found['counts'])])->get()->keyBy('id');
            $errors = $lines = [];
            $seen = [];

            foreach ($said['lines'] as $i => $l) {
                $item = $items->get($l['item']) ?? throw new Refusal('Something on this page is not sold any more. Load the page again.');
                ! isset($seen[$item->id]) || throw new Refusal("{$item->name} stands there twice. Write one line for it.");
                $seen[$item->id] = true;
                $here = $found['counts'][$item->id] ?? 0;
                $l['count'] !== $here && $l['why'] === '' && $errors["lines.{$i}.why"] = $here === 0 ? 'Write why it stands on the bill.' : "The program found {$here}. Write why it is different.";
                $l['count'] > 0 && ! $prices->has($item->id) && $errors["lines.{$i}.count"] = 'No price stands in this list. Write 0 and say why, or choose another list.';
                $lines[] = ['item' => $item->id, 'name' => $item->name, 'unit' => $item->unit, 'count' => $l['count'], 'cents' => (int) ($prices[$item->id] ?? 0), 'found' => $here, 'why' => $l['why']];
            }

            // Nobody can lose a line on the way.
            array_diff(array_keys($found['counts']), array_keys($seen)) === [] || throw new Refusal('Something new was written down for this stay. Load the page again.');
            $errors === [] || throw ValidationException::withMessages($errors);
            $left = array_map(fn (array $h): array => [...$h, 'why' => $said['left'][$h['key']] ?? ''], $found['holes']);
            $total = array_sum(array_map(fn (array $l): int => $l['count'] * $l['cents'], $lines));
            StayFinal::query()->where('stay_id', $stay->id)->whereNull('off_at')->update(['off_at' => now()]);
            StayFinal::create(['stay_id' => $stay->id, 'list_id' => $list->id, 'lines' => $lines, 'left_out' => $left, 'words' => $said['words'], 'total_cents' => $total, 'key' => $said['key'], 'made_by' => $me->id]);
            $this->log->centre($me, 'final.written', ['person' => $stay->patient->name()], patientId: $stay->patient_id);
        });
    }

    /** Billed in another way, or not at all. Written again, it is open once more. */
    public function none(string $stayId, string $why, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($stayId, $why, $key, $me): void {
            if (StayFinal::query()->where('key', $key)->exists()) {
                return;
            }

            $stay = $this->stay($stayId);
            $this->mayStart($stay);
            $stay->state === 'gone' || throw new Refusal('This person is still here. Say it after the stay.');
            StayFinal::query()->where('stay_id', $stay->id)->whereNull('off_at')->update(['off_at' => now()]);
            StayFinal::create(['stay_id' => $stay->id, 'lines' => [], 'left_out' => [], 'none_why' => $why, 'total_cents' => 0, 'key' => $key, 'made_by' => $me->id]);
            $this->log->centre($me, 'final.none', ['person' => $stay->patient->name()], patientId: $stay->patient_id);
        });
    }

    /** The draft becomes a bill with a number. After that only the bill can be corrected, as every other one. */
    public function close(string $stayId, string $final, string $billTo, Centre $centre, StaffMember $me): Bill
    {
        return $this->book->alone(function () use ($stayId, $final, $billTo, $centre, $me): Bill {
            $of = StayFinal::query()->where('stay_id', $stayId)->findOrFail($final);

            if ($of->bill_id !== null) {
                self::live($of) || throw new Refusal('This bill was taken back. Save the draft again, then close it.');

                return Bill::query()->findOrFail($of->bill_id);
            }

            $of->off_at === null && $of->none_why === null || throw new Refusal('Somebody has written this again. Load the page again.');
            $stay = $this->stay($stayId);
            $stay->state === 'gone' || throw new Refusal('This person is still here. Close the bill after the stay: a night can still come.');
            $why = $this->stops($of, $stay, $centre);
            $why === null || throw new Refusal($why);
            $country = Country::of($centre->country);
            $vat = VatSettings::current();
            $kinds = StayItem::query()->whereIn('id', array_column($of->lines, 'item'))->pluck('vat_kind', 'id');
            $lines = array_values(array_map(fn (array $l): array => ['service_id' => $l['item'], 'name' => $l['name'], 'quantity' => $l['count'], 'price_cents' => $l['cents'], 'vat_kind' => $vat->registered ? (string) $kinds[$l['item']] : 'exempt', 'vat_rate' => $vat->registered && $kinds[$l['item']] === 'standard' ? $country->vatRateOn($country->today()->toDateString()) : 0], array_filter($of->lines, fn (array $l): bool => $l['count'] > 0)));
            $lines !== [] || throw new Refusal('Nothing stands on this bill.');
            $file = $stay->patient->merged_into ?? $stay->patient_id;
            $bill = $this->bills->make(new BillDraft($file, Patient::query()->findOrFail($file)->payer, null, [], '', '', $billTo, $of->total_cents, $of->id, stay: $lines), $centre, $me);
            $bill instanceof Bill || throw new Refusal('This bill needs a yes of somebody else.');
            $of->update(['closed_by' => $me->id, 'closed_at' => now(), 'bill_id' => $bill->id]);
            app(StayClaimDesk::class)->begins($bill, $stay, $centre);
            // So the page of the prices can compare it with what was told before the stay.
            $plan = StayPlan::query()->where('stay_id', $stay->id)->value('id');
            $plan === null || StayBill::query()->firstOrCreate(['bill_id' => $bill->id], ['plan_id' => $plan, 'made_by' => $me->id]);
            $this->log->centre($me, 'final.closed', ['person' => $stay->patient->name(), 'number' => (string) $bill->number, 'amount' => Money::text($bill->total_cents, $country->sign)], patientId: $stay->patient_id);

            return $bill;
        });
    }

    /** The deposit pays what the patient has to pay, and never the part of a medical aid. */
    public function deposit(string $stayId, string $key, Centre $centre, StaffMember $me): int
    {
        $of = StayFinal::query()->where('stay_id', $stayId)->whereNull('off_at')->whereNotNull('bill_id')->firstOrFail();
        $admission = Admission::query()->where('stay_id', $stayId)->firstOrFail();
        $due = $this->money->due(Bill::query()->with(['payments', 'creditNote'])->findOrFail($of->bill_id));
        $due > 0 || throw new Refusal('The patient has nothing to pay now. With a medical aid: write down the own part first.');

        return $this->deposits->toBill($admission->id, (string) $of->bill_id, $key, Country::of($centre->country), $me, $due);
    }

    /** With VAT the hospital has to say for each thing which kind it is. */
    public function vat(string $item, string $kind, StaffMember $me): void
    {
        $of = StayItem::query()->findOrFail($item);
        $of->update(['vat_kind' => $kind]);
        $this->log->centre($me, 'final.vat', ['what' => $of->name]);
    }

    /** @return ?string Why a draft cannot be closed. Null: nothing stands in the way */
    public function stops(StayFinal $of, Stay $stay, Centre $centre): ?string
    {
        $found = $this->found->of($stay, $centre, Country::of($centre->country));
        $then = array_filter(array_column($of->lines, 'found', 'item'));
        $now = $found['counts'];
        ksort($then);
        ksort($now);

        if ($then !== $now || array_column($of->left_out, 'count', 'key') !== array_column($found['holes'], 'count', 'key')) {
            return 'Something was written down after this draft. Look at it, and save it again.';
        }

        if (array_filter($of->left_out, fn (array $l): bool => $l['why'] === '') !== []) {
            return 'Something has no price. Say for each one what happens with it.';
        }

        return self::withoutVat($of) === [] ? $this->gate->stops($of, $centre) : 'Say for each thing if VAT is in the price.';
    }

    /** @return list<array{id: string, name: string}> */
    public static function withoutVat(StayFinal $of): array
    {
        $on = array_column(array_filter($of->lines, fn (array $l): bool => $l['count'] > 0), 'item');

        return VatSettings::current()->registered ? array_values(StayItem::query()->whereIn('id', $on)->whereNull('vat_kind')->orderBy('name')->get()->map(fn (StayItem $i): array => ['id' => $i->id, 'name' => $i->name])->all()) : [];
    }

    /** Somebody who has died: nothing goes out by itself, and nothing by one tap. A person talks with the family first. */
    public static function died(string $patientId): bool
    {
        return Deaths::has($patientId);
    }

    /** A bill that was taken back as a whole makes room for a new one. */
    public static function live(?StayFinal $of): bool
    {
        return $of?->bill_id !== null && ! self::gone(Bill::query()->with('creditNote')->findOrFail($of->bill_id));
    }

    /** The whole bill was taken back, also when somebody still gets money. */
    public static function gone(Bill $bill): bool
    {
        return $bill->creditNote !== null && $bill->creditNote->total_cents === -$bill->total_cents;
    }

    private function mayStart(Stay $stay): void
    {
        in_array($stay->state, ['in', 'gone'], true) && $stay->way !== 'mistake' && $stay->in_at !== null || throw new Refusal('There was no stay, so there is no bill.');
        self::live(StayFinal::query()->where('stay_id', $stay->id)->whereNull('off_at')->first()) && throw new Refusal('The bill of this stay is closed. Take the bill back first, then write a new one.');
    }

    private function stay(string $id): Stay
    {
        return Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->findOrFail($id);
    }

    private function list(Stay $stay, string $id, Country $country): StayList
    {
        return $this->cases->lists($stay->in_at ?? $stay->asked_at, $country)->first(fn (StayList $l): bool => $l->id === $id) ?? throw new Refusal('This list does not count for this stay. Load the page again.');
    }
}
