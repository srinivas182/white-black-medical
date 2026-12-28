<?php

declare(strict_types=1);

namespace App\Centres;

use App\Updates\Updates;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The small numbers in the menu, such as "3 results wait". To count them takes about 100 questions, more than most pages themselves.
 *
 * They are kept for a minute for each person, and forgotten for everybody of the centre as soon as anything is written there.
 * What other places do without writing in the centre, such as a new package, shows after this minute.
 */
final readonly class MenuNumbers
{
    public const int SECONDS = 60;

    public function __construct(private Updates $updates) {}

    /**
     * @template T of array<string, mixed>
     *
     * @param  Closure(): T  $count
     * @return T
     */
    public function of(Centre $centre, StaffMember $me, bool $app, Closure $count): array
    {
        // Who may do more, or has a new function, never sees the numbers of before.
        $what = hash('xxh128', json_encode([$me->roles, $centre->package, $this->updates->of($centre), $app], JSON_THROW_ON_ERROR));

        return Cache::remember("menu:{$centre->id}:{$this->round($centre->id)}:{$me->id}:{$what}", self::SECONDS, $count);
    }

    /** Something was written in this centre. */
    public static function changed(string $centreId): void
    {
        Cache::put("menu-round:{$centreId}", bin2hex(random_bytes(6)), 3600);
    }

    /**
     * Writes something that no number of the menu counts.
     *
     * @param  Closure(): mixed  $work
     */
    public static function quietly(Closure $work): void
    {
        $before = DB::hasModifiedRecords();
        $work();
        $before || DB::forgetRecordModificationState();
    }

    private function round(string $centreId): string
    {
        return (string) Cache::get("menu-round:{$centreId}", '');
    }
}
