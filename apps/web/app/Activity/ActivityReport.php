<?php

declare(strict_types=1);

namespace App\Activity;

use App\Country\Country;
use Illuminate\Support\Carbon;

/** Reads the log of the current centre for screens. */
final class ActivityReport
{
    /** @return array{labels: list<string>, values: list<int>} */
    public function perDay(int $days, string $label = 'D'): array
    {
        $first = Carbon::now(Country::zone())->startOfDay()->subDays($days - 1);
        $found = Activity::query()
            ->where('created_at', '>=', $first)
            ->selectRaw('(created_at at time zone ?)::date as day, count(*) as lines', [Country::zone()])
            ->groupBy('day')->toBase()->pluck('lines', 'day');

        $labels = $values = [];

        for ($i = 0; $i < $days; $i++) {
            $day = $first->copy()->addDays($i);
            $labels[] = $day->format($label);
            $values[] = (int) ($found[$day->toDateString()] ?? 0);
        }

        return ['labels' => $labels, 'values' => $values];
    }

    /** @return list<array{id: int, actor: string, action: string, details: array<string, string>, at: string}> */
    public function latest(int $lines): array
    {
        return array_values(Activity::query()->where('action', '<>', 'patient.opened')->orderByDesc('id')->limit($lines)->get()->map(fn (Activity $a): array => [
            'id' => $a->id,
            'actor' => $a->actor,
            'action' => $a->action,
            'details' => $a->details,
            'at' => $a->created_at->setTimezone(Country::zone())->format('j M, H:i'),
        ])->all());
    }
}
