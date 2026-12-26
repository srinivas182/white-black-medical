<?php

declare(strict_types=1);

use App\Activity\Activity;
use App\Bills\Bill;
use App\Bills\Payment;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Desk\DeskTap;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Diary\Waiting;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Prices\Payer;
use App\Prices\PriceBook;
use App\Prices\Service;
use App\Queue\Place;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

const DESK_OWNER = '0821281001';
const DESK_ONE = '0821281002';
const DESK_TWO = '0821281003';
const DESK_DOCTOR = '0821281004';

beforeEach(function (): void {
    // Monday 3 May 2027, 12:00. The internet was gone from ten o'clock.
    $this->travelTo(new DateTimeImmutable('2027-05-03 12:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Sunrise', DESK_OWNER);
    $this->turn = function (string $state = 'done'): void {
        Update::query()->updateOrCreate(['key' => 'desk-offline'], ['state' => $state, 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        app()->forgetScopedInstances();
    };
    ($this->turn)();
    $this->in = function (Closure $work, ?Centre $c = null): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run(($c ?? $this->centre)->id, $work);
    };
    $this->ids = ($this->in)(function (): array {
        $owner = StaffMember::query()->sole();

        foreach ([DESK_ONE => ['Busi Nkosi', 'receptionist'], DESK_TWO => ['Zanele Dube', 'receptionist'], DESK_DOCTOR => ['Dr Anele Mokoena', 'doctor-and-solo-gp']] as $phone => [$name, $role]) {
            app(Team::class)->invite(Phone::from((string) $phone), $name, [$role], $owner);
        }

        StaffMember::query()->where('status', 'invited')->update(['status' => 'active']);
        $this->visit = Service::create(['name' => 'Doctor visit', 'kind' => 'visit', 'minutes' => 15, 'vat_kind' => 'standard'])->id;
        app(PriceBook::class)->set(Service::query()->sole(), Payer::Cash, 52_000, '2027-05-03', null, Country::of('ZA'), $owner);

        return StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [$m->name => $m->id])->all();
    });
    $this->me = $this->ids['Busi Nkosi'];
    $this->doctor = $this->ids['Dr Anele Mokoena'];
    at($this, DESK_ONE, $this->centre)->post('/centre/patients', ['first_name' => 'Sipho', 'last_name' => 'Khumalo', 'birth_date' => '1975-03-30', 'sex' => 'male', 'id_kind' => 'none', 'payer' => 'cash']);
    $this->sipho = ($this->in)(fn (): string => Patient::query()->sole()->id);
    $this->book = fn (string $time, string $state = 'booked', string $day = '2027-05-03'): string => ($this->in)(function () use ($time, $state, $day): string {
        $at = (new DateTimeImmutable("{$day} {$time}", new DateTimeZone('Africa/Johannesburg')))->setTimezone(new DateTimeZone('UTC'));

        return Visit::create(['patient_id' => $this->sipho, 'staff_member_id' => $this->doctor, 'service_id' => $this->visit, 'starts_at' => $at, 'ends_at' => $at->modify('+15 minutes'), 'state' => $state, 'key' => (string) Str::uuid(), 'booked_by' => $this->me])->id;
    });
    $this->who = fn (array $more = []): array => [...['first' => 'Nomsa', 'last' => 'Dlamini', 'birth' => '1984-06-09', 'sex' => 'female'], ...$more];
    /** @param  array<string, mixed>  $said */
    $this->tap = fn (string $kind, array $said = [], string $time = '10:30', string $who = DESK_ONE): TestResponse => at($this, $who, $this->centre)->postJson('/centre/desk/taps', ['person_id' => $who === DESK_ONE ? $this->me : $this->ids['Zanele Dube'], 'key' => (string) Str::uuid(), 'kind' => $kind, 'at' => "2027-05-03T{$time}:00+02:00", ...$said]);
    $this->clock = fn (?CarbonInterface $c): ?string => $c?->copy()->setTimezone('Africa/Johannesburg')->format('H:i');
    $this->find = fn (string $id): Visit => ($this->in)(fn (): Visit => Visit::query()->findOrFail($id));
    $this->cash = fn (array $more = []): array => [...['lines' => [['service' => $this->visit, 'quantity' => 1]], 'expected' => 52_000, 'paper' => 'KX-0503-4'], ...$more];
});

it('gives the list of today with as little as possible, and only to the desk', function (): void {
    ($this->book)('10:00');
    ($this->book)('09:00', 'booked', '2027-05-04');
    $pack = at($this, DESK_ONE, $this->centre)->getJson('/centre/desk/pack')->assertOk();
    expect($pack->headers->get('Cache-Control'))->toContain('no-store')->and($pack->json('visits'))->toHaveCount(1)->and($pack->json('visits.0'))->toMatchArray(['patient' => 'Sipho Khumalo', 'at' => '10:00', 'state' => 'booked', 'number' => null])
        ->and($pack->json('services.0.prices'))->toBe(['' => 52_000])->and($pack->json('until'))->toBe('2027-05-03T21:59:59Z')
        // Nothing else about a person.
        ->and(array_keys($pack->json('visits.0')))->toBe(['id', 'patient', 'file', 'at', 'person', 'personId', 'service', 'serviceId', 'state', 'number', 'walkIn', 'online', 'came', 'urgency', 'billed'])->and($pack->getContent())->not->toContain('1975');

    at($this, DESK_DOCTOR, $this->centre)->getJson('/centre/desk/pack')->assertForbidden();
    ($this->turn)('off');
    at($this, DESK_ONE, $this->centre)->getJson('/centre/desk/pack')->assertNotFound();
    at($this, DESK_ONE, $this->centre)->get('/centre/desk')->assertNotFound();
});

it('takes what waits also when the update is off again', function (): void {
    ($this->turn)('off');
    ($this->tap)('walkin', ['who' => ($this->who)(), 'service' => $this->visit])->assertOk()->assertJson(['state' => 'done']);
});

it('writes an arrival down with its real time, and only once', function (): void {
    $visit = ($this->book)('10:20');
    $key = (string) Str::uuid();

    foreach ([1, 2, 3] as $try) {
        ($this->tap)('arrive', ['on' => $visit, 'key' => $key])->assertOk()->assertJson(['state' => 'done', 'visit' => $visit]);
    }

    expect(($this->clock)(($this->find)($visit)->arrived_at))->toBe('10:30')->and(($this->in)(fn (): array => [Place::query()->count(), DeskTap::query()->count(), Activity::query()->where('action', 'desk.sent')->count()]))->toBe([1, 1, 1]);
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => DB::statement("update desk_taps set state = 'x'"))))->toThrow(QueryException::class);
});

it('goes on when another desk was faster', function (): void {
    $visit = ($this->book)('10:20');
    at($this, DESK_TWO, $this->centre)->post("/centre/visits/{$visit}/step", ['to' => 'arrived']);
    at($this, DESK_TWO, $this->centre)->post("/centre/visits/{$visit}/step", ['to' => 'inside']);
    ($this->tap)('arrive', ['on' => $visit])->assertJson(['state' => 'done', 'text' => 'Sipho Khumalo: was written down already']);
    ($this->tap)('done', ['on' => $visit], '11:00')->assertJson(['state' => 'done']);
    expect(($this->find)($visit)->state)->toBe(VisitState::Done)->and(($this->in)(fn (): int => Place::query()->count()))->toBe(1);
});

it('asks a person when the visit was cancelled meanwhile', function (): void {
    $visit = ($this->book)('10:20', 'cancelled');
    ($this->tap)('arrive', ['on' => $visit])->assertOk()->assertJson(['state' => 'stopped']);
    expect(($this->in)(fn (): int => DeskTap::query()->count()))->toBe(0);
});

it('brings somebody without appointment through the whole day', function (): void {
    $key = (string) Str::uuid();
    $visit = ($this->tap)('walkin', ['key' => $key, 'who' => ($this->who)(['phone' => '082 555 0101']), 'service' => $this->visit, 'urgency' => 'soon', 'because' => 'High fever'])->assertJson(['state' => 'done'])->json('visit');
    // The next taps know only the key of the first.
    ($this->tap)('inside', ['on' => $key], '10:50');
    ($this->tap)('done', ['on' => $key], '11:05');
    ($this->tap)('cash', ($this->cash)(['on' => $key]), '11:10')->assertJson(['state' => 'done']);
    $found = ($this->find)($visit);
    expect($found->state)->toBe(VisitState::Done)->and(array_map($this->clock, [$found->arrived_at, $found->inside_at, $found->done_at]))->toBe(['10:30', '10:50', '11:05'])
        ->and(($this->in)(fn (): array => [Patient::query()->count(), Patient::query()->orderByDesc('file_number')->firstOrFail()->phone, Place::query()->sole()->urgent_because, Bill::query()->sole()->open(), Payment::query()->sole()->amount_cents, $found->refresh()->bill_id === Bill::query()->sole()->id]))->toBe([2, '+27825550101', 'High fever', 0, 52_000, true]);
});

it('never makes a second file without asking', function (): void {
    $key = (string) Str::uuid();
    $said = ['key' => $key, 'who' => ($this->who)(['first' => 'Sifo', 'last' => 'Khumalo', 'birth' => '1975-03-30', 'sex' => 'male']), 'service' => $this->visit];
    ($this->tap)('walkin', $said)->assertJson(['state' => 'doubles'])->assertJsonPath('list.0.id', $this->sipho);
    expect(($this->in)(fn (): int => Visit::query()->count()))->toBe(0);
    ($this->tap)('walkin', [...$said, 'same' => $this->sipho])->assertJson(['state' => 'done']);
    expect(($this->in)(fn (): array => [Patient::query()->count(), Visit::query()->sole()->patient_id]))->toBe([1, $this->sipho]);

    // Somebody else with almost the same name.
    ($this->tap)('walkin', [...$said, 'key' => (string) Str::uuid(), 'not_same' => [$this->sipho]])->assertJson(['state' => 'done']);
    expect(($this->in)(fn (): int => Patient::query()->count()))->toBe(2);
});

it('knows a file number only together with the birth date', function (): void {
    ($this->tap)('walkin', ['who' => ($this->who)(['first' => 'S', 'last' => 'K', 'birth' => '1975-03-30', 'file' => 1]), 'service' => $this->visit])->assertJson(['state' => 'done']);
    ($this->tap)('walkin', ['who' => ($this->who)(['file' => 1]), 'service' => $this->visit])->assertJson(['state' => 'doubles'])->assertJsonPath('list.0.why', 'This file number, but another birth date');
    expect(($this->in)(fn (): int => Patient::query()->count()))->toBe(1);
});

it('uses the appointment of today, and nobody waits twice', function (): void {
    $visit = ($this->book)('10:20');
    $who = ['who' => ($this->who)(['birth' => '1975-03-30', 'file' => 1]), 'service' => $this->visit];
    ($this->tap)('walkin', $who)->assertJson(['state' => 'done', 'visit' => $visit]);
    // Two desks wrote down the same person.
    ($this->tap)('walkin', $who, '10:31', DESK_TWO)->assertJson(['state' => 'done', 'visit' => $visit]);
    expect(($this->in)(fn (): array => [Visit::query()->count(), Place::query()->count()]))->toBe([1, 1]);
});

it('does not touch the cash when it does not fit', function (): void {
    $visit = ($this->book)('10:20', 'arrived');
    ($this->tap)('cash', ($this->cash)(['on' => $visit, 'expected' => 50_000]))->assertJson(['state' => 'stopped']);
    expect(($this->in)(fn (): int => Bill::query()->count()))->toBe(0);
    ($this->tap)('cash', ($this->cash)(['on' => $visit, 'doctor' => $this->doctor]))->assertJson(['state' => 'done']);
    // The same cash with another key: a person has to look.
    expect(($this->tap)('cash', ($this->cash)(['on' => $visit]))->assertJson(['state' => 'stopped'])->json('text'))->toContain('There is a bill for this visit already');
    expect(($this->in)(fn (): int => Payment::query()->count()))->toBe(1);
});

it('puts a wish on the waiting list and promises nothing', function (): void {
    ($this->tap)('wish', ['who' => ($this->who)(['phone' => '0825550101']), 'service' => $this->visit, 'part' => 'morning', 'until' => '2027-05-17'])->assertJson(['state' => 'done']);
    expect(($this->in)(fn (): array => [Waiting::query()->sole()->part, Visit::query()->count()]))->toBe(['morning', 0]);
});

it('takes what came in on the next day, without a number for the new day', function (): void {
    $visit = ($this->book)('16:00');
    $this->travelTo(new DateTimeImmutable('2027-05-04 07:30', new DateTimeZone('Africa/Johannesburg')));
    ($this->tap)('arrive', ['on' => $visit], '16:02')->assertJson(['state' => 'done']);
    ($this->tap)('done', ['on' => $visit], '16:30')->assertJson(['state' => 'done']);
    ($this->tap)('walkin', ['who' => ($this->who)(), 'service' => $this->visit], '16:40')->assertJson(['state' => 'done']);
    expect(($this->find)($visit)->state)->toBe(VisitState::Done)->and(($this->clock)(($this->find)($visit)->done_at))->toBe('16:30')->and(($this->in)(fn (): int => Place::query()->count()))->toBe(0);
    $this->travelTo(new DateTimeImmutable('2027-05-10 07:30', new DateTimeZone('Africa/Johannesburg')));
    ($this->tap)('walkin', ['who' => ($this->who)(['first' => 'Late']), 'service' => $this->visit])->assertJson(['state' => 'stopped']);
});

it('does not believe a clock that is ahead', function (): void {
    $visit = ($this->book)('10:20');
    ($this->tap)('arrive', ['on' => $visit], '18:00');
    expect(($this->clock)(($this->find)($visit)->arrived_at))->toBe('12:00');
});

it('takes nothing from another person, another centre, or without the right', function (): void {
    $visit = ($this->book)('10:20');
    at($this, DESK_TWO, $this->centre)->postJson('/centre/desk/taps', ['person_id' => $this->me, 'key' => (string) Str::uuid(), 'kind' => 'arrive', 'at' => '2027-05-03T10:30:00+02:00', 'on' => $visit])->assertStatus(409);
    $next = openCentre('Moonlight', '0821281009');
    $boss = ($this->in)(fn (): string => StaffMember::query()->sole()->id, $next);
    at($this, '0821281009', $next)->postJson('/centre/desk/taps', ['person_id' => $boss, 'key' => (string) Str::uuid(), 'kind' => 'arrive', 'at' => '2027-05-03T10:30:00+02:00', 'on' => $visit])->assertNotFound();
    // The right was taken away while there was no internet.
    ($this->in)(fn () => StaffMember::query()->whereKey($this->me)->update(['roles' => ['nurse']]));
    ($this->tap)('arrive', ['on' => $visit])->assertForbidden();
    expect(($this->find)($visit)->state)->toBe(VisitState::Booked);
});

it('keeps in the list what was solved by hand', function (): void {
    $said = ['person_id' => $this->me, 'key' => (string) Str::uuid(), 'kind' => 'cash', 'at' => '2027-05-03T10:30:00+02:00', 'why' => 'Written on bill 12'];
    at($this, DESK_ONE, $this->centre)->postJson('/centre/desk/by-hand', [...$said, 'why' => ''])->assertStatus(422);
    at($this, DESK_ONE, $this->centre)->postJson('/centre/desk/by-hand', $said)->assertJson(['state' => 'done']);
    at($this, DESK_ONE, $this->centre)->postJson('/centre/desk/by-hand', $said)->assertJson(['state' => 'done']);
    $props = at($this, DESK_ONE, $this->centre)->get('/centre/desk')->assertOk()->viewData('page')['props'];
    expect($props['numbers'])->toMatchArray(['week' => 1, 'byHand' => 1, 'longest' => 90])->and($props['taps'][0])->toMatchArray(['words' => 'Written on bill 12', 'byHand' => true, 'by' => 'Busi Nkosi']);
});

it('has a page that holds nothing and needs nobody signed in', function (): void {
    $page = $this->get('/desk')->assertOk()->assertHeader('X-Desk', '1');
    expect($page->headers->getCookies())->toBe([]);
    $helper = (string) $this->get('/desk-helper.js')->assertOk()->assertHeader('Content-Type', 'text/javascript; charset=utf-8')->getContent();
    expect($helper)->toContain('const box = `bwm-desk-')->not->toContain('__FILES__')->not->toContain('/centre');
});

it('writes down when something was thrown away because the code was lost', function (): void {
    $said = ['person_id' => $this->me, 'key' => (string) Str::uuid(), 'kind' => 'lost', 'at' => '2027-05-03T10:30:00+02:00', 'why' => 'The code was lost'];
    at($this, DESK_ONE, $this->centre)->postJson('/centre/desk/by-hand', $said)->assertJson(['state' => 'done']);
    $props = at($this, DESK_ONE, $this->centre)->get('/centre/desk')->assertOk()->viewData('page')['props'];
    expect($props['taps'][0])->toMatchArray(['what' => 'Thrown away, the code was lost', 'byHand' => true]);
});
