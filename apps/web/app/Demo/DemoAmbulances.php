<?php

declare(strict_types=1);

namespace App\Demo;

use App\Ambulances\AmbulanceAsk;
use App\Ambulances\AmbulanceDesk;
use App\Ambulances\AmbulanceLink;
use App\Ambulances\AmbulancePerson;
use App\Ambulances\AmbulanceRoom;
use App\Ambulances\AmbulanceService;
use App\Ambulances\AmbulanceTeam;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Identity\Account;
use App\Identity\Phone;
use App\Updates\Update;
use App\Updates\Updates;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Two ambulance services, their teams, and trips of six weeks. Every service, person and place is made up. */
final readonly class DemoAmbulances
{
    public function __construct(private Updates $updates, private AmbulanceDesk $desk, private AmbulanceRoom $room) {}

    /**
     * @param  string  $room  Phone of the control room. Empty: made up
     * @param  string  $crew  Phone of a driver. Empty: made up
     */
    public function fill(Centre $centre, StaffMember $owner, string $room, string $crew): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => AmbulanceDesk::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $key = fn (): string => (string) str()->uuid();
        $service = function (string $name, string $person, string $phone, int $days) use ($centre, $owner, $key): AmbulancePerson {
            $of = $phone === '' ? Phone::madeUp() : Phone::from($phone);
            $this->desk->invite($name, $person, $of, now()->addDays($days)->toDateString(), $key(), $centre, $owner);
            $door = DB::table('ambulance_doors')->where(['for_centre_id' => $centre->id, 'account_id' => Account::forPhone($of)->id])->whereNull('service_id')->value('id');
            $made = $this->room->join((string) $door, null, $name, '010 555 01'.random_int(10, 99), Account::forPhone($of));

            return AmbulancePerson::query()->where(['service_id' => $made->id, 'role' => 'room'])->sole();
        };
        $fast = $service('Demo Rescue', 'Thandi Mokoena', $room, 210);
        $calm = $service('Example Ambulance', 'Pieter Louw', '', 400);
        $team = fn (AmbulancePerson $of, string $name, string $level, array $can, bool $on, ?float $lat = null, ?float $long = null, int $ago = 0): AmbulanceTeam => AmbulanceTeam::create(['service_id' => $of->service_id, 'name' => $name, 'level' => $level, 'can' => $can, 'on' => $on, 'lat' => $lat, 'long' => $long, 'spot_at' => $lat === null ? null : now()->subMinutes($ago)]);
        $one = $team($fast, 'Team 1', 'advanced', ['stretcher', 'oxygen', 'breathing', 'apart'], true, -26.2482, 27.9312, 3);
        $two = $team($fast, 'Team 2', 'advanced', ['stretcher', 'oxygen', 'breathing', 'incubator'], true, -26.1904, 28.0321, 12);
        $three = $team($fast, 'Team 3', 'intermediate', ['stretcher', 'oxygen', 'wheelchair'], true, -26.2310, 27.8950, 6);
        $team($fast, 'Bus 1', 'planned', ['wheelchair', 'stretcher'], false);
        $blue = $team($calm, 'Blue 7', 'advanced', ['stretcher', 'oxygen', 'breathing'], true);
        $this->room->invite(AmbulanceService::query()->findOrFail($fast->service_id), $crew === '' ? Phone::madeUp() : Phone::from($crew), 'Sipho Ndlovu', 'crew', $one->id);
        AmbulancePerson::query()->where(['service_id' => $fast->service_id, 'role' => 'crew'])->update(['state' => 'active']);

        $gate = ['name' => 'Main gate', 'address' => '12 Vilakazi Street, Soweto', 'lat' => -26.2385, 'long' => 27.9087];
        $back = ['name' => 'Emergency door', 'address' => 'Behind the house, Moema Street', 'lat' => -26.2389, 'long' => 27.9079];
        $this->desk->place($gate, $key(), $owner);
        $this->desk->place($back, $key(), $owner);
        $big = ['name' => 'Big Demo Hospital', 'address' => '100 Example Road, Johannesburg', 'lat' => -26.2610, 'long' => 27.9430];
        $home = ['name' => 'Orlando West', 'address' => '44 Sample Street', 'lat' => null, 'long' => null];
        $ask = function (string $name, ?string $born, string $words, array $from, array $to, string $level, array $can, ?Carbon $at = null) use ($centre, $owner, $key): AmbulanceAsk {
            /** @var array{name: string, address: string, lat: ?float, long: ?float} $from */
            /** @var array{name: string, address: string, lat: ?float, long: ?float} $to */
            /** @var list<string> $can */
            return $this->desk->ask(['who' => ['name' => $name, 'born' => $born], 'patient' => null, 'words' => $words, 'call' => ['name' => $owner->name, 'phone' => '010 555 0140'], 'from' => $from, 'to' => $to, 'level' => $level, 'can' => $can, 'at' => $at,
                'services' => array_values(AmbulanceLink::query()->where('state', 'on')->pluck('service_id')->map(strval(...))->all()), 'key' => $key()], $centre, $owner);
        };

        // Six weeks before.
        for ($i = 0; $i < 14; $i++) {
            $start = now()->subDays(41 - 3 * $i)->subMinutes(37 * $i);
            $a = $this->at($start, fn (): AmbulanceAsk => $ask(['Anna Fourie', 'Joseph Mabaso', 'Nomsa Tshabalala', 'Peter Naidoo'][$i % 4], '1958-04-30', 'Made-up example', $i % 3 ? $gate : $back, $i % 4 ? $big : $home, $i % 2 ? 'intermediate' : 'advanced', ['stretcher']));

            if ($i % 6 === 5) {
                $this->at($start->copy()->addMinutes(20), fn () => $this->desk->off($a->id, 'other', $owner, $centre));

                continue;
            }

            [$who, $car] = $i % 5 === 2 ? [$calm, $blue] : [$fast, $i % 2 ? $three : $two];
            $minutes = 3 + $i % 4;
            $this->at($start->copy()->addMinutes($minutes), fn () => $this->room->take($who, $a->id, $car->id, 15));

            foreach (['way' => 2, 'there' => 11 + $i % 7, 'left' => 12, 'arrived' => 17 + $i % 5] as $step => $more) {
                $minutes += $more;
                $this->at($start->copy()->addMinutes($minutes), fn () => $this->room->next($who, $a->id, $step));
            }

            $this->at($start->copy()->addMinutes($minutes + 6), fn () => $this->room->hand($who, $a->id, 'Sister Made Up', 'Nurse'));
        }

        // Now: one is on, one waits, one is for tomorrow.
        $on = $this->at(now()->subMinutes(19), fn (): AmbulanceAsk => $ask('Maria van Zyl', '1955-10-08', "Made-up example: chest pain since this morning.\nHas a drip in the left arm.", $gate, $big, 'intermediate', ['stretcher', 'oxygen']));
        $this->at(now()->subMinutes(16), fn () => $this->room->take($fast, $on->id, $three->id, 20));
        $this->at(now()->subMinutes(14), fn () => $this->room->next($fast, $on->id, 'way'));
        $this->at(now()->subMinutes(6), fn () => $this->desk->say($on->id, 'Please use the gate on the left, the right one is closed', $owner));
        $this->at(now()->subMinutes(4), fn (): AmbulanceAsk => $ask('Yusuf Ismail', '1971-06-21', 'Made-up example: needs a breathing machine on the way. Weighs about 90 kg.', $back, $big, 'advanced', ['stretcher', 'breathing']));
        $ask('Bongani Dlamini', '1949-02-14', 'Made-up example: goes home, cannot walk far.', $gate, $home, 'planned', ['wheelchair'], now()->addDay()->startOfHour());
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    private function at(Carbon $when, Closure $work): mixed
    {
        $before = Carbon::getTestNow();

        try {
            Carbon::setTestNow($when);

            return $work();
        } finally {
            Carbon::setTestNow($before);
        }
    }
}
