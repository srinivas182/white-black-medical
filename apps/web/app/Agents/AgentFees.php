<?php

declare(strict_types=1);

namespace App\Agents;

use App\Packages\Invoice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * What an agent gets from HQ. Only out of package money that a centre has really paid to HQ. Nobody gets anything because an agent joined.
 * Level 1 is whoever told the centre about us, level 2 the agent who brought that one, and so on, as far as the plan has a percentage.
 * It is counted anew each time from invoices and plans. An invoice that is taken back later comes off the next paper by itself.
 *
 * @phpstan-type Line array{invoice: string, number: int, centre: string, month: string, level: int, cents: int}
 */
final readonly class AgentFees
{
    public function __construct(private AgentRules $rules) {}

    /**
     * This agent and everybody below, with the level on which this agent stands for them.
     *
     * @return array<string, int>
     */
    public function below(Agent $a): array
    {
        $rows = DB::select('with recursive below as (select id, 1 as level from agents where id = ? union all select a.id, b.level + 1 from agents a join below b on a.parent_id = b.id where b.level < ?) select id, level from below', [$a->id, $this->rules->most]);

        return array_column(array_map(fn (object $r): array => (array) $r, $rows), 'level', 'id');
    }

    /** @return array{ready: list<Line>, total: int, waits: int} Waits: the centre has not paid yet */
    public function open(Agent $a): array
    {
        $plans = AgentPlan::query()->whereNotNull('second_at')->orderBy('from_month')->orderBy('second_at')->get();
        $levels = $this->below($a);
        $links = AgentCentre::query()->with('centre')->whereIn('agent_id', array_keys($levels))->get()->keyBy('for_centre_id');
        $said = [];

        foreach (AgentPaper::query()->where('agent_id', $a->id)->get() as $paper) {
            foreach ($paper->lines as $l) {
                $said[$l['invoice']] = ($said[$l['invoice']] ?? 0) + $l['cents'];
            }
        }

        $ready = [];
        $waits = 0;

        foreach (Invoice::query()->with(['payments', 'creditNote'])->whereIn('for_centre_id', $links->keys())->whereNull('corrects_id')->orderBy('month')->orderBy('number')->get()->groupBy('for_centre_id') as $id => $invoices) {
            $link = $links->get($id) ?? throw new LogicException('A centre without its agent.');
            $level = $levels[$link->agent_id];
            $first = $invoices->first(fn (Invoice $i): bool => $i->creditNote === null);

            foreach ($invoices as $i) {
                $ended = ($link->ended_at !== null && $i->month > $link->ended_at->toDateString()) || ($a->off_at !== null && $i->month > $a->off_at->toDateString());
                $fee = $first === null || $i->creditNote !== null || $ended ? 0 : $this->fee($i, $first, $level, $plans);

                if ($fee > 0 && $i->open() > 0) {
                    $waits += $fee;
                    $fee = 0;
                }

                $left = $fee - ($said[$i->id] ?? 0);
                $left === 0 || $ready[] = ['invoice' => $i->id, 'number' => $i->number, 'centre' => $link->centre->name, 'month' => $i->month, 'level' => $level, 'cents' => $left];
            }
        }

        return ['ready' => $ready, 'total' => array_sum(array_column($ready, 'cents')), 'waits' => $waits];
    }

    /** @param  Collection<int, AgentPlan>  $plans  The oldest first */
    private function fee(Invoice $i, Invoice $first, int $level, Collection $plans): int
    {
        $plan = $plans->last(fn (AgentPlan $p): bool => $p->from_month <= $i->month) ?? $this->rules->first();

        // Without a number of months it goes on as long as the centre pays.
        if (! isset($plan->percents[$level - 1]) || ($plan->months > 0 && (int) Carbon::parse($first->month)->diffInMonths(Carbon::parse($i->month)) >= $plan->months)) {
            return 0;
        }

        // Tenths of a percent are whole numbers. Parts of a cent stay with HQ, so all levels together are never more than what is agreed.
        return intdiv(($i->total_cents - $i->vat_cents) * (int) round($plan->percents[$level - 1] * 10), 1000);
    }
}
