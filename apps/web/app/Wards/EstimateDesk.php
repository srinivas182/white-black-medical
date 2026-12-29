<?php

declare(strict_types=1);

namespace App\Wards;

use App\Bills\Bill;
use App\Centres\StaffMember;
use App\Refusal;

/** From a price list to a number that a patient can plan with. A person looks at it and sends it. */
final readonly class EstimateDesk
{
    public function __construct(private WardRules $rules, private WardBook $book, private PriceDesk $prices, private PlanDesk $plans) {}

    /**
     * @param  array<string, int>  $counts  How many, by item
     * @return ?StayEstimate Null: tapped twice, it was written already
     */
    public function make(string $id, string $listId, array $counts, int $least, int $most, string $words, string $key, StaffMember $me): ?StayEstimate
    {
        return $this->book->alone(function () use ($id, $listId, $counts, $least, $most, $words, $key, $me): ?StayEstimate {
            if (StayEstimate::query()->where('key', $key)->exists()) {
                return null;
            }

            $plan = StayPlan::query()->findOrFail($id);
            // Only a list that counts on the day of the stay.
            $list = $this->prices->onDay($plan->day)->first(fn (StayList $l): bool => $l->id === $listId) ?? throw new Refusal('This list does not count on that day. Open the page again.');
            $lines = $this->lines($list, $counts);
            $total = array_sum(array_map(fn (array $l): int => $l['count'] * $l['cents'], $lines));
            // PlanDesk looks if the day is still open, and if the numbers fit together.
            $this->plans->cost($plan->id, $total, $least, $most, $words, $me);
            $cost = StayCost::query()->where('plan_id', $plan->id)->orderByDesc('id')->firstOrFail();

            return StayEstimate::create(['plan_id' => $plan->id, 'list_id' => $list->id, 'cost_id' => $cost->id, 'lines' => $lines, 'made_by' => $me->id, 'key' => $key]);
        });
    }

    /**
     * Which bills belong to this stay. So the hospital sees how good its estimates are.
     *
     * @param  list<string>  $bills
     */
    public function bills(string $id, array $bills, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $bills, $me): void {
            $plan = StayPlan::query()->findOrFail($id);
            $plan->state === 'here' || throw new Refusal('This person was not here yet.');
            $found = Bill::query()->where('patient_id', $plan->patient_id)->whereNull('corrects_id')->whereKey($bills)->pluck('id')->all();
            count($found) === count(array_unique($bills)) || throw new Refusal('One of these bills is not of this patient.');
            StayBill::query()->whereIn('bill_id', $found)->where('plan_id', '<>', $plan->id)->exists() && throw new Refusal('One of these bills belongs to another stay already.');
            StayBill::query()->where('plan_id', $plan->id)->whereNotIn('bill_id', $found)->delete();

            foreach (array_diff($found, StayBill::query()->where('plan_id', $plan->id)->pluck('bill_id')->all()) as $bill) {
                StayBill::create(['plan_id' => $plan->id, 'bill_id' => $bill, 'made_by' => $me->id]);
            }
        });
    }

    /**
     * What the hospital wants to ask before the stay, by its own rule. Null: it has none, or asks for nothing.
     *
     * @return ?array{cents: ?int, percent: ?int} Without cents: nobody has written an estimate yet
     */
    public static function deposit(bool $aid, ?StayCost $cost): ?array
    {
        $rule = DepositRule::query()->where('who', $aid ? 'aid' : 'own')->orderByDesc('id')->first();

        return match ($rule->way ?? 'none') {
            'fixed' => ['cents' => $rule?->cents, 'percent' => null],
            'part' => ['cents' => $cost === null ? null : (int) round($cost->most_cents * ($rule->percent ?? 0) / 100, -2), 'percent' => $rule?->percent],
            default => null,
        };
    }

    /**
     * @param  array<string, int>  $counts
     * @return list<array{name: string, unit: string, count: int, cents: int}>
     */
    private function lines(StayList $list, array $counts): array
    {
        $counts = array_filter($counts, fn (int $n): bool => $n > 0);
        $counts !== [] || throw new Refusal('Choose what this stay will have.');
        max($counts) <= $this->rules->mostOf || throw new Refusal("At most {$this->rules->mostOf} of one thing.");
        $items = StayItem::query()->whereKey(array_keys($counts))->orderBy('name')->orderBy('id')->get();
        $items->count() === count($counts) || throw new Refusal('Something on this page is not sold any more. Open the page again.');
        $prices = StayListPrice::query()->where('list_id', $list->id)->pluck('cents', 'item_id');
        $none = $items->filter(fn (StayItem $i): bool => ! $prices->has($i->id));
        // A sum with a hole in it would be told as the whole.
        $none->isEmpty() || throw new Refusal('No price stands in this list for: '.$none->pluck('name')->implode(', ').'. Write it in a new list, or leave it out and name it under "What is not in it".');

        return array_values($items->map(fn (StayItem $i): array => ['name' => $i->name, 'unit' => $i->unit, 'count' => $counts[$i->id], 'cents' => (int) $prices[$i->id]])->all());
    }
}
