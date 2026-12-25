<?php

declare(strict_types=1);

namespace App\Diary;

use App\Centres\Centre;
use App\Tenancy\CentreContext;
use App\Updates\Updates;
use Illuminate\Support\Carbon;

/** Puts own hours for online visits in place of the working hours, or next to them. */
final readonly class OnlineTimes
{
    public function __construct(private Updates $updates, private CentreContext $context) {}

    public function on(): bool
    {
        $centre = Centre::query()->find($this->context->requireCentreId());

        return $centre !== null && $this->updates->has('my-hours', $centre);
    }

    /**
     * @param  array<string, list<array{string, string}>>  $usual  Working hours of this day per person
     * @param  list<string>  $people
     * @return array<string, list<array{string, string}>>
     */
    public function instead(array $usual, array $people, Carbon $date): array
    {
        if (! $this->on()) {
            return $usual;
        }

        $away = DaysAway::query()->whereIn('staff_member_id', $people)->where('first_day', '<=', $date->toDateString())->where('last_day', '>=', $date->toDateString())->pluck('staff_member_id')->all();
        $here = array_values(array_diff($people, $away));
        $own = OnlineHours::query()->whereIn('staff_member_id', $here)->where('weekday', $date->dayOfWeekIso)->get()->toBase();
        $only = OnlineDoctor::query()->whereIn('staff_member_id', $here)->where('usual_too', false)->pluck('staff_member_id')->all();
        $all = [];

        foreach ($here as $person) {
            $all[$person] = self::merge([...(in_array($person, $only, true) ? [] : $usual[$person] ?? []), ...array_values($own->where('staff_member_id', $person)->map(fn (OnlineHours $h): array => [$h->starts, $h->ends])->all())]);
        }

        return $all;
    }

    /**
     * Stretches that touch become one, so no time is offered twice.
     *
     * @param  list<array{string, string}>  $stretches
     * @return list<array{string, string}>
     */
    public static function merge(array $stretches): array
    {
        sort($stretches);
        $one = [];

        foreach ($stretches as [$from, $to]) {
            $last = array_key_last($one);

            if ($last !== null && $from <= $one[$last][1]) {
                $one[$last][1] = max($one[$last][1], $to);
            } else {
                $one[] = [$from, $to];
            }
        }

        return $one;
    }
}
