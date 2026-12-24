<?php

declare(strict_types=1);

namespace App\Bills;

use App\Country\Country;
use Illuminate\Support\Carbon;

/** A stretch of days up to today, and the same stretch before it. Half a month is never compared with a whole one. */
final readonly class Period
{
    private function __construct(public string $key, public Carbon $from, public Carbon $to, public Carbon $beforeFrom, public Carbon $beforeTo, public string $before) {}

    public static function of(string $key, Country $country): self
    {
        $today = $country->today();

        if ($key === 'week') {
            $from = $today->copy()->startOfWeek();

            return new self('week', $from, $today, $from->copy()->subWeek(), $today->copy()->subWeek(), 'Same days last week');
        }

        if ($key === 'month') {
            $from = $today->copy()->startOfMonth();
            $first = $from->copy()->subMonthNoOverflow();

            // On 31 March the days before are the whole of February.
            return new self('month', $from, $today, $first, $first->copy()->addDays(min($today->day, $first->daysInMonth) - 1), 'Same days last month');
        }

        return new self('day', $today, $today, $today->copy()->subWeek(), $today->copy()->subWeek(), 'Same day last week');
    }

    /** @return array{string, string} */
    public function days(): array
    {
        return [$this->from->toDateString(), $this->to->toDateString()];
    }

    /** @return array{string, string} */
    public function daysBefore(): array
    {
        return [$this->beforeFrom->toDateString(), $this->beforeTo->toDateString()];
    }
}
