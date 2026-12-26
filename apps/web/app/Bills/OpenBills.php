<?php

declare(strict_types=1);

namespace App\Bills;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What is still open on each bill: the bill, less its credit note, less everything paid.
 *
 * The payments are added up once for all bills, and not again for every bill: the load test showed that the old way
 * took three to four times as long in a centre with 90 000 bills.
 */
final class OpenBills
{
    public const string OPEN = 'b.total_cents + coalesce(c.total_cents, 0) - coalesce(p.paid, 0)';

    public static function query(): Builder
    {
        return DB::table('bills as b')
            ->leftJoin('bills as c', 'c.corrects_id', '=', 'b.id')
            ->leftJoinSub(DB::table('payments')->groupBy('bill_id')->selectRaw('bill_id, sum(amount_cents) as paid'), 'p', 'p.bill_id', '=', 'b.id')
            ->whereNull('b.corrects_id');
    }
}
