<?php

declare(strict_types=1);

namespace App\Booking;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\Diary;
use App\Diary\Visit;
use App\Diary\WorkHours;
use App\Patients\Patient;
use App\Prices\Service;
use Illuminate\Support\Carbon;

/** The page where a centre decides what patients may book, and what comes of it. */
final readonly class BookingReport
{
    private const int DAYS = 14;

    public function __construct(private Diary $diary, private BookingPlaces $places) {}

    /** @return array<string, mixed> */
    public function page(Centre $centre): array
    {
        $settings = BookingSettings::current();
        $hours = WorkHours::query()->distinct()->pluck('staff_member_id')->all();

        return [
            'settings' => ['open' => $settings->open, 'phone' => $settings->phone, 'town' => $this->places->town($centre), 'lead_hours' => $settings->lead_hours, 'days_ahead' => $settings->days_ahead, 'change_hours' => $settings->change_hours, 'people' => $settings->people],
            'people' => $this->diary->people()->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name, 'hours' => in_array($m->id, $hours, true)])->all(),
            'services' => Service::query()->where('offered', true)->orderBy('name')->get()->map(fn (Service $s): array => ['id' => $s->id, 'name' => $s->name, 'minutes' => $s->minutes, 'online' => $s->online])->all(),
            ...$this->numbers($centre),
        ];
    }

    /** @return array<string, mixed> */
    private function numbers(Centre $centre): array
    {
        $zone = Country::of($centre->country)->timezone;
        $first = Carbon::now($zone)->startOfDay()->subDays(self::DAYS - 1);
        $sum = Visit::query()->toBase()->where('created_at', '>=', $first)->selectRaw('count(*) as all_visits, count(link_id) as online')->first();
        $coming = Visit::query()->whereNotNull('link_id')->where('state', 'booked')->where('starts_at', '>', now());
        $found = Visit::query()->toBase()->whereNotNull('link_id')->where('created_at', '>=', $first)->selectRaw('(created_at at time zone ?)::date as day, count(*) as n', [$zone])->groupBy('day')->pluck('n', 'day');
        $labels = $values = [];

        for ($i = 0; $i < self::DAYS; $i++) {
            $day = $first->copy()->addDays($i);
            $labels[] = $day->format('j M');
            $values[] = (int) ($found[$day->toDateString()] ?? 0);
        }

        return [
            'numbers' => [
                'online' => (int) ($sum->online ?? 0), 'all' => (int) ($sum->all_visits ?? 0), 'coming' => (clone $coming)->count(),
                'forms' => VisitForm::query()->whereIn('visit_id', (clone $coming)->select('id'))->count(), 'unchecked' => Patient::query()->where('unchecked', true)->count(),
            ],
            'days' => ['labels' => $labels, 'values' => $values],
        ];
    }
}
