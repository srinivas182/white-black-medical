<?php

declare(strict_types=1);

namespace App\Support;

use App\Access\RoleBook;
use App\Bills\BillSettings;
use App\Booking\BookingSettings;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Connections\CentreConnection;
use App\Country\Country;
use App\Diary\Room;
use App\Diary\WorkHours;
use App\Messages\CentreMessage;
use App\Messages\MessageReport;
use App\Messages\Templates;
use App\Packages\Modules;
use App\Prices\Money;
use App\Prices\Payer;
use App\Prices\PriceList;
use App\Prices\Service;
use App\Prices\VatSettings;

/** What HQ can read inside a centre. Written by hand, line for line: nothing about patients, no keys, no phone numbers. */
final readonly class Inside
{
    private const string ZONE = 'Africa/Johannesburg';

    private const array DAYS = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    public function __construct(private RoleBook $roles, private Modules $modules, private Templates $templates) {}

    /** @return array{columns: list<string>, rows: list<list<string>>} */
    public function see(string $area, Centre $centre): array
    {
        return match ($area) {
            'team' => $this->team(), 'prices' => $this->prices($centre), 'diary' => $this->diary(), 'messages' => $this->messages(), default => $this->setup($centre),
        };
    }

    /** @return array{columns: list<string>, rows: list<list<string>>} */
    private function setup(Centre $centre): array
    {
        $yes = fn (bool $is): string => $is ? 'Yes' : 'No';
        $bills = BillSettings::current();
        $booking = BookingSettings::current();
        $rows = [
            ['Package', $this->roles->packageTitle($centre->package)], ['Open modules', implode(', ', array_map(fn (string $m): string => $this->roles->module($m)['title'] ?? $m, $this->modules->of($centre))) ?: 'Only the base'],
            ['Address on bills', $yes($bills->address !== null)], ['Bank details on bills', $yes($bills->bank_details !== null)], ['Registered for VAT', $yes(VatSettings::current()->registered)], ['Patients can book online', $yes($booking->open)],
        ];

        // Which service, and if the last test worked. Never a key.
        foreach (CentreConnection::query()->orderBy('kind')->get() as $c) {
            $rows[] = ["Connection {$c->kind}", $c->service.', '.($c->active ? 'on' : 'off').', '.match ($c->test_ok) {
                true => 'last test worked', false => 'last test failed', default => 'never tested'
            }];
        }

        return ['columns' => ['What', 'Now'], 'rows' => $rows];
    }

    /** @return array{columns: list<string>, rows: list<list<string>>} */
    private function team(): array
    {
        return ['columns' => ['Name', 'Roles', 'State'], 'rows' => array_values(StaffMember::query()->oldest()->orderBy('id')->get()->map(fn (StaffMember $m): array => [
            $m->name, implode(', ', array_map($this->roles->title(...), $m->roles)), match (true) {
                $m->status === 'active' => 'Works here', $m->status === 'stopped' => 'Stopped', $m->mayEnter() => 'Invited', default => 'Invitation has ended'
            },
        ])->all())];
    }

    /** @return array{columns: list<string>, rows: list<list<string>>} */
    private function prices(Centre $centre): array
    {
        $list = PriceList::load();
        $country = Country::of($centre->country);
        $today = $country->today()->toDateString();
        $price = fn (Service $s, Payer $payer): string => ($cents = $list->on($today, $s->id, $payer)) === null ? 'No price' : Money::text($cents, $country->sign);

        return ['columns' => ['Service', 'Cash', 'Medical aid', 'Minutes', 'Offered'], 'rows' => array_values(Service::query()->orderBy('name')->get()->map(fn (Service $s): array => [$s->name, $price($s, Payer::Cash), $price($s, Payer::MedicalAid), (string) $s->minutes, $s->offered ? 'Yes' : 'No'])->all())];
    }

    /** @return array{columns: list<string>, rows: list<list<string>>} */
    private function diary(): array
    {
        $names = StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [$m->id => $m->name]);
        $rows = [];

        foreach (WorkHours::query()->orderBy('weekday')->orderBy('starts')->get()->groupBy('staff_member_id') as $id => $hours) {
            foreach ($hours->groupBy('weekday') as $day => $parts) {
                $rows[] = [$names[$id] ?? '', self::DAYS[(int) $day], implode(', ', $parts->map(fn (WorkHours $h): string => substr($h->starts, 0, 5).' to '.substr($h->ends, 0, 5))->all())];
            }
        }

        foreach (Room::query()->where('active', true)->orderBy('name')->get() as $room) {
            $rows[] = [$room->name, 'Room', 'In use'];
        }

        return ['columns' => ['Who', 'Day', 'Hours'], 'rows' => $rows];
    }

    /** @return array{columns: list<string>, rows: list<list<string>>} Which kind of text, when, and why it failed. Not to whom, and not the words. */
    private function messages(): array
    {
        return ['columns' => ['When', 'Kind', 'By', 'State', 'Why'], 'rows' => array_values(CentreMessage::query()->latest()->latest('id')->limit(50)->get()->map(fn (CentreMessage $m): array => [
            $m->created_at->copy()->setTimezone(self::ZONE)->format('j M, H:i'), $this->templates->get($m->template)['title'], $m->way === null ? '' : (MessageReport::WAYS[$m->way] ?? $m->way), $m->state, $m->reason ?? '',
        ])->all())];
    }
}
