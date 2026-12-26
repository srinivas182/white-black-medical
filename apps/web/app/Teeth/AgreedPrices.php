<?php

declare(strict_types=1);

namespace App\Teeth;

use App\Diary\Visit;
use App\Patients\Patient;
use App\Prices\Payer;
use Illuminate\Support\Facades\DB;

/** What a patient said yes to in a plan is what stands on the bill, also when the price list went up since then. */
final class AgreedPrices
{
    /**
     * @return array<string, list<int>> Per service, one price for each time it was done in this visit. The lowest first
     */
    public static function of(?Visit $visit, Patient $patient, Payer $payer): array
    {
        // A second bill for the same visit takes the price list. A plan is worked out for who pays: another payer has another price.
        if ($visit === null || $visit->bill_id !== null || $patient->payer !== $payer->value) {
            return [];
        }

        $prices = [];
        $rows = DB::table('dental_items as i')->join('treatments as t', 't.id', '=', 'i.treatment_id')->where('t.visit_id', $visit->id)->where('i.state', 'done')->whereNotNull('i.price_cents')->whereNotNull('i.service_id')->orderBy('i.price_cents')->get(['i.service_id', 'i.price_cents']);

        foreach ($rows as $r) {
            $prices[(string) $r->service_id][] = (int) $r->price_cents;
        }

        return $prices;
    }

    /**
     * Splits an amount into parts with one price each. What is above the plan takes the price list.
     *
     * @param  list<int>  $agreed
     * @return list<array{quantity: int, price: ?int}> Price empty: from the list
     */
    public static function parts(int $quantity, array $agreed): array
    {
        $parts = [];

        foreach (array_count_values(array_slice($agreed, 0, $quantity)) as $price => $times) {
            $parts[] = ['quantity' => $times, 'price' => $price];
        }

        return count($agreed) >= $quantity ? $parts : [...$parts, ['quantity' => $quantity - count($agreed), 'price' => null]];
    }
}
