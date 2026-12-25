<?php

declare(strict_types=1);

namespace App\Buying;

use App\Country\Country;
use Illuminate\Support\Carbon;

/** Until when, and what is free. See docs/rules/store-and-returns.md. A lawyer must check the days for sending back. */
final readonly class OrderRules
{
    /** @var array<string, mixed> */
    private array $rules;

    public function __construct(string $file)
    {
        $this->rules = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    }

    public function number(string $key): int
    {
        return (int) $this->rules[$key];
    }

    /** @return list<string> */
    public function ways(): array
    {
        return array_column($this->rules['payWays'], 'key');
    }

    /** @return list<string> The ways that need a bank account of the vendor */
    public function byBank(): array
    {
        return array_column(array_filter($this->rules['payWays'], fn (array $w): bool => $w['account']), 'key');
    }

    /** @return list<string> */
    public function reasons(): array
    {
        return array_column($this->rules['reasons'], 'key');
    }

    /** @return list<array{key: string, title: string, area: string, items: list<array{title: string, find: list<string>, group: ?string}>}> */
    public function needs(): array
    {
        return $this->rules['needs'];
    }

    /** The end of the working day, some working days from now. Public holidays are not known here yet. */
    public function workdayEnd(int $days, Country $country): Carbon
    {
        return now($country->timezone)->startOfDay()->addWeekdays($days)->setTime(17, 0);
    }

    /** Some working hours from now. Work is from 8 to 17, Monday to Friday. */
    public function workHoursEnd(int $hours, Country $country): Carbon
    {
        $at = now($country->timezone);
        $left = $hours * 60;

        while (true) {
            [$opens, $closes] = [$at->copy()->setTime(8, 0), $at->copy()->setTime(17, 0)];

            if ($at->isWeekend() || $at->gte($closes)) {
                $at = $at->copy()->addDay()->setTime(8, 0);

                continue;
            }

            $at = $at->max($opens);
            $today = (int) $at->diffInMinutes($closes);

            if ($left <= $today) {
                return $at->copy()->addMinutes($left);
            }

            $left -= $today;
            $at = $closes->copy();
        }
    }

    /** @return list<int> */
    public function branchHours(): array
    {
        return $this->rules['branchHours'];
    }

    /** Why the centre can cancel free. Null: it cannot, the vendor is keeping its promise. */
    public function freeToCancel(Order $o, Country $country): ?string
    {
        $today = $country->today()->toDateString();

        return match (true) {
            $o->stage === 'sent' && $o->answer_by->isPast() => 'The vendor did not answer in time.',
            $o->stage === 'sent' => 'The vendor has not said yes, so it is free.',
            in_array($o->stage, ['accepted', 'on_way'], true) && $o->deliver_by !== null && $o->deliver_by < $today => 'It is late, so it is free.',
            $o->stage === 'accepted' && $this->laterThanStore($o, $country) => 'The vendor gave a later day than the store said, so it is free.',
            default => null,
        };
    }

    public function laterThanStore(Order $o, Country $country): bool
    {
        return $o->accepted_at !== null && $o->deliver_by !== null && $o->deliver_by > $o->accepted_at->copy()->setTimezone($country->timezone)->addDays($o->store_days)->toDateString();
    }

    /** The last day to send something back for this reason. Null: not possible. */
    public function returnUntil(string $reason, Order $o, OrderLine $line, Country $country): ?string
    {
        if ($o->received_at === null) {
            return null;
        }

        $here = $o->received_at->copy()->setTimezone($country->timezone)->startOfDay();

        return match ($reason) {
            'unopened' => $o->return_days === 0 ? null : $here->addDays($o->return_days)->toDateString(),
            // Seen when the box is opened. Later it is a fault.
            'missing', 'wrong' => $here->addDays(30)->toDateString(),
            default => $here->addMonthsNoOverflow(max($line->warranty, $this->number('faultMonths')))->toDateString(),
        };
    }

    public function payBy(Order $o, Country $country): ?string
    {
        return $o->pay_way === 'later' && $o->received_at !== null ? $o->received_at->copy()->setTimezone($country->timezone)->addDays($o->pay_days)->toDateString() : null;
    }
}
