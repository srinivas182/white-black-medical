<?php

declare(strict_types=1);

use App\Booking\CareLink;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Account;
use App\Identity\Phone;
use App\Machines\CentreMachine;
use App\Monitors\Monitor;
use App\Monitors\MonitorLink;
use App\Monitors\MonitorNumber;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Privacy\MyData;
use App\Tenancy\CentreContext;
use App\Theatre\TheatreCase;
use App\Updates\Update;
use App\Wards\Stay;
use App\Wards\Ward;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

const MO_OWNER = '0822110001';
const MO_SURGEON = '0822110002';
const MO_NURSE = '0822110003';
const MO_BOSS = '0822110004';
const MO_WARD = '0822110005';
const MO_DESK = '0822110006';
const MO_PATIENT = '0822110007';
const MO_OTHER = '0822110008';

beforeEach(function (): void {
    // Thursday at ten.
    $this->travelTo(new DateTimeImmutable('2027-09-09 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', MO_OWNER, 'hospital');

    foreach (['shelf', 'wards', 'stay-ahead', 'admissions', 'theatre', 'theatre-stock', 'monitors'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    $this->key = fn (): string => (string) str()->uuid();
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[MO_SURGEON, 'Dr Moloi', 'surgeon'], [MO_NURSE, 'Zodwa', 'theatre-nurse'], [MO_BOSS, 'Lerato', 'theatre-manager'], [MO_WARD, 'Lindiwe', 'ward-nurse'], [MO_DESK, 'Sam', 'receptionist']] as [$phone, $name, $role]) {
            app(Team::class)->invite(Phone::from($phone), $name, [$role], $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $ward = Ward::create(['name' => 'Ward A'])->id;
        $stay = function (string $first, string $phone, int $number) use ($owner, $ward): array {
            $id = app(PatientBook::class)->register(new PatientDetails($first, 'Sibiya', '1983-02-25', 'female', 'none', null, (string) Phone::from($phone), 'cash', null, 'yes'), [], 40, $owner)->id;

            return [$id, Stay::create(['number' => $number, 'patient_id' => $id, 'why' => 'x', 'state' => 'in', 'ward_id' => $ward, 'asked_by' => $owner->id, 'asked_at' => now()->subDay(), 'in_at' => now()->subDay(), 'key' => ($this->key)()])->id];
        };
        [$this->patient, $this->stay] = $stay('Nomvula', MO_PATIENT, 7);
        [, $this->stay2] = $stay('Thandi', MO_OTHER, 8);
    });
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/theatre');
    $this->begin = function (string $stay): string {
        $key = ($this->key)();
        $surgeon = ($this->in)(fn (): string => StaffMember::query()->get()->firstOrFail('name', 'Dr Moloi')->id);
        ($this->as)(MO_SURGEON)->post('/centre/theatre', ['from' => 'stay', 'who' => $stay, 'what' => 'Knee', 'side' => 'left', 'waits' => true, 'at' => '2027-09-09 09:00', 'surgeon' => $surgeon, 'key' => $key])->assertSessionHasNoErrors();

        return ($this->in)(fn (): string => TheatreCase::query()->where('key', $key)->sole()->id);
    };
    $this->case = ($this->begin)($this->stay);
    $this->codes = [['code' => 'HR', 'sign' => 'pulse', 'unit' => '/min'], ['code' => 'SAT', 'sign' => 'oxygen', 'unit' => '%'], ['code' => 'SYS', 'sign' => 'upper', 'unit' => 'mmHg'], ['code' => 'LAMP', 'sign' => '', 'unit' => '']];
    $this->device = function (string $name): array {
        ($this->as)(MO_BOSS)->post('/centre/theatre/monitors', ['name' => $name, 'place' => 'Theatre 1'])->assertSessionHas('message.kind', 'done');
        $id = ($this->in)(fn (): string => Monitor::query()->where('name', $name)->sole()->id);
        ($this->as)(MO_BOSS)->post("/centre/theatre/monitors/{$id}/codes", ['codes' => $this->codes, 'compared' => true])->assertSessionHasNoErrors();
        $key = ($this->as)(MO_BOSS)->post("/centre/theatre/monitors/{$id}/key")->assertSessionHas('monitor_key')->getSession()->get('monitor_key')['key'];

        return [$id, $key];
    };
    [$this->monitor, $this->secret] = ($this->device)('Blue');
    $this->post = fn (array $body, ?string $key = null, ?string $place = null): TestResponse => $this->withToken($key ?? $this->secret)->postJson('/api/monitors/'.($place ?? $this->centre->id).'/say', $body);
    $this->stamp = fn (int $secondsAgo = 0): string => now()->subSeconds($secondsAgo)->utc()->format('Y-m-d\TH:i:s\Z');
    $this->send = fn (array $rows = [['HR', '72', '/min']], int $ago = 0, ?string $key = null): TestResponse => ($this->post)(['now' => ($this->stamp)(), 'said' => [['at' => ($this->stamp)($ago), 'rows' => array_map(fn (array $r): array => ['code' => $r[0], 'value' => $r[1], 'unit' => $r[2]], $rows)]]], $key)->assertOk();
    $this->connect = fn (string $case, string $monitor, bool $over = false, string $by = MO_NURSE): TestResponse => ($this->as)($by)->post("/centre/theatre/{$case}/numbers/connect", ['monitor' => $monitor, 'over' => $over, 'key' => ($this->key)()]);
    $this->file = fn (?string $case = null, string $by = MO_NURSE): array => ($this->as)($by)->get('/centre/theatre/'.($case ?? $this->case).'/numbers')->assertOk()->viewData('page')['props']['file'];
    $this->list = fn (string $by = MO_BOSS): array => ($this->as)($by)->get('/centre/theatre/monitors')->assertOk()->viewData('page')['props']['page'];
    $this->kept = fn (): int => ($this->in)(fn (): int => MonitorNumber::query()->count());
});

describe('the door', function (): void {
    it('keeps nothing until a person says whose numbers they are', function (): void {
        ($this->send)()->assertExactJson(['got' => true, 'every' => 60]);
        expect(($this->kept)())->toBe(0)->and(($this->list)()['rows'][0]['state'])->toBe('on');
        ($this->connect)($this->case, $this->monitor)->assertSessionHas('message.kind', 'done');
        $this->travel(1)->minutes();
        // Before the connection: still nobody's.
        ($this->send)(ago: 120);
        ($this->send)();
        expect(($this->kept)())->toBe(1)->and(($this->file)()['signs'])->toEqual([['key' => 'pulse', 'title' => 'Pulse', 'unit' => '/min', 'points' => [['2027-09-09 10:01', 72, 'monitor', false]]]]);
    });

    it('needs the key of this monitor, and gives nothing back', function (): void {
        $said = ['now' => ($this->stamp)(), 'said' => []];
        ($this->post)($said, 'wrong')->assertUnauthorized();
        ($this->post)($said, $this->secret, (string) str()->uuid())->assertUnauthorized();
        ($this->post)(['now' => '2027-09-09 10:00', 'said' => []])->assertUnprocessable();
        ($this->post)(['now' => ($this->stamp)(), 'said' => array_fill(0, 201, [])])->assertUnprocessable();
        ($this->post)(['now' => ($this->stamp)(), 'said' => ['x', ['at' => []], ['at' => ($this->stamp)(), 'rows' => 'x'], ['at' => ($this->stamp)(), 'rows' => [['code' => []]]]]])->assertOk();
        expect(($this->in)(fn (): string => (string) DB::table('monitors')->value('key_print')))->toBe(hash('sha256', $this->secret));
        ($this->as)(MO_BOSS)->post("/centre/theatre/monitors/{$this->monitor}/key");
        ($this->post)($said)->assertUnauthorized();
        Update::query()->where('key', 'monitors')->delete();
        app()->forgetScopedInstances();
        ($this->post)($said)->assertUnauthorized();
    });

    it('keeps only codes and units that a person has explained, and never a value of the others', function (): void {
        ($this->connect)($this->case, $this->monitor);
        ($this->send)([['HR', '---', '/min'], ['SAT', '0.97', ''], ['NEW', '5', 'x'], ['LAMP', '1', ''], ['SYS', '120', 'mmHg']]);
        $file = ($this->file)();
        expect(array_column($file['signs'], 'key'))->toBe(['upper'])
            ->and(($this->list)()['rows'][0]['strange'])->toEqual([['code' => 'SAT', 'unit' => '', 'why' => 'unit'], ['code' => 'NEW', 'unit' => 'x', 'why' => 'code']]);
        ($this->send)([['HR', '1e3', '/min']]);
        expect(($this->kept)())->toBe(1);
    });

    it('counts the same message once, puts a wrong clock right, and takes what waited', function (): void {
        ($this->connect)($this->case, $this->monitor);
        $this->travel(5)->minutes();
        // The device believes it is two hours earlier. Two moments waited in it.
        $body = ['now' => ($this->stamp)(7200), 'said' => array_map(fn (int $ago): array => ['at' => ($this->stamp)(7200 + $ago), 'rows' => [['code' => 'HR', 'value' => 70, 'unit' => '/min']]], [180, 60])];
        ($this->post)($body)->assertOk();
        ($this->post)($body)->assertOk();
        expect(array_column(($this->file)()['signs'][0]['points'], 0))->toBe(['2027-09-09 10:02', '2027-09-09 10:04'])
            ->and(($this->list)()['rows'][0])->toMatchArray(['state' => 'clock', 'drift' => 7200]);
        // From the future, or far too old: not kept.
        ($this->send)(ago: -120);
        ($this->send)(ago: 90000);
        expect(($this->kept)())->toBe(2);
    });
});

describe('with one patient', function (): void {
    it('moves to the next patient only when a person says that the other one is over', function (): void {
        $next = ($this->begin)($this->stay2);
        ($this->connect)($this->case, $this->monitor);
        ($this->connect)($this->case, $this->monitor)->assertSessionHas('message.kind', 'stopped');
        $this->travel(1)->minutes();
        ($this->send)();
        ($this->connect)($next, $this->monitor)->assertSessionHas('message.kind', 'stopped');
        ($this->connect)($next, $this->monitor, true)->assertSessionHas('message.kind', 'done');
        $this->travel(1)->minutes();
        // One of before and one of now, in one message.
        ($this->post)(['now' => ($this->stamp)(), 'said' => [['at' => ($this->stamp)(90), 'rows' => [['code' => 'HR', 'value' => '61', 'unit' => '/min']]], ['at' => ($this->stamp)(), 'rows' => [['code' => 'HR', 'value' => '99', 'unit' => '/min']]]]]);
        expect(array_column(($this->file)()['signs'][0]['points'], 1))->toEqual([61, 72])->and(array_column(($this->file)($next)['signs'][0]['points'], 1))->toEqual([99])
            ->and(($this->file)()['links'][0]['ended'])->toBe('The monitor was connected to another operation');
    });

    it('ends when the patient leaves the room, when it does not happen, and when the note is signed', function (): void {
        ($this->connect)($this->case, $this->monitor);
        $this->travel(3)->minutes();
        ($this->send)();
        ($this->as)(MO_NURSE)->post("/centre/theatre/{$this->case}/time", ['moment' => 'out', 'at' => '2027-09-09 10:02', 'key' => ($this->key)()])->assertSessionHas('message.kind', 'done');
        // What came after the patient was out is not shown, and nothing new is kept.
        ($this->send)();
        expect(($this->file)()['signs'])->toBe([])->and(($this->file)()['links'][0]['till'])->toBe('2027-09-09 10:02')->and(($this->kept)())->toBe(1);
        $next = ($this->begin)($this->stay2);
        ($this->connect)($next, $this->monitor);
        ($this->as)(MO_SURGEON)->post("/centre/theatre/{$next}/off", ['words' => 'Fever']);
        expect(($this->file)($next)['links'][0]['ended'])->toBe('The operation did not happen');
        ($this->connect)($next, $this->monitor)->assertNotFound();
        ($this->connect)($this->case, $this->monitor);

        foreach (['sleep', 'cut', 'leave'] as $m) {
            ($this->as)(MO_NURSE)->post("/centre/theatre/{$this->case}/on/{$m}", ['why' => 'No time', 'key' => ($this->key)()]);
        }

        ($this->as)(MO_SURGEON)->post("/centre/theatre/{$this->case}/note", ['sign' => true, 'side' => 'left', 'fields' => ['done' => 'a', 'found' => 'b', 'team' => 'c', 'times' => 'd', 'problems' => 'none', 'left' => 'none', 'after' => 'e'], 'key' => ($this->key)()])->assertSessionHas('message.title', 'Signed');
        expect(($this->file)()['links'][1]['ended'])->toBe('The note was signed');
        ($this->connect)($this->case, $this->monitor)->assertSessionHas('message.kind', 'stopped');
        // The patient gets the numbers with the own data.
        $account = Account::forPhone(Phone::from(MO_PATIENT));
        $person = $account->people()->create(['first_name' => 'Nomvula', 'last_name' => 'Sibiya', 'birth_date' => '1983-02-25', 'relation' => 'self']);
        CareLink::create(['person_id' => $person->id, 'for_centre_id' => $this->centre->id, 'patient_id' => $this->patient, 'checked_at' => now(), 'sees_all' => true]);
        app()->forgetScopedInstances();
        expect(app(MyData::class)->collect($account)['numbers_of_monitors'][0])->toMatchArray(['person' => 'Nomvula', 'operation' => 'Knee', 'numbers' => []]);
    });

    it('asks a person to compare, again after a long pause, and hides the numbers of somebody else', function (): void {
        ($this->connect)($this->case, $this->monitor);
        ($this->send)();
        $link = ($this->file)()['links'][0];
        expect($link['sure'])->toBeFalse();
        ($this->as)(MO_NURSE)->post("/centre/theatre/{$this->case}/numbers/{$link['id']}/same", ['same' => true])->assertSessionHas('message.kind', 'done');
        $this->travel(9)->minutes();
        ($this->send)();
        expect(($this->file)()['links'][0]['sure'])->toBeTrue();
        $this->travel(11)->minutes();
        ($this->send)();
        expect(($this->file)()['links'][0]['sure'])->toBeFalse();
        ($this->as)(MO_NURSE)->post("/centre/theatre/{$this->case}/numbers/{$link['id']}/same", ['same' => false])->assertSessionHas('message.kind', 'stopped');
        $file = ($this->file)();
        expect($file['signs'])->toBe([])->and($file['gaps'])->toBe([])->and($file['links'][0]['wrong'])->toBeTrue()->and(($this->kept)())->toBe(3);
    });

    it('shows a gap as a gap, and says which sign has stopped', function (): void {
        ($this->connect)($this->case, $this->monitor);

        foreach (range(1, 4) as $n) {
            $this->travel(1)->minutes();
            ($this->send)([['HR', '7'.$n, '/min'], ...($n === 1 ? [['SAT', '98', '%']] : [])]);
        }

        $this->travel(1)->minutes();
        ($this->send)();
        $file = ($this->file)();
        expect($file['gaps'])->toBe([])->and($file['links'][0])->toMatchArray(['quiet' => 0, 'missing' => ['Oxygen in the blood']]);
        $this->travel(7)->minutes();
        expect(($this->file)()['gaps'])->toBe([['from' => '2027-09-09 10:05', 'till' => '2027-09-09 10:12', 'minutes' => 7, 'open' => true, 'monitor' => 'Blue']])->and(($this->file)()['links'][0]['quiet'])->toBe(7);
        ($this->send)();
        expect(($this->file)()['gaps'][0])->toMatchArray(['open' => false, 'minutes' => 7])->and(($this->list)()['chart']['without'][13])->toBe(7)->and(($this->list)()['chart']['with'][13])->toBe(5);
    });
});

describe('by hand', function (): void {
    it('takes typed numbers, now or from the paper, and never twice', function (): void {
        $type = fn (array $values, ?string $at = null, ?string $key = null): TestResponse => ($this->as)(MO_NURSE)->post("/centre/theatre/{$this->case}/numbers", ['values' => $values, 'carbon' => 'kPa', 'at' => $at, 'key' => $key ?? ($this->key)()]);
        $type([])->assertSessionHasErrors('values');
        $type(['pulse' => '700'])->assertSessionHasErrors('values.pulse');
        $type(['pulse' => 'x'])->assertSessionHasErrors('values.pulse');
        $type(['upper' => '80', 'lower' => '120'])->assertSessionHasErrors('values.lower');
        $type(['pulse' => '70'], '2027-09-09 10:30')->assertSessionHas('message.kind', 'stopped');
        $key = ($this->key)();
        $type(['pulse' => '70', 'carbon' => '4,8', 'oxygen' => ''], '2027-09-09 09:30', $key)->assertSessionHas('message.kind', 'done');
        $type(['pulse' => '71'], null, $key);
        $file = ($this->file)();
        expect($file['typed'])->toHaveCount(1)->and($file['typed'][0])->toMatchArray(['by' => 'Zodwa', 'written' => '2027-09-09 10:00', 'values' => ['pulse' => ['70', '/min'], 'carbon' => ['4.8', 'kPa']]])
            ->and($file['signs'][0]['points'])->toEqual([['2027-09-09 09:30', 70, 'typed', false]]);
        // In the same minute both stand there. Neither hides the other.
        ($this->connect)($this->case, $this->monitor);
        ($this->send)([['HR', '61', '/min']]);
        $type(['pulse' => '66']);
        expect(array_slice(array_column(($this->file)()['signs'][0]['points'], 1), 1))->toEqual([61, 66]);
    });

    it('crosses out with a reason, and nothing is gone', function (): void {
        ($this->connect)($this->case, $this->monitor);
        $this->travel(1)->minutes();
        ($this->send)([['HR', '72', '/min'], ['SAT', '60', '%']]);
        $cross = fn (array $more): TestResponse => ($this->as)(MO_NURSE)->post("/centre/theatre/{$this->case}/numbers/wrong", ['sign' => 'oxygen', 'since' => '2027-09-09 10:01', 'till' => '2027-09-09 10:01', 'words' => 'Clip fell off', 'key' => ($this->key)(), ...$more]);
        $cross(['words' => ''])->assertSessionHasErrors('words');
        $cross(['till' => '2027-09-09 10:00'])->assertSessionHasErrors('till');
        $cross([])->assertSessionHas('message.kind', 'done');
        $file = ($this->file)();
        expect($file['signs'][0]['points'][0][3])->toBeFalse()->and($file['signs'][1]['points'][0])->toEqual(['2027-09-09 10:01', 60, 'monitor', true]);
        ($this->as)(MO_NURSE)->post("/centre/theatre/{$this->case}/numbers/wrong/{$file['marks'][0]['id']}/undo")->assertSessionHas('message.kind', 'done');
        expect(($this->file)()['signs'][1]['points'][0][3])->toBeFalse()->and(($this->file)()['marks'][0]['undone'])->toBe('Zodwa');
    });
});

describe('the list', function (): void {
    it('knows each code once, and only units that fit', function (): void {
        $save = fn (array $codes, bool $compared = true): TestResponse => ($this->as)(MO_BOSS)->post("/centre/theatre/monitors/{$this->monitor}/codes", ['codes' => $codes, 'compared' => $compared]);
        $save($this->codes, false)->assertSessionHasErrors('compared');
        $save([['code' => 'A', 'sign' => 'pulse', 'unit' => '/min'], ['code' => 'B', 'sign' => 'pulse', 'unit' => '/min']])->assertSessionHasErrors('codes.1');
        $save([['code' => 'A', 'sign' => 'pulse', 'unit' => '/min'], ['code' => 'A', 'sign' => '', 'unit' => '']])->assertSessionHasErrors('codes.1');
        $save([['code' => 'A', 'sign' => 'warmth', 'unit' => 'F']])->assertSessionHasErrors('codes.0');
        ($this->as)(MO_BOSS)->post('/centre/theatre/monitors', ['name' => 'blue', 'place' => 'THEATRE 1'])->assertSessionHasErrors('name');
    });

    it('says when a monitor is silent, stopped, or not to be used', function (): void {
        $machine = ($this->in)(fn (): string => CentreMachine::create(['name' => 'Monitor', 'serial' => 'S1', 'serial_plain' => 's1', 'stage' => 'out', 'service_on' => '2027-10-01'])->id);
        ($this->as)(MO_BOSS)->post("/centre/theatre/monitors/{$this->monitor}", ['name' => 'Blue', 'place' => 'Theatre 1', 'machine' => $machine])->assertSessionHasNoErrors();
        expect(($this->list)()['rows'][0])->toMatchArray(['state' => 'never', 'out' => true, 'service' => '2027-10-01']);
        ($this->send)();
        $this->travel(6)->minutes();
        expect(($this->list)()['rows'][0]['state'])->toBe('silent');
        ($this->connect)($this->case, $this->monitor);
        ($this->as)(MO_BOSS)->post("/centre/theatre/monitors/{$this->monitor}/stop")->assertSessionHas('message.kind', 'done');
        expect(($this->list)()['rows'][0]['state'])->toBe('stopped')->and(($this->file)()['links'][0]['ended'])->toBe('The key of the monitor was ended');
        ($this->connect)($this->case, $this->monitor)->assertSessionHas('message.kind', 'stopped');
    });
});

it('opens only for the right people, and only when it is on', function (): void {
    ($this->as)(MO_DESK)->get('/centre/theatre/monitors')->assertForbidden();
    ($this->as)(MO_DESK)->get("/centre/theatre/{$this->case}/numbers")->assertForbidden();
    ($this->connect)($this->case, $this->monitor, by: MO_WARD)->assertForbidden();
    ($this->as)(MO_NURSE)->post("/centre/theatre/monitors/{$this->monitor}/key")->assertForbidden();
    expect(($this->file)(by: MO_WARD))->toMatchArray(['may' => false, 'monitors' => []])->and(($this->list)(MO_NURSE))->toMatchArray(['can' => false, 'machines' => []]);
    Update::query()->where('key', 'monitors')->delete();
    app()->forgetScopedInstances();
    ($this->as)(MO_BOSS)->get('/centre/theatre/monitors')->assertNotFound();
    ($this->as)(MO_BOSS)->get("/centre/theatre/{$this->case}/numbers")->assertNotFound();
    expect(($this->as)(MO_BOSS)->get("/centre/theatre/{$this->case}")->viewData('page')['props']['file']['numbers'])->toBeFalse();
});

it('cannot change or delete a number, reads no number in the database, and one monitor has one patient', function (): void {
    ($this->connect)($this->case, $this->monitor);
    ($this->send)();
    expect(($this->in)(fn (): string => (string) DB::table('monitor_numbers')->value('values')))->not->toContain('72');
    $next = ($this->begin)($this->stay2);

    foreach ([
        fn () => DB::table('monitor_numbers')->update(['at' => now()]), fn () => DB::table('monitor_numbers')->delete(), fn () => DB::table('monitor_links')->update(['case_id' => $next]),
        fn () => MonitorLink::create(['key' => ($this->key)(), 'monitor_id' => $this->monitor, 'case_id' => $next, 'since' => now(), 'made_by' => (string) str()->uuid()]),
    ] as $try) {
        expect(fn () => ($this->in)(fn () => DB::transaction($try)))->toThrow(QueryException::class);
    }
});
