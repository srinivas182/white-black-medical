<?php

declare(strict_types=1);

use App\Ambulances\AmbulanceAsk;
use App\Ambulances\AmbulanceLink;
use App\Ambulances\AmbulancePerson;
use App\Ambulances\AmbulanceRules;
use App\Ambulances\AmbulanceService;
use App\Ambulances\AmbulanceStep;
use App\Ambulances\AmbulanceTeam;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Privacy\Leaving;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const AMB_OWNER = '0821990001';
const AMB_NURSE = '0821990002';
const AMB_LAB = '0821990003';
const AMB_ROOM = '0821990011';
const AMB_CREW = '0821990012';
const AMB_OTHER = '0821990021';
const AMB_SECOND = '0821990031';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-20 08:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', AMB_OWNER, 'hospital');
    Update::query()->updateOrCreate(['key' => 'ambulances'], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    $this->in = function (Closure $work, $centre = null): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run(($centre ?? $this->centre)->id, $work);
    };
    $this->key = fn (): string => (string) str()->uuid();
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();
        app(Team::class)->invite(Phone::from(AMB_NURSE), 'Grace', ['nurse'], $owner);
        app(Team::class)->invite(Phone::from(AMB_LAB), 'Lab', ['lab-technologist'], $owner);
        StaffMember::query()->update(['status' => 'active']);
        $this->patient = app(PatientBook::class)->register(new PatientDetails('Nomvula', 'Dube', '1983-02-25', 'female', 'none', null, null, 'cash', null, null), [], 40, $owner);
    });
    $this->as = fn (string $phone, $centre = null) => at($this, $phone, $centre ?? $this->centre)->from('/centre/ambulances');
    $this->of = function (string $phone, ?string $service = null) {
        app()->forgetScopedInstances();
        $this->flushSession();
        $account = Account::forPhone(Phone::from($phone));
        $service ??= AmbulancePerson::query()->where('account_id', $account->id)->value('service_id');

        return $this->actingAs($account)->withSession(['ambulance_id' => $service, 'second_step_at' => now()->getTimestamp()])->from('/ambulance');
    };
    // A centre invites, the person comes in, and opens a service.
    $this->join = function (string $phone, string $name, $centre = null): string {
        ($this->as)($centre === null ? AMB_OWNER : AMB_SECOND, $centre)->post('/centre/ambulances/services', ['name' => $name, 'person' => "Boss of {$name}", 'phone' => $phone, 'licence' => '2028-01-31', 'seen' => true, 'key' => ($this->key)()])->assertSessionHas('message.kind', 'done');
        $door = DB::table('ambulance_doors')->where('account_id', Account::forPhone(Phone::from($phone))->id)->whereNull('service_id')->value('id');
        ($this->of)($phone, 'x')->post("/start/ambulance-invitations/{$door}", ['name' => $name, 'phone' => '010 555 0100'])->assertRedirect('/ambulance');

        return AmbulanceService::query()->where('name', $name)->sole()->id;
    };
    $this->fast = ($this->join)(AMB_ROOM, 'Fast Demo Ambulance');
    $this->calm = ($this->join)(AMB_OTHER, 'Calm Demo Ambulance');
    $team = fn (string $service, string $name, string $level, array $can, array $more = []): string => AmbulanceTeam::create(['service_id' => $service, 'name' => $name, 'level' => $level, 'can' => $can, 'on' => true, ...$more])->id;
    $this->near = $team($this->fast, 'Team 1', 'advanced', ['stretcher', 'breathing'], ['lat' => -26.20, 'long' => 28.04, 'spot_at' => now()->subMinutes(4)]);
    $this->away = $team($this->fast, 'Team 2', 'advanced', ['stretcher', 'breathing'], ['lat' => -26.40, 'long' => 28.04, 'spot_at' => now()->subMinutes(1)]);
    $this->small = $team($this->fast, 'Team 3', 'planned', ['stretcher'], ['lat' => -26.20, 'long' => 28.04, 'spot_at' => now()]);
    $this->theirs = $team($this->calm, 'Blue', 'advanced', ['stretcher', 'breathing']);
    ($this->of)(AMB_ROOM)->post('/ambulance/people', ['name' => 'Sipho', 'phone' => AMB_CREW, 'role' => 'crew', 'team' => $this->near])->assertSessionHas('message.kind', 'done');
    ($this->as)(AMB_OWNER)->post('/centre/ambulances/places', ['name' => 'Main gate', 'address' => '1 Demo Street', 'lat' => -26.21, 'long' => 28.04, 'key' => ($this->key)()])->assertSessionHas('message.kind', 'done');
    $this->ask = function (array $more = [], string $by = AMB_NURSE): ?AmbulanceAsk {
        ($this->as)($by)->post('/centre/ambulances', ['name' => 'Nomvula Dube', 'born' => '1983-02-25', 'words' => 'A secret illness', 'call_name' => 'Grace', 'call_phone' => '010 555 0101', 'from' => ['name' => 'Main gate', 'address' => '1 Demo Street', 'lat' => -26.21, 'long' => 28.04], 'to' => ['name' => 'Big Hospital', 'address' => '9 Demo Road'],
            'level' => 'advanced', 'can' => ['breathing'], 'services' => [$this->fast, $this->calm], 'called' => true, 'key' => ($this->key)(), ...$more])->assertSessionHasNoErrors();

        return ($this->in)(fn (): ?AmbulanceAsk => AmbulanceAsk::query()->orderByDesc('number')->first());
    };
    $this->room = fn (string $phone = AMB_ROOM): array => ($this->of)($phone)->get('/ambulance')->assertOk()->viewData('page')['props']['page'];
    $this->trip = fn (string $id, string $phone = AMB_ROOM): array => ($this->of)($phone)->get("/ambulance/trips/{$id}")->assertOk()->viewData('page')['props']['trip'];
    $this->do = fn (string $id, string $step, array $said = [], string $phone = AMB_ROOM) => ($this->of)($phone)->post("/ambulance/trips/{$id}/{$step}", $said);
    $this->take = fn (string $id, ?string $team = null, string $phone = AMB_ROOM) => ($this->do)($id, 'take', ['team' => $team ?? $this->near, 'minutes' => 12], $phone);
    $this->state = fn (string $id): string => ($this->in)(fn (): string => AmbulanceAsk::query()->findOrFail($id)->state);
});

it('is gone when it is off, for the centre and for the service', function (): void {
    $id = ($this->ask)()->id;
    Update::query()->whereKey('ambulances')->delete();
    app()->forgetScopedInstances();
    ($this->as)(AMB_NURSE)->get('/centre/ambulances')->assertNotFound();
    ($this->as)(AMB_NURSE)->post('/centre/ambulances', [])->assertNotFound();
    expect(($this->room)()['open'])->toBe([]);
    ($this->of)(AMB_ROOM)->get("/ambulance/trips/{$id}")->assertNotFound();
    ($this->take)($id)->assertNotFound();
});

it('gives each person only the own part', function (): void {
    ($this->as)(AMB_LAB)->get('/centre/ambulances')->assertForbidden();
    ($this->as)(AMB_NURSE)->get('/centre/ambulances')->assertOk();
    ($this->as)(AMB_NURSE)->get('/centre/ambulances/services')->assertForbidden();
    ($this->as)(AMB_NURSE)->post('/centre/ambulances/places', [])->assertForbidden();
    ($this->of)(AMB_CREW)->get('/ambulance/teams')->assertForbidden();
    ($this->of)(AMB_CREW)->post("/ambulance/teams/{$this->away}/spot", ['lat' => 1, 'long' => 1])->assertNotFound();
    ($this->of)(AMB_CREW)->post("/ambulance/teams/{$this->near}/gone")->assertNotFound();
    // Somebody who is signed in, and works for nobody.
    ($this->of)('0821990099', $this->fast)->get('/ambulance')->assertRedirect('/start');
});

describe('letting a service in', function (): void {
    it('needs a licence that somebody has seen, and works once', function (): void {
        $say = fn (array $more) => ($this->as)(AMB_OWNER)->post('/centre/ambulances/services', ['name' => 'Third', 'person' => 'Pa', 'phone' => '0821990041', 'licence' => '2028-01-31', 'seen' => true, 'key' => ($this->key)(), ...$more]);
        $say(['seen' => false])->assertSessionHasErrors('seen');
        $say(['licence' => '2027-09-19'])->assertSessionHas('message.kind', 'stopped');
        $say(['person' => 'Pat'])->assertSessionHas('message.kind', 'done');
        $door = DB::table('ambulance_doors')->whereNull('service_id')->value('id');
        // The invitation belongs to one phone, and ends.
        ($this->of)(AMB_OTHER)->get("/start/ambulance-invitations/{$door}")->assertNotFound();
        ($this->of)(AMB_OTHER)->post("/start/ambulance-invitations/{$door}", ['name' => 'Thief', 'phone' => '1'])->assertNotFound();
        $this->travel(8)->days();
        ($this->of)('0821990041', 'x')->post("/start/ambulance-invitations/{$door}", ['name' => 'Third', 'phone' => '010 555 0102'])->assertSessionHas('message.kind', 'stopped');
        expect(AmbulanceService::query()->where('name', 'Third')->exists())->toBeFalse();
    });

    it('lets one service work for two centres, and neither sees the other', function (): void {
        $second = openCentre('Riverside', AMB_SECOND, 'hospital');
        ($this->as)(AMB_SECOND, $second)->post('/centre/ambulances/services', ['name' => 'Fast', 'person' => 'Boss', 'phone' => AMB_ROOM, 'licence' => '2028-01-31', 'seen' => true, 'key' => ($this->key)()])->assertSessionHas('message.kind', 'done');
        $page = ($this->of)(AMB_ROOM)->get('/start')->assertOk()->viewData('page')['props'];
        expect($page['rides'][0]['centre'])->toBe('Riverside')->and($page['ambulances'][0]['name'])->toBe('Fast Demo Ambulance');
        ($this->of)(AMB_ROOM)->post("/start/ambulance-invitations/{$page['rides'][0]['id']}", ['service' => $this->calm])->assertNotFound();
        ($this->of)(AMB_ROOM)->post("/start/ambulance-invitations/{$page['rides'][0]['id']}", ['service' => $this->fast])->assertRedirect('/ambulance');
        $id = ($this->ask)()->id;
        ($this->as)(AMB_SECOND, $second)->get("/centre/ambulances/{$id}")->assertNotFound();
        expect(($this->as)(AMB_SECOND, $second)->get('/centre/ambulances')->viewData('page')['props']['board']['open'])->toBe([])->and(($this->room)()['open'][0]['centre'])->toBe('Hillside');
    });

    it('ends at once, but not in the middle of a trip', function (): void {
        $id = ($this->ask)()->id;
        ($this->take)($id);
        $link = ($this->in)(fn (): string => AmbulanceLink::query()->where('service_id', $this->fast)->sole()->id);
        ($this->as)(AMB_OWNER)->post("/centre/ambulances/services/{$link}/stop")->assertSessionHas('message.kind', 'stopped');
        ($this->as)(AMB_NURSE)->post("/centre/ambulances/{$id}/off", ['why' => 'better'])->assertSessionHas('message.kind', 'done');
        ($this->as)(AMB_OWNER)->post("/centre/ambulances/services/{$link}/stop")->assertSessionHas('message.kind', 'done');
        ($this->of)(AMB_ROOM)->get("/ambulance/trips/{$id}")->assertNotFound();
        expect(($this->room)())->toMatchArray(['open' => [], 'mine' => [], 'old' => []]);
        ($this->as)(AMB_NURSE)->from('/x')->post('/centre/ambulances', ['name' => 'X Y', 'words' => 'abc', 'call_name' => 'Grace', 'call_phone' => '010 555', 'from' => ['name' => 'Aa', 'address' => 'aaaa'], 'to' => ['name' => 'Bb', 'address' => 'bbbb'], 'level' => 'planned', 'can' => [], 'services' => [$this->fast], 'called' => true, 'key' => ($this->key)()])->assertSessionHas('message.kind', 'stopped');
    });

    it('cannot be asked after its licence', function (): void {
        $this->travelTo(new DateTimeImmutable('2028-02-01 08:00', new DateTimeZone('Africa/Johannesburg')));
        expect(($this->ask)())->toBeNull();
        $link = ($this->in)(fn (): string => AmbulanceLink::query()->where('service_id', $this->fast)->sole()->id);
        ($this->as)(AMB_OWNER)->post("/centre/ambulances/services/{$link}/licence", ['licence' => '2029-01-31'])->assertSessionHas('message.kind', 'done');
        expect(($this->ask)(['services' => [$this->fast]]))->not->toBeNull();
    });
});

describe('who the patient is', function (): void {
    it('is read only after the yes, only by the service that comes, and only until the end', function (): void {
        $id = ($this->ask)()->id;
        $no = function (array $page): void {
            expect((string) json_encode($page))->not->toContain('Nomvula')->not->toContain('1983')->not->toContain('secret')->not->toContain('Grace')->not->toContain('0101')->not->toContain('9 Demo Road');
        };
        $no(($this->room)());
        $no(($this->trip)($id));
        $no(($this->trip)($id, AMB_OTHER));
        ($this->take)($id)->assertSessionHas('message.kind', 'done');
        expect(($this->trip)($id)['to']['address'])->toBe('9 Demo Road');
        expect(($this->trip)($id)['person'])->toMatchArray(['who' => ['name' => 'Nomvula Dube', 'born' => '1983-02-25'], 'words' => 'A secret illness'])->and(($this->trip)($id, AMB_CREW)['person']['who']['name'])->toBe('Nomvula Dube');
        // The list has no name, so each reading is written down once.
        $no(($this->room)());
        $no(($this->trip)($id, AMB_OTHER));
        expect(($this->in)(fn (): array => AmbulanceStep::query()->where('kind', 'read')->get()->map(fn (AmbulanceStep $s): string => $s->by)->all()))->toBe(['Boss of Fast Demo Ambulance', 'Sipho']);

        foreach (['way', 'there', 'left', 'arrived'] as $step) {
            ($this->do)($id, $step, [], AMB_CREW)->assertSessionHas('message.kind', 'done');
        }

        ($this->do)($id, 'handed', ['name' => 'Dr Zulu', 'job' => 'Doctor'], AMB_CREW)->assertSessionHas('message.kind', 'done');
        $no(($this->trip)($id));
        $no(($this->trip)($id, AMB_CREW));
        expect(($this->trip)($id)['person'])->toBeNull()->and((string) json_encode(($this->trip)($id)))->not->toContain('Zulu');
        $all = DB::table('ambulance_sends')->get()->toJson().DB::table('ambulance_teams')->get()->toJson().DB::table('ambulance_doors')->get()->toJson();
        expect($all)->not->toContain('Nomvula')->not->toContain('Hillside');
        expect(($this->in)(fn (): string => (string) json_encode(DB::table('ambulance_asks')->get(['who', 'words', 'call', 'from_place', 'to_place'])).json_encode(DB::table('ambulance_steps')->get(['by', 'words']))))->not->toContain('Nomvula')->not->toContain('secret')->not->toContain('Zulu')->not->toContain('Grace')->not->toContain('Demo Road');
    });

    it('is not told by message', function (): void {
        ($this->ask)();
        ($this->in)(fn () => CentreMessage::query()->where('template', 'ambulance_asked')->get()->each(fn (CentreMessage $m) => expect((string) json_encode($m->values))->not->toContain('Nomvula')->not->toContain('Demo Street')));
        expect(($this->in)(fn (): int => CentreMessage::query()->where('template', 'ambulance_asked')->count()))->toBe(2);
    });

    it('goes into the file only when number and birth date fit', function (): void {
        expect(($this->ask)(['file' => $this->patient->file_number + 1]))->toBeNull()->and(($this->ask)(['file' => $this->patient->file_number, 'born' => '1983-02-26']))->toBeNull()
            ->and(($this->ask)(['file' => $this->patient->file_number])->patient_id)->toBe($this->patient->id);
        $form = ($this->as)(AMB_NURSE)->get("/centre/ambulances/new?file={$this->patient->file_number}")->assertOk()->viewData('page')['props']['form'];
        expect($form['patient'])->toBe(['file' => $this->patient->file_number, 'name' => 'Nomvula Dube', 'born' => '1983-02-25']);
    });
});

describe('one trip', function (): void {
    it('goes to the first service that says yes', function (): void {
        $id = ($this->ask)()->id;
        ($this->take)($id)->assertSessionHas('message.kind', 'done');
        ($this->take)($id, $this->theirs, AMB_OTHER)->assertSessionHas('message.kind', 'stopped');
        ($this->do)($id, 'no', ['why' => 'busy'], AMB_OTHER)->assertSessionHas('message.kind', 'stopped');
        ($this->do)($id, 'way', [], AMB_OTHER)->assertSessionHas('message.kind', 'stopped');
        expect(($this->room)(AMB_OTHER)['numbers']['gone'])->toBe(1)->and(($this->room)()['numbers'])->toMatchArray(['free' => 2, 'on' => 3]);
    });

    it('shows the nearest team that can do it, and says how it knows', function (): void {
        $id = ($this->ask)()->id;
        $teams = ($this->trip)($id)['teams'];
        expect(array_map(fn (array $t): array => [$t['name'], $t['fits']], $teams))->toBe([['Team 1', 'yes'], ['Team 2', 'yes'], ['Team 3', 'cannot']])->and($teams[0])->toMatchArray(['km' => 1.1, 'spot' => 4])->and($teams[1]['km'])->toBe(21.1);
        ($this->take)($id, $this->small)->assertSessionHas('message.kind', 'stopped');
        ($this->take)($id, $this->theirs)->assertNotFound();
        ($this->take)($id)->assertSessionHas('message.kind', 'done');
        // One car, one trip.
        $next = ($this->ask)()->id;
        expect(($this->trip)($next)['teams'][0]['name'])->toBe('Team 2');
        ($this->take)($next)->assertSessionHas('message.kind', 'stopped');
        ($this->of)(AMB_ROOM)->post("/ambulance/teams/{$this->near}/off")->assertSessionHas('message.kind', 'stopped');
        expect(($this->as)(AMB_NURSE)->get("/centre/ambulances/{$id}")->viewData('page')['props']['trip']['near'])->toBe(['km' => 1.1, 'minutes' => 4]);
    });

    it('takes one step after the other, and ends with a name', function (): void {
        $id = ($this->ask)()->id;
        ($this->do)($id, 'way')->assertSessionHas('message.kind', 'stopped');
        ($this->take)($id);
        ($this->do)($id, 'left')->assertSessionHas('message.kind', 'stopped');
        ($this->do)($id, 'handed', ['name' => 'Dr Zulu', 'job' => 'Doctor'])->assertSessionHas('message.kind', 'stopped');
        ($this->do)($id, 'way')->assertSessionHas('message.kind', 'done');
        ($this->do)($id, 'way')->assertSessionHas('message.kind', 'stopped');
        ($this->do)($id, 'say', ['words' => 'Which gate?'])->assertSessionHas('message.kind', 'done');
        ($this->as)(AMB_NURSE)->post("/centre/ambulances/{$id}/say", ['words' => 'Gate 3'])->assertSessionHas('message.kind', 'done');
        $this->travel(9)->minutes();
        ($this->do)($id, 'there');
        ($this->do)($id, 'left');
        // The patient is in the car: neither side can simply end it.
        ($this->as)(AMB_NURSE)->post("/centre/ambulances/{$id}/off", ['why' => 'better'])->assertSessionHas('message.kind', 'stopped');
        ($this->do)($id, 'back', ['why' => 'car'])->assertSessionHas('message.kind', 'stopped');
        ($this->do)($id, 'arrived');
        ($this->do)($id, 'handed', ['name' => ''])->assertSessionHasErrors(['name', 'job']);
        ($this->do)($id, 'handed', ['name' => 'Dr Zulu', 'job' => 'Doctor']);
        $page = ($this->as)(AMB_NURSE)->get("/centre/ambulances/{$id}")->viewData('page')['props']['trip'];
        expect(array_column($page['steps'], 'kind'))->toBe(['asked', 'taken', 'way', 'said', 'said', 'there', 'left', 'arrived', 'handed'])->and(last($page['steps'])['words'])->toBe('Dr Zulu, Doctor')->and(AmbulanceTeam::query()->findOrFail($this->near)->busy_for)->toBeNull();
        $board = ($this->as)(AMB_NURSE)->get('/centre/ambulances')->viewData('page')['props']['board'];
        expect($board['parts'])->toContain(['name' => 'Answer to the door', 'value' => 9])->and($board['old'][0]['state'])->toBe('handed')->and(array_sum($board['weeks']['done']))->toBe(1);
    });

    it('comes back to the others when a car breaks down', function (): void {
        $id = ($this->ask)()->id;
        ($this->take)($id);
        ($this->do)($id, 'way');
        ($this->do)($id, 'back', ['why' => 'car'], AMB_CREW)->assertForbidden();
        ($this->do)($id, 'back', ['why' => 'car'])->assertSessionHas('message.kind', 'done');
        expect(($this->state)($id))->toBe('asked')->and(($this->room)(AMB_OTHER)['open'])->toHaveCount(1)->and(($this->room)()['open'])->toBe([])->and(($this->trip)($id, AMB_ROOM)['person'])->toBeNull();
        // The other service hears of it again, and does not read who had it before.
        expect(($this->in)(fn (): int => CentreMessage::query()->where('template', 'ambulance_asked')->count()))->toBe(3)->and((string) json_encode(($this->trip)($id, AMB_OTHER)))->not->toContain('Boss of Fast')->not->toContain('Sipho');
        ($this->do)($id, 'no', ['why' => 'busy'], AMB_OTHER);
        $row = ($this->as)(AMB_NURSE)->get('/centre/ambulances')->viewData('page')['props']['board']['open'][0];
        expect($row['asked'])->toBe(['all' => 2, 'no' => 2])->and(($this->as)(AMB_NURSE)->get('/centre')->viewData('page')['props']['ambulances'])->toBe(1);
    });

    it('can be for another day, and holds no car until then', function (): void {
        expect(($this->ask)(['at' => '2027-09-20T07:00']))->toBeNull()->and(($this->ask)(['at' => '2028-09-20T07:00']))->toBeNull();
        $id = ($this->ask)(['at' => '2027-09-21T10:00'])->id;
        ($this->take)($id)->assertSessionHas('message.kind', 'done');
        $now = ($this->ask)()->id;
        ($this->take)($now)->assertSessionHas('message.kind', 'done');
        ($this->do)($id, 'way')->assertSessionHas('message.kind', 'stopped');
        ($this->do)($id, 'team', ['team' => $this->away, 'minutes' => 20])->assertSessionHas('message.kind', 'done');
        ($this->do)($id, 'way')->assertSessionHas('message.kind', 'done');
        expect(AmbulanceTeam::query()->findOrFail($this->away)->busy_for)->toBe($id);
    });

    it('needs that somebody has read about the emergency number', function (): void {
        ($this->as)(AMB_NURSE)->post('/centre/ambulances', ['called' => false, 'level' => 'fast'])->assertSessionHasErrors(['called', 'level', 'name', 'words', 'from.address', 'to.address', 'services']);
        $key = ($this->key)();
        ($this->ask)(['key' => $key]);
        ($this->ask)(['key' => $key]);
        expect(($this->in)(fn (): int => AmbulanceAsk::query()->count()))->toBe(1)->and(($this->as)(AMB_NURSE)->get('/centre/ambulances')->viewData('page')['props']['board']['emergency'][0]['number'])->not->toBe('');
    });
});

it('shares a place only while a team works, and only the newest', function (): void {
    ($this->of)(AMB_CREW)->post("/ambulance/teams/{$this->near}/spot", ['lat' => -26.123456, 'long' => 28.1])->assertSessionHas('message.kind', 'done');
    expect(AmbulanceTeam::query()->findOrFail($this->near)->lat)->toBe(-26.12346);
    ($this->of)(AMB_CREW)->post("/ambulance/teams/{$this->near}/off")->assertSessionHas('message.kind', 'done');
    expect(AmbulanceTeam::query()->findOrFail($this->near)->only(['lat', 'long', 'spot_at']))->toBe(['lat' => null, 'long' => null, 'spot_at' => null]);
    ($this->of)(AMB_CREW)->post("/ambulance/teams/{$this->near}/spot", ['lat' => 1, 'long' => 1])->assertSessionHas('message.kind', 'stopped');
    expect(($this->of)(AMB_CREW)->get('/ambulance')->headers->get('Permissions-Policy'))->toContain('geolocation=(self)')->and(AmbulanceRules::far(-26.2, 28.04, -33.92, 18.42))->toBeGreaterThan(1200)->toBeLessThan(1300);
});

it('closes for a person whose access ends, and for a deleted account', function (): void {
    $sipho = AmbulancePerson::query()->where('role', 'crew')->sole();
    ($this->of)(AMB_ROOM)->post("/ambulance/people/{$sipho->id}/stop")->assertSessionHas('message.kind', 'done');
    ($this->of)(AMB_CREW)->get('/ambulance')->assertRedirect('/start');
    $boss = AmbulancePerson::query()->where('service_id', $this->fast)->where('role', 'room')->sole();
    ($this->of)(AMB_ROOM)->post("/ambulance/people/{$boss->id}/stop")->assertSessionHas('message.kind', 'stopped');
    ($this->of)(AMB_OTHER)->post("/ambulance/people/{$boss->id}/stop")->assertNotFound();
    app(Leaving::class)->ask(Account::forPhone(Phone::from(AMB_ROOM)), '');
    expect($boss->refresh()->only(['state', 'name', 'phone']))->toBe(['state' => 'stopped', 'name' => 'Somebody who has left', 'phone' => '']);
});

it('is locked in the database', function (): void {
    ($this->ask)();

    foreach ([fn () => AmbulanceStep::query()->delete(), fn () => DB::table('ambulance_steps')->update(['kind' => 'handed']), fn () => DB::table('ambulance_asks')->update(['number' => 9]), fn () => AmbulanceAsk::query()->delete(), fn () => DB::table('ambulance_links')->delete()] as $change) {
        expect(fn () => ($this->in)($change))->toThrow(QueryException::class);
    }
});
