<?php

declare(strict_types=1);

namespace App\Booking;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Diary\Diary;
use App\Diary\WorkHours;
use App\Prices\Service;
use App\Refusal;
use App\Tenancy\CentreContext;

/** Saves what patients may book themselves. */
final readonly class BookingPlanner
{
    public function __construct(private BookingPlaces $places, private Diary $diary, private ActivityLog $log, private CentreContext $context) {}

    /** @param  array{open: bool, phone: string, town: string, lead_hours: int, days_ahead: int, change_hours: int, people: list<string>, services: list<string>}  $data */
    public function save(array $data, Centre $centre, StaffMember $by): void
    {
        $people = $this->diary->people()->filter(fn (StaffMember $m): bool => in_array($m->id, $data['people'], true));
        $services = Service::query()->where('offered', true)->whereKey($data['services'])->pluck('id')->all();

        if ($data['open']) {
            $people->isEmpty() && throw new Refusal('Choose at least one person whom patients may book.');
            $services === [] && throw new Refusal('Choose at least one service that patients may book.');
            WorkHours::query()->whereIn('staff_member_id', $people->pluck('id'))->exists() || throw new Refusal('Nobody you chose has working hours yet. Set them under Hours and rooms first.');
        }

        $before = BookingSettings::current();
        $was = $before->open;
        $before->centre_id = $this->context->requireCentreId();
        $before->fill([...array_diff_key($data, ['town' => 0, 'services' => 0]), 'people' => array_values($people->pluck('id')->all())])->save();
        Service::query()->update(['online' => false]);
        Service::query()->whereKey($services)->update(['online' => true]);
        $this->places->save($centre, $data['town'], $data['open']);
        $this->log->centre($by, $was === $data['open'] ? 'booking.changed' : ($data['open'] ? 'booking.opened' : 'booking.closed'));
    }
}
