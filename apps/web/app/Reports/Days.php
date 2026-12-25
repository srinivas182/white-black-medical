<?php

declare(strict_types=1);

namespace App\Reports;

use App\Country\Country;
use Illuminate\Support\Carbon;

/** Whole weeks and whole months, and the same length before. Nobody can choose single days: two answers one day apart would show that day. */
final readonly class Days
{
    private function __construct(public string $key, public Carbon $from, public Carbon $to, public Carbon $beforeFrom, public Carbon $beforeTo) {}

    public static function of(string $key, Country $country): self
    {
        $today = $country->today();
        $month = $today->copy()->startOfMonth();

        if ($key === 'week') {
            $from = $today->copy()->startOfWeek()->subWeek();

            return new self($key, $from, $from->copy()->addDays(6), $from->copy()->subWeek(), $from->copy()->subDay());
        }

        if ($key === 'now') {
            $first = $month->copy()->subMonthNoOverflow();

            return new self($key, $month, $today, $first, $first->copy()->addDays(min($today->day, $first->daysInMonth) - 1));
        }

        $length = ['month' => 1, 'quarter' => 3, 'year' => 12][$key];
        $from = $month->copy()->subMonths($length);

        return new self($key, $from, $month->copy()->subDay(), $from->copy()->subMonths($length), $from->copy()->subDay());
    }

    /** @return array{string, string} */
    public function now(): array
    {
        return [$this->from->toDateString(), $this->to->toDateString()];
    }

    /** @return array{string, string} */
    public function before(): array
    {
        return [$this->beforeFrom->toDateString(), $this->beforeTo->toDateString()];
    }
}
