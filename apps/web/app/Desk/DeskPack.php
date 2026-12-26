<?php

declare(strict_types=1);

namespace App\Desk;

use App\Access\Ability;
use App\Bills\BillSettings;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\Diary;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Look\Looks;
use App\Prices\Payer;
use App\Prices\PriceList;
use App\Prices\Service;
use App\Queue\Place;

/** What a computer at the desk may keep for one day. No ID numbers, no phone numbers, no reasons, no medical aids, nothing of other days. */
final readonly class DeskPack
{
    public function __construct(private Diary $diary, private Looks $looks) {}

    /** @return array<string, mixed> */
    public function today(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $zone = $country->timezone;
        $visits = Visit::query()->with(['patient', 'person', 'service'])->where('starts_at', '>=', $today)->where('starts_at', '<', $today->copy()->addDay())->where('state', '<>', VisitState::Cancelled)->orderBy('starts_at')->orderBy('id')->get();
        $places = Place::query()->where('day', $today->toDateString())->get()->keyBy('visit_id');
        $people = $this->diary->people();
        $prices = PriceList::load();
        $day = $today->toDateString();
        $cash = $me->may(Ability::MakeBills);

        return [
            'v' => 1, 'person' => ['id' => $me->id, 'name' => $me->name], 'centre' => ['name' => $this->looks->of($centre)->name(), 'address' => BillSettings::current()->address],
            'now' => now()->utc()->toIso8601ZuluString('millisecond'), 'day' => $day, 'until' => $today->copy()->endOfDay()->utc()->toIso8601ZuluString(), 'zone' => $zone, 'cash' => $cash, 'bookings' => $visits->where('walk_in', false)->count(),
            'visits' => array_values($visits->map(fn (Visit $v): array => [
                'id' => $v->id, 'patient' => $v->patient->name(), 'file' => $v->patient->file_number, 'at' => $v->walk_in ? '' : $v->starts_at->copy()->setTimezone($zone)->format('H:i'), 'person' => $v->person->name, 'personId' => $v->staff_member_id,
                'service' => $v->service->name, 'serviceId' => $v->service_id, 'state' => $v->state->value, 'number' => ($place = $places->get($v->id))?->number, 'walkIn' => $v->walk_in, 'online' => $v->service->kind === 'video',
                'came' => $v->arrived_at?->utc()->toIso8601ZuluString('millisecond'), 'urgency' => $place?->urgency->key() ?? 'normal', 'billed' => $v->bill_id !== null,
            ])->all()),
            'people' => array_values($people->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all()),
            'services' => array_values(Service::query()->where('offered', true)->where('kind', '<>', 'video')->orderBy('name')->get()->map(function (Service $s) use ($prices, $day, $people, $cash): array {
                $all = ['' => $prices->on($day, $s->id, Payer::Cash)];

                foreach ($people as $m) {
                    $own = $prices->on($day, $s->id, Payer::Cash, $m->id);
                    $own === $all[''] || $all[$m->id] = $own;
                }

                return ['id' => $s->id, 'name' => $s->name, 'prices' => (object) ($cash ? array_filter($all, fn (?int $c): bool => $c !== null) : [])];
            })->all()),
        ];
    }
}
