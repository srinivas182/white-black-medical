<?php

declare(strict_types=1);

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Diary\DaysAway;
use App\Diary\Visit;
use App\Http\Controllers\Centre\WardsController;
use App\Identity\Phone;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Prices\PriceBook;
use App\Prices\Service;
use App\Queue\QueueBook;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\Stay;
use App\Wards\Ward;
use App\Wards\WardDuty;
use App\Wards\WardShift;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const WARDS_OWNER = '0821770001';
const WARDS_MANAGER = '0821770002';
const WARDS_NURSE = '0821770003';
const WARDS_PORTER = '0821770004';
const WARDS_DESK = '0821770005';

beforeEach(function (): void {
    // A Monday morning.
    $this->travelTo(new DateTimeImmutable('2027-09-06 09:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', WARDS_OWNER, 'hospital');
    Update::query()->updateOrCreate(['key' => 'wards'], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    $this->in = fn (Closure $work): mixed => app(CentreContext::class)->run($this->centre->id, $work);
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();
        $owner->update(['roles' => ['centre-owner', 'doctor-and-solo-gp']]);

        foreach ([[WARDS_MANAGER, 'Zodwa', ['bed-manager', 'ward-manager']], [WARDS_NURSE, 'Grace', ['ward-nurse']], [WARDS_PORTER, 'Pam', ['porter-cleaning-and-kitchen']], [WARDS_DESK, 'Busi', ['receptionist']]] as [$phone, $name, $roles]) {
            app(Team::class)->invite(Phone::from($phone), $name, $roles, $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        app(PriceBook::class)->addStarter($owner);
    });
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/beds');
    $this->props = fn (string $phone, string $path): array => ($this->as)($phone)->get($path)->assertOk()->viewData('page')['props'];
    ($this->as)(WARDS_MANAGER)->post('/centre/beds/wards', ['name' => 'Ward A', 'kind' => 'Adults', 'active' => true])->assertSessionHas('message.kind', 'done');
    $this->ward = ($this->in)(fn (): string => Ward::query()->sole()->id);
    ($this->as)(WARDS_MANAGER)->post("/centre/beds/wards/{$this->ward}/beds", ['beds' => '1-3'])->assertSessionHas('message.title', '3 beds are there');
    $this->bed = fn (string $name): string => ($this->in)(fn (): string => Bed::query()->where(['name' => $name, 'active' => true])->sole()->id);
    $this->nr = 0;
    $this->visit = function (string $first, string $state = 'inside'): string {
        $this->nr++;

        return ($this->in)(function () use ($first, $state): string {
            $owner = StaffMember::query()->oldest()->orderBy('id')->firstOrFail();
            $patient = app(PatientBook::class)->register(new PatientDetails($first, 'Khumalo', sprintf('%d-0%d-11', 1960 + 5 * $this->nr, $this->nr), 'male', 'none', null, null, 'cash', null), [], 40, $owner);
            $came = in_array($state, ['booked', 'missed'], true) ? null : now()->subMinutes(20);

            return Visit::create(['patient_id' => $patient->id, 'staff_member_id' => $owner->id, 'service_id' => Service::query()->where('name', 'Doctor visit')->sole()->id, 'starts_at' => now()->addMinutes(15 * $this->nr), 'ends_at' => now()->addMinutes(15 * $this->nr + 15), 'state' => $state, 'arrived_at' => $came, 'inside_at' => $state === 'inside' ? $came : null, 'key' => (string) str()->uuid(), 'booked_by' => $owner->id])->id;
        });
    };
    $this->ask = fn (string $visit, array $more = [], string $by = WARDS_OWNER) => ($this->as)($by)->post('/centre/beds/ask', ['visit' => $visit, 'why' => 'Has to be watched', 'key' => (string) str()->uuid(), ...$more]);
    $this->stay = fn (string $first): string => tap(($this->visit)($first), fn (string $v) => ($this->ask)($v)->assertSessionHas('message.kind', 'done')) === '' ? '' : ($this->in)(fn (): string => Stay::query()->orderByDesc('number')->firstOrFail()->id);
    $this->give = fn (string $stay, string $bed, string $why = '', string $by = WARDS_MANAGER) => ($this->as)($by)->post("/centre/stays/{$stay}/bed", ['bed' => ($this->bed)($bed), 'why' => $why]);
    $this->board = fn (string $by = WARDS_MANAGER, string $more = ''): array => ($this->props)($by, "/centre/beds{$more}")['board'];
    $this->states = fn (): array => array_column(($this->board)()['wards'][0]['beds'], 'state', 'name');
});

it('is only for hospitals, and gone when it is off', function (): void {
    expect(($this->props)(WARDS_MANAGER, '/centre')['beds'])->toBe(0);
    ($this->in)(fn () => Centre::query()->whereKey($this->centre->id)->update(['package' => 'centre']));
    ($this->as)(WARDS_OWNER)->get('/centre/beds')->assertNotFound();
    expect(($this->props)(WARDS_OWNER, '/centre')['beds'])->toBeNull()->and(($this->props)(WARDS_OWNER, '/centre')['new'])->not->toContain('wards');
    ($this->in)(fn () => Centre::query()->whereKey($this->centre->id)->update(['package' => 'hospital']));
    Update::query()->where('key', 'wards')->delete();

    foreach (['/centre/beds', '/centre/beds/ask', '/centre/beds/setup', '/centre/beds/plan'] as $path) {
        ($this->as)(WARDS_OWNER)->get($path)->assertNotFound();
    }
});

it('reads names of beds as people type them', function (): void {
    expect(WardsController::names('1-4, 7a ; B', 60))->toBe(['1', '2', '3', '4', '7a', 'B'])->and(WardsController::names('A, a, A', 60))->toBe(['A'])->and(WardsController::names('10-2', 60))->toBe([])->and(WardsController::names('1-500', 60))->toBe([])->and(WardsController::names(str_repeat('x', 21), 60))->toBe([])->and(WardsController::names(' , ', 60))->toBe([]);
    ($this->as)(WARDS_MANAGER)->post("/centre/beds/wards/{$this->ward}/beds", ['beds' => '3, 4'])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(WARDS_MANAGER)->post("/centre/beds/wards/{$this->ward}/beds", ['beds' => '4-61'])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(WARDS_MANAGER)->post('/centre/beds/wards', ['name' => 'ward a', 'active' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(WARDS_NURSE)->post('/centre/beds/wards', ['name' => 'Mine', 'active' => true])->assertForbidden();
});

it('turns a visit into a stay, and the visit is over', function (): void {
    $visit = ($this->visit)('Sipho');
    expect(array_column(($this->props)(WARDS_OWNER, '/centre/beds/ask')['page']['people'], 'name'))->toBe(['Sipho Khumalo']);
    ($this->ask)($visit, ['why' => ''])->assertSessionHasErrors('why');
    ($this->ask)($visit, by: WARDS_MANAGER)->assertForbidden();
    $key = (string) str()->uuid();
    ($this->ask)($visit, ['key' => $key, 'ward' => $this->ward]);
    // Tapped twice.
    ($this->ask)($visit, ['key' => $key]);
    ($this->ask)($visit)->assertSessionHas('message.kind', 'stopped');
    $stay = ($this->in)(fn (): Stay => Stay::query()->sole());
    expect(DB::table('stays')->value('why') ?? '')->not->toContain('watched')->and(($this->props)(WARDS_MANAGER, '/centre')['beds'])->toBe(1);
    ($this->give)($stay->id, '1', by: WARDS_NURSE)->assertForbidden();
    ($this->give)($stay->id, '1')->assertSessionHas('message.title', 'Ward A, bed 1')->assertSessionHas('message.text', 'The visit has become a stay.');
    expect(($this->states)())->toBe(['1' => 'taken', '2' => 'open', '3' => 'open'])->and(($this->in)(fn () => Visit::query()->sole()->state->value))->toBe('done')->and(($this->props)(WARDS_OWNER, '/centre/beds/ask')['page']['people'])->toBe([]);
});

it('takes somebody out of the queue who gets a bed', function (): void {
    $visit = ($this->visit)('Sipho', 'arrived');
    ($this->in)(function () use ($visit): void {
        app(QueueBook::class)->give(Visit::query()->findOrFail($visit), Country::of($this->centre->country), false, false);
    });
    ($this->ask)($visit);
    ($this->give)(($this->in)(fn (): string => Stay::query()->sole()->id), '2');
    expect(($this->in)(fn () => Visit::query()->sole()->state->value))->toBe('done')->and(($this->in)(fn (): int => app(QueueBook::class)->waiting(Country::of($this->centre->country))->count()))->toBe(0);
});

it('asks only for people who are here', function (): void {
    foreach (['booked', 'missed'] as $state) {
        ($this->ask)(($this->visit)('Nobody', $state))->assertSessionHas('message.kind', 'stopped');
    }

    $old = ($this->visit)('Yesterday');
    ($this->in)(fn () => Visit::query()->whereKey($old)->update(['arrived_at' => now()->subDays(2)]));
    ($this->ask)($old)->assertSessionHas('message.kind', 'stopped');
    expect(($this->in)(fn (): int => Stay::query()->count()))->toBe(0);
});

it('never puts two people into one bed, and nobody into two', function (): void {
    [$a, $b] = [($this->stay)('Sipho'), ($this->stay)('Lerato')];
    ($this->give)($a, '1');
    ($this->give)($b, '1')->assertSessionHas('message.kind', 'stopped');
    ($this->give)($b, '2')->assertSessionHas('message.kind', 'done');
    // Also when a program forgets to ask: the database says no.
    $row = fn (string $stay, string $bed): array => ($this->in)(fn (): array => ['stay_id' => $stay, 'patient_id' => Stay::query()->findOrFail($stay)->patient_id, 'bed_id' => $bed, 'from_at' => now()->addMinute(), 'given_by' => StaffMember::query()->firstOrFail()->id]);
    [$one, $three] = [$row($b, ($this->bed)('1')), $row($a, ($this->bed)('3'))];
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => BedTime::create($one))))->toThrow(QueryException::class, 'one_person_per_bed')
        ->and(fn () => ($this->in)(fn () => DB::transaction(fn () => BedTime::create($three))))->toThrow(QueryException::class, 'one_bed_per_person')
        ->and(fn () => ($this->in)(fn () => DB::transaction(fn () => DB::table('bed_times')->delete())))->toThrow(QueryException::class);
});

it('moves somebody with a reason, and the old bed has to be cleaned', function (): void {
    $stay = ($this->stay)('Sipho');
    ($this->give)($stay, '1');
    $this->travel(3)->hours();
    ($this->give)($stay, '2')->assertSessionHas('message.kind', 'stopped');
    ($this->give)($stay, '1', 'Same')->assertSessionHas('message.kind', 'stopped');
    ($this->give)($stay, '2', 'Nearer to the desk')->assertSessionHas('message.kind', 'done');
    expect(($this->states)())->toBe(['1' => 'cleaning', '2' => 'taken', '3' => 'open'])->and(($this->props)(WARDS_PORTER, '/centre')['beds'])->toBe(1);
    ($this->give)(($this->stay)('Lerato'), '1')->assertSessionHas('message.kind', 'stopped');
    ($this->as)(WARDS_PORTER)->post('/centre/beds/'.($this->bed)('2').'/state', ['state' => 'open'])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(WARDS_PORTER)->post('/centre/beds/'.($this->bed)('1').'/state', ['state' => 'open'])->assertSessionHas('message.kind', 'done');
    ($this->as)(WARDS_PORTER)->post('/centre/beds/'.($this->bed)('3').'/state', ['state' => 'repair'])->assertSessionHasErrors('why');
    ($this->as)(WARDS_PORTER)->post('/centre/beds/'.($this->bed)('3').'/state', ['state' => 'repair', 'why' => 'Wheel'])->assertSessionHas('message.kind', 'done');
    expect(($this->states)())->toBe(['1' => 'open', '2' => 'taken', '3' => 'repair']);
    $lines = ($this->props)(WARDS_NURSE, "/centre/stays/{$stay}")['stay']['lines'];
    expect(array_column($lines, 'what'))->toBe(['Asked for a bed', 'Came into Ward A, bed 1', 'Moved to Ward A, bed 2'])->and($lines[2])->toMatchArray(['by' => 'Zodwa', 'words' => 'Nearer to the desk', 'at' => '2027-09-06 12:00']);
});

it('ends a stay, and asks for words when nobody has said that the patient may go', function (): void {
    $stay = ($this->stay)('Sipho');
    $end = fn (array $what, string $by = WARDS_NURSE) => ($this->as)($by)->post("/centre/stays/{$stay}/end", $what);
    $end(['way' => 'home'])->assertSessionHas('message.kind', 'stopped');
    ($this->give)($stay, '1');
    $end(['way' => 'nowhere'])->assertSessionHasErrors('way');
    $end(['way' => 'home'], WARDS_OWNER)->assertForbidden();
    $end(['way' => 'home'])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(WARDS_NURSE)->post("/centre/stays/{$stay}/ready", ['yes' => true])->assertForbidden();
    ($this->as)(WARDS_OWNER)->post("/centre/stays/{$stay}/ready", ['yes' => true])->assertSessionHas('message.kind', 'done');
    expect(($this->board)()['wards'][0]['beds'][0]['stay']['ready'])->toBeTrue();
    $end(['way' => 'home'])->assertSessionHas('message.kind', 'done');
    $end(['way' => 'home'])->assertSessionHas('message.kind', 'stopped');
    expect(($this->states)()['1'])->toBe('cleaning')->and(($this->props)(WARDS_NURSE, "/centre/stays/{$stay}")['stay'])->toMatchArray(['state' => 'gone', 'place' => null]);
    // The same person can come back later, with a new visit.
    $other = ($this->stay)('Lerato');
    ($this->give)($other, '2');
    ($this->as)(WARDS_NURSE)->post("/centre/stays/{$other}/end", ['way' => 'left', 'words' => 'Wanted to go home'])->assertSessionHas('message.kind', 'done');
});

it('takes back a wish for a bed, and the visit can ask again', function (): void {
    $visit = ($this->visit)('Sipho');
    ($this->ask)($visit);
    $stay = ($this->in)(fn (): string => Stay::query()->sole()->id);
    ($this->as)(WARDS_OWNER)->post("/centre/stays/{$stay}/withdraw", ['why' => 'x'])->assertSessionHasErrors('why');
    ($this->as)(WARDS_OWNER)->post("/centre/stays/{$stay}/withdraw", ['why' => 'Feels better'])->assertSessionHas('message.kind', 'done');
    ($this->give)($stay, '1')->assertSessionHas('message.kind', 'stopped');
    ($this->ask)($visit)->assertSessionHas('message.kind', 'done');
});

it('hides names until somebody taps, and shows a porter only the bed', function (): void {
    $stay = ($this->stay)('Sipho');
    ($this->give)($stay, '1');
    ($this->stay)('Lerato');
    expect(json_encode(($this->board)()))->not->toContain('Khumalo')->and(($this->board)()['wards'][0]['beds'][0]['stay']['number'])->toBe(1);
    expect(json_encode(($this->board)(more: '?names=1')))->toContain('Sipho Khumalo')->toContain('Lerato Khumalo');
    $porter = ($this->board)(WARDS_PORTER, '?names=1');
    expect(json_encode($porter))->not->toContain('Khumalo')->and($porter['wards'][0]['beds'][0])->toMatchArray(['state' => 'taken', 'stay' => null])->and($porter['asked'])->toBe([]);
    ($this->as)(WARDS_PORTER)->get("/centre/stays/{$stay}")->assertForbidden();
    ($this->as)(WARDS_DESK)->get("/centre/stays/{$stay}")->assertForbidden();
    // A bed manager sees who, not why.
    ($this->in)(fn () => StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->name === 'Zodwa')->update(['roles' => ['bed-manager']]));
    expect(($this->props)(WARDS_MANAGER, "/centre/stays/{$stay}")['stay']['why'])->toBeNull()->and(($this->props)(WARDS_NURSE, "/centre/stays/{$stay}")['stay']['why'])->toBe('Has to be watched');
    expect(($this->in)(fn (): int => DB::table('activities')->where('action', 'stay.read')->count()))->toBe(2);
});

it('does not close a ward or take a bed away under somebody', function (): void {
    ($this->give)(($this->stay)('Sipho'), '1');
    $close = fn () => ($this->as)(WARDS_MANAGER)->post("/centre/beds/wards/{$this->ward}", ['name' => 'Ward A', 'active' => false]);
    $close()->assertSessionHas('message.kind', 'stopped');
    ($this->as)(WARDS_MANAGER)->post('/centre/beds/'.($this->bed)('1').'/out')->assertSessionHas('message.kind', 'stopped');
    ($this->as)(WARDS_MANAGER)->post('/centre/beds/'.($this->bed)('3').'/out')->assertSessionHas('message.kind', 'done');
    expect(($this->board)()['counts'])->toBe(['all' => 2, 'free' => 1, 'taken' => 1, 'cleaning' => 0, 'shut' => 0]);
    // The name is free again.
    ($this->as)(WARDS_MANAGER)->post("/centre/beds/wards/{$this->ward}/beds", ['beds' => '3'])->assertSessionHas('message.kind', 'done');
});

it('gives every hospital role what it needs and no more', function (): void {
    $may = fn (string $role): array => array_map(fn (Ability $a): string => $a->name, array_values(array_filter([Ability::SetUpWards, Ability::SeeBeds, Ability::SeeStays, Ability::ReadStays, Ability::AskStay, Ability::GiveBeds, Ability::EndStays, Ability::CleanBeds, Ability::PlanWards], fn (Ability $a): bool => $a->allowed([$role]))));
    expect($may('porter-cleaning-and-kitchen'))->toBe(['SeeBeds', 'CleanBeds'])->and($may('admissions-clerk'))->toBe(['SeeBeds', 'SeeStays', 'GiveBeds', 'EndStays'])->and($may('ward-doctor'))->toBe(['SeeBeds', 'SeeStays', 'ReadStays', 'AskStay'])
        ->and($may('receptionist'))->toBe(['SeeBeds'])->and($may('hospital-pharmacist'))->toBe(['SeeBeds'])->and($may('billing-and-claims'))->toBe([])->and($may('lab-technologist'))->toBe([]);

    foreach (roleBook()->roleKeysIn('hospital') as $role) {
        expect(Ability::SeeBeds->allowed([$role]))->toBeTrue($role);
    }
});

describe('who works', function (): void {
    beforeEach(function (): void {
        foreach ([['Day', '07:00', '19:00'], ['Night', '19:00', '07:00']] as [$name, $starts, $ends]) {
            ($this->as)(WARDS_MANAGER)->post('/centre/beds/shifts', ['name' => $name, 'starts' => $starts, 'ends' => $ends])->assertSessionHas('message.kind', 'done');
        }

        $this->shift = ($this->in)(fn (): array => WardShift::query()->pluck('id', 'name')->all());
        $this->who = ($this->in)(fn (): array => StaffMember::query()->get()->pluck('id', 'name')->all());
        $this->plan = fn (string $shift, string $day, string $who, bool $leads = false, string $by = WARDS_MANAGER) => ($this->as)($by)->post('/centre/beds/plan', ['ward' => $this->ward, 'shift' => $this->shift[$shift], 'day' => $day, 'person' => $this->who[$who], 'leads' => $leads]);
    });

    it('plans people, counts who is missing, and shows who is here now', function (): void {
        ($this->as)(WARDS_MANAGER)->post('/centre/beds/needs', ['ward' => $this->ward, 'shift' => $this->shift['Day'], 'many' => 2])->assertSessionHas('message.kind', 'done');
        ($this->plan)('Day', '2027-09-06', 'Grace', true)->assertSessionHas('message.kind', 'done')->assertSessionHas('message.text', 'The person sees it on this page.');
        ($this->plan)('Day', '2027-09-06', 'Zodwa', true)->assertSessionHas('message.kind', 'stopped');
        ($this->plan)('Day', '2027-09-06', 'Grace')->assertSessionHas('message.kind', 'stopped');
        ($this->plan)('Day', '2027-09-06', 'Pam', by: WARDS_NURSE)->assertForbidden();
        $plan = ($this->props)(WARDS_NURSE, '/centre/beds/plan')['plan'];
        // One today, two on each of the six other days.
        expect($plan['missing'])->toBe(13)->and($plan['days'][0]['shifts'][0])->toMatchArray(['need' => 2, 'missing' => 1])->and($plan['days'][0]['shifts'][1]['need'])->toBeNull()->and($plan['mine'][0]['from'])->toBe('2027-09-06 07:00')->and($plan['team'])->toBe([]);
        expect(($this->board)()['wards'][0]['onDuty'])->toBe([['name' => 'Grace', 'leads' => true]]);
        $this->travelTo(new DateTimeImmutable('2027-09-06 19:01', new DateTimeZone('Africa/Johannesburg')));
        expect(($this->board)()['wards'][0]['onDuty'])->toBe([]);
    });

    it('goes over midnight, and says how much rest is left without judging', function (): void {
        ($this->plan)('Night', '2027-09-06', 'Grace')->assertSessionHas('message.kind', 'done');
        ($this->plan)('Day', '2027-09-07', 'Grace')->assertSessionHas('message.text', 'Please look: It begins right after the last shift.');
        ($this->plan)('Night', '2027-09-08', 'Grace')->assertSessionHas('message.text', 'The person sees it on this page.');
        $this->travelTo(new DateTimeImmutable('2027-09-07 03:00', new DateTimeZone('Africa/Johannesburg')));
        expect(($this->board)()['wards'][0]['onDuty'])->toBe([['name' => 'Grace', 'leads' => false]]);
    });

    it('knows days off and visits, joined with what is there', function (): void {
        ($this->in)(fn () => DaysAway::create(['staff_member_id' => $this->who['Grace'], 'first_day' => '2027-09-08', 'last_day' => '2027-09-09']));
        // The night before ends on the first free day.
        ($this->plan)('Night', '2027-09-07', 'Grace')->assertSessionHas('message.kind', 'stopped');
        ($this->plan)('Day', '2027-09-07', 'Grace')->assertSessionHas('message.kind', 'done');
        ($this->visit)('Sipho', 'booked');
        ($this->plan)('Day', '2027-09-06', 'Owner of Hillside')->assertSessionHas('message.text', 'Please look: 1 visit stands in the diary at that time.');
        // A day off that came after the plan counts as missing.
        ($this->as)(WARDS_MANAGER)->post('/centre/beds/needs', ['ward' => $this->ward, 'shift' => $this->shift['Day'], 'many' => 1]);
        ($this->in)(fn () => DaysAway::create(['staff_member_id' => $this->who['Grace'], 'first_day' => '2027-09-07', 'last_day' => '2027-09-07']));
        expect(($this->props)(WARDS_MANAGER, '/centre/beds/plan')['plan']['days'][1]['shifts'][0])->toMatchArray(['missing' => 1])->and(($this->props)(WARDS_MANAGER, '/centre/beds/plan')['plan']['days'][1]['shifts'][0]['people'][0]['away'])->toBeTrue();
    });

    it('takes people out, but not out of the past', function (): void {
        ($this->plan)('Day', '2027-09-05', 'Grace')->assertSessionHas('message.kind', 'stopped');
        ($this->plan)('Day', '2028-09-05', 'Grace')->assertSessionHas('message.kind', 'stopped');
        ($this->plan)('Day', '2027-09-06', 'Grace');
        $duty = ($this->in)(fn (): string => WardDuty::query()->sole()->id);
        ($this->as)(WARDS_MANAGER)->post("/centre/beds/shifts/{$this->shift['Day']}/off")->assertSessionHas('message.kind', 'stopped');
        ($this->as)(WARDS_MANAGER)->post("/centre/beds/plan/{$duty}/off")->assertSessionHas('message.kind', 'done');
        ($this->as)(WARDS_MANAGER)->post("/centre/beds/plan/{$duty}/off")->assertSessionHas('message.kind', 'stopped');
        ($this->plan)('Day', '2027-09-06', 'Grace')->assertSessionHas('message.kind', 'done');
        $duty = ($this->in)(fn (): string => WardDuty::query()->whereNull('off_at')->sole()->id);
        $this->travel(1)->days();
        ($this->as)(WARDS_MANAGER)->post("/centre/beds/plan/{$duty}/off")->assertSessionHas('message.kind', 'stopped');
        ($this->as)(WARDS_MANAGER)->post("/centre/beds/shifts/{$this->shift['Day']}/off")->assertSessionHas('message.kind', 'done');
    });
});

it('has a small hospital for a demo', function (): void {
    $this->travelBack();
    config(['platform.demo' => true]);
    $this->artisan('demo:centre', ['phone' => '0821770099', 'name' => 'Demo hospital', '--beds' => '0821770098'])->assertSuccessful();
    $centre = Centre::query()->where('name', 'Demo hospital')->sole();
    $board = at($this, '0821770098', $centre)->get('/centre/beds')->assertOk()->viewData('page')['props']['board'];
    expect($board['counts'])->toMatchArray(['all' => 18, 'taken' => 7, 'cleaning' => 2, 'shut' => 1])->and($board['asked'])->toHaveCount(1)->and(array_sum($board['days']['came']))->toBeGreaterThan(10);
    at($this, '0821770098', $centre)->get('/centre/beds/plan')->assertOk();
});
