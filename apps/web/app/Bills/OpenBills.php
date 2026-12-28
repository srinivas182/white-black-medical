<?php

declare(strict_types=1);

namespace App\Bills;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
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

    /**
     * The first few open bills. First everything is worked out, then put in order.
     *
     * With both in one question the database hopes to find enough open bills soon, and goes through the payments again for each bill.
     * Where nearly everything is paid, it never finds them: 70 seconds with 60 000 bills, see docs/testing/load.md.
     *
     * @param  literal-string  $which  After "open", for example "> 0"
     * @param  array<string, 'asc'|'desc'>  $order  day and number
     * @return Collection<string, int> Cents by bill
     */
    public static function first(string $which, array $order, int $many): Collection
    {
        $all = self::query()->whereRaw(self::OPEN." {$which}")->select(['b.id', 'b.day', 'b.number'])->selectRaw(self::OPEN.' as cents')->offset(0);
        $some = DB::query()->fromSub($all, 'x')->limit($many);

        foreach ($order as $column => $way) {
            $some->orderBy($column, $way);
        }

        return $some->pluck('cents', 'id')->mapWithKeys(fn (mixed $cents, int|string $id): array => [(string) $id => (int) $cents]);
    }
}
