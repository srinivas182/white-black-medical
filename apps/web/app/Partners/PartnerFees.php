<?php

declare(strict_types=1);

namespace App\Partners;

use App\Packages\Invoice;
use Illuminate\Support\Carbon;

/**
 * What a partner gets from HQ. Only out of what a centre has paid to HQ for its package, and only after it has paid.
 * It is counted anew each time from the invoices and the agreements. A paper takes what is not on an earlier paper yet,
 * so an invoice that is taken back later comes off the next paper by itself.
 *
 * @phpstan-type Line array{invoice: string, number: int, centre: string, month: string, cents: int}
 */
final readonly class PartnerFees
{
    /** @return array{ready: list<Line>, total: int, waits: int} Waits: the centre has not paid yet */
    public function open(Partner $p): array
    {
        $terms = array_values(PartnerTerm::query()->where('partner_id', $p->id)->whereNotNull('yes_at')->orderBy('from_month')->orderBy('yes_at')->get()->all());
        $links = PartnerCentre::query()->with('centre')->where('partner_id', $p->id)->get()->keyBy('for_centre_id');
        $said = [];

        foreach (PartnerPaper::query()->where('partner_id', $p->id)->get() as $paper) {
            foreach ($paper->lines as $l) {
                $said[$l['invoice']] = ($said[$l['invoice']] ?? 0) + $l['cents'];
            }
        }

        $ready = [];
        $waits = 0;

        foreach (Invoice::query()->with(['payments', 'creditNote'])->whereIn('for_centre_id', $links->keys())->whereNull('corrects_id')->orderBy('month')->orderBy('number')->get()->groupBy('for_centre_id') as $id => $invoices) {
            $link = $links->get($id) ?? throw new \LogicException('A centre without its partner.');
            $good = $invoices->filter(fn (Invoice $i): bool => $i->creditNote === null)->values();
            $first = $good->first();

            foreach ($invoices as $i) {
                $fee = $first === null || $i->creditNote !== null || ($link->ended_at !== null && $i->month > $link->ended_at->toDateString()) ? 0 : $this->fee($i, $first, $terms);

                if ($fee > 0 && $i->open() > 0) {
                    $waits += $fee;
                    $fee = 0;
                }

                $left = $fee - ($said[$i->id] ?? 0);
                $left === 0 || $ready[] = ['invoice' => $i->id, 'number' => $i->number, 'centre' => $link->centre->name, 'month' => $i->month, 'cents' => $left];
            }
        }

        return ['ready' => $ready, 'total' => array_sum(array_column($ready, 'cents')), 'waits' => $waits];
    }

    /** @param  list<PartnerTerm>  $terms  The oldest first */
    private function fee(Invoice $i, Invoice $first, array $terms): int
    {
        $term = null;

        foreach ($terms as $t) {
            $t->from_month <= $i->month && $term = $t;
        }

        if ($term === null || (int) Carbon::parse($first->month)->diffInMonths(Carbon::parse($i->month)) >= $term->months) {
            return 0;
        }

        // Tenths of a percent are whole numbers, so no cent is lost on the way.
        $net = $i->total_cents - $i->vat_cents;

        return intdiv(2 * $net * (int) round($term->percent * 10) + 1000, 2000) + ($i->is($first) ? $term->once_cents : 0);
    }
}
