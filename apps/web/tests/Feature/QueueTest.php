<?php

declare(strict_types=1);

use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Diary\Room;
use App\Diary\Visit;
use App\Identity\Account;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Prices\Service;
use App\Queue\CheckInCode;
use App\Queue\Place;
use App\Queue\Screens;
use App\Tenancy\CentreContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

const LEADER = '0821111111';
const GREETER = '0836666666';
const GUEST = '0837777777';

function inQueue(Centre $centre, Closure $work): mixed
{
    app()->forgetScopedInstances();

    return app(CentreContext::class)->run($centre->id, $work);
}

beforeEach(function (): void {
    // A Tuesday, before the first visit. Sipho 09:00, Lerato 09:30, Johan 10:00, Ayesha 10:30, Nomsa 11:00, Kagiso 11:30.
    $this->travelTo(new DateTimeImmutable('2027-01-05 08:50', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('demo:centre', ['phone' => LEADER]);
    $this->centre = Centre::query()->sole();
    inQueue($this->centre, function (): void {
        Place::query()->delete();
        Visit::query()->update(['state' => 'booked', 'arrived_at' => null, 'inside_at' => null, 'done_at' => null]);
        app(Team::class)->invite(Phone::from(GREETER), 'Zodwa Sithole', ['receptionist'], StaffMember::query()->firstOrFail());
        $this->service = Service::query()->where('name', 'Doctor visit')->sole()->id;
        $this->patients = Patient::query()->orderBy('file_number')->pluck('id')->all();
        $this->visits = array_map(fn (string $id): string => Visit::query()->where('patient_id', $id)->oldest('starts_at')->firstOrFail()->id, $this->patients);
        $this->owner = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => count($m->roles) === 2)->id;
        $this->second = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->roles === ['doctor-and-solo-gp'])->id;
        [$this->one, $this->two] = Room::query()->orderBy('name')->pluck('id')->all();
    });
    $this->go = fn (string $method, string $path, array $data = [], string $phone = LEADER) => at($this, $phone, $this->centre)->from('/centre/queue')->{$method}("/centre{$path}", $data);
    $this->arrives = fn (int $i) => ($this->go)('post', "/visits/{$this->visits[$i]}/step", ['to' => 'arrived']);
    $this->page = fn (string $phone = LEADER): array => ($this->go)('get', '/queue', phone: $phone)->viewData('page')['props'];
    $this->order = fn (): array => array_column(($this->page)()['waiting'], 'number');
    $this->newcomer = function (array $change = []): string {
        ($this->go)('post', '/patients', ['first_name' => 'New'.Str::random(4), 'last_name' => 'Person', 'birth_date' => '19'.random_int(50, 99).'-0'.random_int(1, 9).'-1'.random_int(0, 9), 'sex' => 'male', 'id_kind' => 'none', 'payer' => 'cash']);
        $id = inQueue($this->centre, fn () => Patient::query()->orderByDesc('file_number')->firstOrFail()->id);
        ($this->go)('post', "/patients/{$id}/walk-in", ['key' => (string) Str::uuid(), 'service' => $this->service, 'urgency' => 'normal', ...$change])->assertSessionHas('message.kind', 'done');

        return $id;
    };
    $this->place = fn (int $number): string => inQueue($this->centre, fn () => Place::query()->where('number', $number)->sole()->id);
});

it('gives a number to who arrives, in the order of the booked times', function (): void {
    ($this->arrives)(2);
    ($this->arrives)(0);
    ($this->arrives)(1);
    expect(($this->order)())->toBe([2, 3, 1]);
    // Back a step and arrived again: the same number.
    ($this->go)('post', "/visits/{$this->visits[2]}/step", ['to' => 'booked']);
    expect(($this->order)())->toBe([2, 3]);
    ($this->arrives)(2);
    expect(($this->order)())->toBe([2, 3, 1]);
});

it('puts somebody without an appointment behind who was there first or booked earlier', function (): void {
    ($this->arrives)(3);
    ($this->newcomer)();
    ($this->arrives)(0);
    // Sipho is booked at 09:00, the newcomer came at 08:50, Ayesha is booked at 10:30.
    expect(($this->order)())->toBe([2, 3, 1]);
    expect(($this->page)()['numbers'])->toMatchArray(['waiting' => 3, 'walkIns' => 1, 'urgent' => 0]);
});

it('loses the booked time only after ten minutes', function (): void {
    $this->travelTo(new DateTimeImmutable('2027-01-05 09:05', new DateTimeZone('Africa/Johannesburg')));
    ($this->newcomer)();
    $this->travel(4)->minutes();
    ($this->arrives)(0);
    expect(($this->order)())->toBe([2, 1]);
    $this->travelTo(new DateTimeImmutable('2027-01-05 09:45', new DateTimeZone('Africa/Johannesburg')));
    ($this->newcomer)();
    ($this->arrives)(1);
    expect(($this->order)())->toBe([2, 1, 3, 4]);
});

it('lets urgent people go first, with a reason in the log', function (): void {
    ($this->arrives)(0);
    ($this->arrives)(1);
    ($this->newcomer)();
    $last = ($this->place)(3);
    ($this->go)('put', "/queue/{$last}/urgency", ['urgency' => 'now'])->assertSessionHasErrors('because');
    ($this->go)('put', "/queue/{$last}/urgency", ['urgency' => 'now', 'because' => 'Cannot breathe well'], GREETER)->assertSessionHas('message.kind', 'done');
    ($this->go)('put', '/queue/'.($this->place)(2).'/urgency', ['urgency' => 'soon', 'because' => 'High fever']);
    expect(($this->order)())->toBe([3, 2, 1]);
    $row = inQueue($this->centre, fn () => DB::table('queue_places')->where('number', 3)->sole());
    expect($row->urgent_because)->not->toContain('breathe');
    ($this->go)('get', '/activity')->assertInertia(fn (AssertableInertia $p) => $p->where('lines.1.action', 'queue.urgency')->where('lines.1.details.why', 'Cannot breathe well'));
});

it('calls into a free room, once', function (): void {
    ($this->arrives)(0);
    ($this->arrives)(1);
    [$a, $b] = [($this->place)(1), ($this->place)(2)];
    ($this->go)('post', "/queue/{$a}/call", ['room' => $this->one])->assertSessionMissing('message');
    ($this->go)('post', "/queue/{$a}/call", ['room' => $this->two])->assertSessionHas('message.text', 'Somebody else has called this person already.');
    ($this->go)('post', "/queue/{$b}/call", ['room' => $this->one])->assertSessionHas('message.text', 'Somebody is still in Room 1. Finish that visit first, or choose another room.');
    $page = ($this->page)();
    expect($page['rooms'][0]['who']['number'])->toBe(1)->and($page['rooms'][1]['who'])->toBeNull()->and($page['numbers']['seen'])->toBe(1);
    ($this->go)('post', "/visits/{$this->visits[0]}/step", ['to' => 'done']);
    ($this->go)('post', "/queue/{$b}/call", ['room' => $this->one])->assertSessionMissing('message');
});

it('keeps the number of somebody who was not there', function (): void {
    ($this->arrives)(0);
    ($this->arrives)(1);
    $a = ($this->place)(1);
    ($this->go)('post', "/queue/{$a}/not-there")->assertSessionHas('message.kind', 'stopped');
    ($this->go)('post', "/queue/{$a}/call", ['room' => $this->one]);
    $this->travel(45)->minutes();
    ($this->go)('post', "/queue/{$a}/again")->assertSessionHas('message.title', 'Called again');
    ($this->go)('post', "/queue/{$a}/not-there")->assertSessionHas('message.title', 'Back in the queue');
    expect(($this->order)())->toBe([2, 1])->and(($this->page)()['waiting'][1]['skipped'])->toBe(1)->and(($this->page)()['rooms'][0]['who'])->toBeNull();
});

it('takes a walk-in once, and never next to a visit of today', function (): void {
    $key = (string) Str::uuid();
    ($this->go)('post', "/patients/{$this->patients[4]}/walk-in", ['key' => $key, 'service' => $this->service, 'urgency' => 'normal'])->assertSessionHas('message.text', 'Nomsa Dlamini is booked today at 11:00. Open that visit and tap Has arrived.');
    inQueue($this->centre, fn () => Visit::query()->findOrFail($this->visits[4])->update(['state' => 'cancelled']));
    ($this->go)('post', "/patients/{$this->patients[4]}/walk-in", ['key' => $key, 'service' => $this->service, 'urgency' => 'normal'])->assertSessionHas('message.title', 'Number 1');
    ($this->go)('post', "/patients/{$this->patients[4]}/walk-in", ['key' => $key, 'service' => $this->service, 'urgency' => 'normal'])->assertSessionHas('message.title', 'Number 1');
    ($this->go)('post', "/patients/{$this->patients[4]}/walk-in", ['key' => (string) Str::uuid(), 'service' => $this->service, 'urgency' => 'normal'])->assertSessionHas('message.text', 'Nomsa Dlamini is in the queue already.');
    // A walk-in takes no time in the diary: 09:00 of the second doctor stays free.
    $times = ($this->go)('get', "/patients/{$this->patients[5]}/visit?service={$this->service}&day=2027-01-05")->viewData('page')['props']['times']['2027-01-05'];
    expect(collect($times)->firstWhere('time', '09:00')['people'])->toContain($this->second);
    ($this->go)('post', '/visits/'.inQueue($this->centre, fn () => Place::query()->sole()->visit_id).'/step', ['to' => 'booked'])->assertSessionHas('message.kind', 'stopped');
});

it('gives who is free for anyone to the doctor who calls', function (): void {
    ($this->newcomer)();
    ($this->newcomer)(['person' => $this->second]);
    ($this->go)('post', '/queue/'.($this->place)(1).'/call');
    ($this->go)('post', '/queue/'.($this->place)(2).'/call');
    $who = inQueue($this->centre, fn () => Place::query()->with('visit')->orderBy('number')->get()->map(fn (Place $p) => $p->visit->staff_member_id)->all());
    expect($who)->toBe([$this->owner, $this->second]);
});

it('shows numbers and rooms on the television, never a name', function (): void {
    ($this->arrives)(0);
    ($this->arrives)(1);
    ($this->go)('post', '/queue/'.($this->place)(1).'/call', ['room' => $this->two]);
    app('auth')->forgetGuards();
    $tv = $this->withCredentials()->flushSession()->get('/screen');
    $code = $tv->viewData('page')['props']['code'];
    $word = $tv->getCookie('waiting_screen')->getValue();
    expect($code)->toMatch('/^[A-Z2-9]{6}$/')->and(json_encode(DB::table('waiting_screens')->get()))->not->toContain($code)->not->toContain($word);
    $this->withCookie('waiting_screen', $word)->getJson('/screen/state')->assertExactJson(['data' => null]);
    ($this->go)('post', '/queue/screens', ['code' => 'WRONG1', 'name' => 'Waiting room'])->assertSessionHas('message.kind', 'stopped');
    ($this->go)('post', '/queue/screens', ['code' => strtolower(substr($code, 0, 3).' '.substr($code, 3)), 'name' => 'Waiting room'], GREETER)->assertSessionHas('message.kind', 'done');
    app()->forgetScopedInstances();
    $shown = $this->withCookie('waiting_screen', $word)->getJson('/screen/state')->assertOk()->assertJsonPath('data.called.0.number', 1)->assertJsonPath('data.called.0.where', 'Room 2')->assertJsonPath('data.waiting', 1);
    expect($shown->getContent())->not->toContain('Sipho')->not->toContain('Khumalo');
    // The code works once, and a screen can be taken off.
    ($this->go)('post', '/queue/screens', ['code' => $code, 'name' => 'Second'])->assertSessionHas('message.kind', 'stopped');
    ($this->go)('delete', '/queue/screens/'.($this->page)()['screens'][0]['id']);
    app()->forgetScopedInstances();
    $this->withCookie('waiting_screen', $word)->getJson('/screen/state')->assertExactJson(['data' => null]);
});

it('never connects or ends a screen of another centre', function (): void {
    $other = openCentre('Other', '0829999999');
    app(Screens::class)->code('word');
    DB::table('waiting_screens')->update(['for_centre_id' => $other->id, 'name' => 'Theirs']);
    ($this->go)('delete', '/queue/screens/'.DB::table('waiting_screens')->value('id'))->assertNotFound();
    expect(($this->page)()['screens'])->toBe([]);
});

it('lets a patient check in with the number of today, and shows the place in the queue', function (): void {
    $person = Account::forPhone(Phone::from(GUEST))->people()->create(['first_name' => 'Lerato', 'last_name' => 'Khumalo', 'birth_date' => '1978-08-14', 'relation' => 'self']);
    $link = CareLink::create(['person_id' => $person->id, 'for_centre_id' => $this->centre->id, 'patient_id' => $this->patients[1], 'checked_at' => now(), 'sees_all' => true])->id;
    $here = "/me/visits/{$link}/{$this->visits[1]}";
    $code = app(CheckInCode::class)->of($this->centre);
    at($this, GUEST)->get($here)->assertInertia(fn (AssertableInertia $p) => $p->where('visit.checkIn', 'now')->where('visit.queue', null));
    at($this, GUEST)->post("{$here}/arrive", ['code' => $code === '1234' ? '4321' : '1234'])->assertSessionHas('message.kind', 'stopped');
    ($this->arrives)(0);
    at($this, GUEST)->post("{$here}/arrive", ['code' => $code])->assertSessionHas('message.title', 'You are checked in');
    // Lerato and Sipho wait for the same doctor.
    at($this, GUEST)->get($here)->assertInertia(fn (AssertableInertia $p) => $p->where('visit.queue.number', 2)->where('visit.queue.ahead', 1)->where('visit.queue.minutes', 15)->where('visit.queue.called', false)->where('visit.checkIn', null));
    ($this->go)('post', '/queue/'.($this->place)(2).'/call', ['room' => $this->one]);
    at($this, GUEST)->get($here)->assertInertia(fn (AssertableInertia $p) => $p->where('visit.queue.called', true)->where('visit.queue.where', 'Room 1'));
    expect(inQueue($this->centre, fn () => Place::query()->where('number', 2)->sole()->by_patient))->toBeTrue();
});

it('sends who is early, late or not checked to the right place', function (string $time, string $answer, bool $unchecked): void {
    $person = Account::forPhone(Phone::from(GUEST))->people()->create(['first_name' => 'Lerato', 'last_name' => 'Khumalo', 'birth_date' => '1978-08-14', 'relation' => 'self']);
    $link = CareLink::create(['person_id' => $person->id, 'for_centre_id' => $this->centre->id, 'patient_id' => $this->patients[1], 'sees_all' => true])->id;
    inQueue($this->centre, fn () => Patient::query()->whereKey($this->patients[1])->update(['unchecked' => $unchecked]));
    $this->travelTo(new DateTimeImmutable("2027-01-05 {$time}", new DateTimeZone('Africa/Johannesburg')));
    at($this, GUEST)->get("/me/visits/{$link}/{$this->visits[1]}")->assertInertia(fn (AssertableInertia $p) => $p->where('visit.checkIn', $answer));
    at($this, GUEST)->post("/me/visits/{$link}/{$this->visits[1]}/arrive", ['code' => app(CheckInCode::class)->of($this->centre)])->assertSessionHas('message.kind', $answer === 'now' ? 'done' : 'stopped');
})->with([['07:55', 'early', false], ['08:05', 'now', false], ['09:39', 'now', false], ['09:41', 'late', false], ['09:00', 'desk', true]]);

it('is closed without the module, and the diary goes on as before', function (): void {
    DB::table('hq_package_modules')->insert(['package' => 'centre', 'modules' => '["diary"]', 'created_at' => now(), 'updated_at' => now()]);
    ($this->go)('get', '/queue')->assertForbidden();
    ($this->go)('post', "/patients/{$this->patients[0]}/walk-in", ['key' => (string) Str::uuid(), 'service' => $this->service, 'urgency' => 'normal'])->assertForbidden();
    ($this->arrives)(0);
    expect(inQueue($this->centre, fn () => Visit::query()->findOrFail($this->visits[0])->state->value))->toBe('arrived')->and(inQueue($this->centre, fn () => Place::query()->count()))->toBe(0);
});

it('works in the care app, with the check who somebody is', function (): void {
    ($this->arrives)(0);
    $token = Account::forPhone(Phone::from(LEADER));
    at($this, LEADER, $this->centre);
    $file = inQueue($this->centre, function (): string {
        Patient::query()->whereKey($this->patients[5])->update(['unchecked' => true]);

        return $this->patients[5];
    });
    $phone = $token->createToken('Test phone');
    $phone->accessToken->forceFill(['second_step_at' => now()])->save();
    $call = function (string $method, string $path, array $data = []) use ($phone) {
        app()->forgetScopedInstances();
        app('auth')->forgetGuards();

        return $this->withToken($phone->plainTextToken)->json($method, "/api/v1/centres/{$this->centre->id}{$path}", $data);
    };
    $id = $call('GET', '/queue')->assertOk()->json('waiting.0.id');
    $call('POST', "/queue/{$id}/call", ['room' => $this->one])->assertOk()->assertJsonPath('rooms.0.who.number', 1);
    $call('POST', "/queue/{$id}/not-there")->assertOk()->assertJsonPath('waiting.0.skipped', 1);
    $call('PUT', "/queue/{$id}/urgency", ['urgency' => 'soon', 'because' => 'Pain'])->assertOk()->assertJsonPath('waiting.0.urgency', 'soon');
    $call('GET', "/patients/{$file}")->assertOk()->assertJsonPath('check.maybe', []);
    $call('POST', "/patients/{$file}/check", ['id_seen' => true])->assertOk()->assertJsonPath('file', $file);
    $call('GET', "/patients/{$file}")->assertJsonPath('check', null)->assertJsonPath('patient.unchecked', false);
    expect($call('POST', "/patients/{$file}/code")->assertOk()->json('code'))->toMatch('/^\d{8}$/');
});
