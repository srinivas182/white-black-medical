<?php

declare(strict_types=1);

use App\Activity\Activity;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\DutyDesk;
use App\Wards\Stay;
use App\Wards\StayPlan;
use App\Wards\Ward;
use App\Wards\WardOpening;
use App\Watch\Cell;
use App\Watch\CellTalk;
use App\Watch\NextPlace;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

const WGATE_OWNER = '0821910001';
const WGATE_NURSE = '0821910002';
const WGATE_OTHER = '0821910003';
const WGATE_LEAD = '0821910004';
const WGATE_DOCTOR = '0821910005';
const WGATE_PORTER = '0821910006';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-06 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', WGATE_OWNER, 'hospital');

    foreach (['wards', 'stay-ahead', 'admissions', 'ward-access'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[WGATE_NURSE, 'Grace', ['ward-nurse']], [WGATE_OTHER, 'Fatima', ['ward-nurse']], [WGATE_LEAD, 'Zodwa', ['ward-manager']], [WGATE_DOCTOR, 'Themba', ['doctor-and-solo-gp']], [WGATE_PORTER, 'Pam', ['porter-cleaning-and-kitchen']]] as [$phone, $name, $roles]) {
            app(Team::class)->invite(Phone::from($phone), $name, $roles, $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $this->staff = StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [$m->name => $m->id])->all();
        $day = app(DutyDesk::class)->shift('Day', '07:00', '19:00', $owner);

        foreach (['A' => ['Nomvula', 'Sibiya', '1983-02-25', 'Grace'], 'B' => ['Hendrik', 'Smit', '1951-03-09', 'Fatima']] as $ward => [$first, $last, $born, $nurse]) {
            $w = Ward::create(['name' => "Ward {$ward}"]);
            $patient = app(PatientBook::class)->register(new PatientDetails($first, $last, $born, 'female', 'none', null, '+2782191100'.ord($ward), 'cash', null, 'yes'), [], 40, $owner);
            $stay = Stay::create(['number' => ord($ward), 'patient_id' => $patient->id, 'why' => 'A secret reason', 'state' => 'in', 'asked_by' => $owner->id, 'asked_at' => now()->subDay(), 'in_at' => now()->subDay(), 'key' => (string) str()->uuid()]);
            BedTime::create(['stay_id' => $stay->id, 'bed_id' => Bed::create(['ward_id' => $w->id, 'name' => '1'])->id, 'from_at' => now()->subDay(), 'given_by' => $owner->id, 'patient_id' => $patient->id]);
            app(DutyDesk::class)->plan($w->id, $day->id, '2027-09-06', $this->staff[$nurse], false, Country::of('ZA'), $owner);
            $this->{"ward{$ward}"} = $w->id;
            $this->{"patient{$ward}"} = $patient->id;
            $this->{"stay{$ward}"} = $stay->id;
        }
    });
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/beds/access');
    $this->rule = fn (array $more = [], string $by = WGATE_OWNER) => ($this->as)($by)->post('/centre/beds/access', ['on' => true, 'before' => 30, 'after' => 60, 'open' => 90, 'always' => ['centre-owner', 'ward-manager'], 'words' => 'The clinical lead', ...$more]);
    $this->door = fn (string $phone, string $path) => ($this->as)($phone)->get($path)->assertOk()->viewData('page')['component'];
    $this->open = fn (string $phone, string $patient, string $why = 'Called for help there') => ($this->as)($phone)->post('/centre/beds/openings', ['patient' => $patient, 'why' => $why]);
});

describe('the rule of the hospital', function (): void {
    it('changes nothing before the hospital turns it on, and nothing after it turns it off', function (): void {
        expect(($this->door)(WGATE_NURSE, "/centre/stays/{$this->stayB}"))->toBe('centre/Stay');
        ($this->rule)()->assertSessionHas('message.kind', 'done');
        expect(($this->door)(WGATE_NURSE, "/centre/stays/{$this->stayB}"))->toBe('centre/WardDoor');
        ($this->rule)(['on' => false])->assertSessionHas('message.kind', 'done');
        expect(($this->door)(WGATE_NURSE, "/centre/stays/{$this->stayB}"))->toBe('centre/Stay');
    });

    it('is not there when the function is off, also with a rule', function (): void {
        ($this->rule)();
        Update::query()->whereKey('ward-access')->delete();
        app()->forgetScopedInstances();
        expect(($this->door)(WGATE_NURSE, "/centre/stays/{$this->stayB}"))->toBe('centre/Stay');
        ($this->as)(WGATE_OWNER)->get('/centre/beds/access')->assertNotFound();
        ($this->rule)()->assertNotFound();
        ($this->open)(WGATE_NURSE, $this->patientB)->assertNotFound();
    });

    it('is written by the owner, with a role that sees everything and who decided it', function (): void {
        ($this->rule)(by: WGATE_LEAD)->assertForbidden();
        ($this->rule)(['always' => []])->assertSessionHas('message.kind', 'stopped');
        ($this->rule)(['words' => ''])->assertSessionHasErrors('words');
        ($this->rule)(['always' => ['wizard']])->assertSessionHasErrors('always.0');
        ($this->rule)(['before' => 721])->assertSessionHasErrors('before');
        expect(($this->in)(fn (): int => DB::table('ward_access_rules')->count()))->toBe(0);
    });

    it('keeps every rule as it was', function (): void {
        ($this->rule)();
        expect(fn () => ($this->in)(fn () => DB::table('ward_access_rules')->update(['after_minutes' => 700])))->toThrow(QueryException::class);
        expect(fn () => ($this->in)(fn () => DB::table('ward_openings')->delete()))->toThrow(QueryException::class);
    });
});

describe('the door of a ward', function (): void {
    beforeEach(fn () => ($this->rule)());

    it('opens the own ward during the shift, a while before and a while after', function (): void {
        $sees = function (string $time): string {
            $this->travelTo(new DateTimeImmutable("2027-09-06 {$time}", new DateTimeZone('Africa/Johannesburg')));

            return ($this->door)(WGATE_NURSE, "/centre/stays/{$this->stayA}");
        };
        expect(array_map($sees, ['06:29', '06:31', '12:00', '19:59', '20:01']))->toBe(['centre/WardDoor', 'centre/Stay', 'centre/Stay', 'centre/Stay', 'centre/WardDoor']);
    });

    it('says the ward and no name', function (): void {
        ($this->as)(WGATE_NURSE)->get("/centre/stays/{$this->stayB}")->assertOk()->assertDontSee('Hendrik')->assertDontSee('Smit')->assertDontSee('secret')
            ->assertInertia(fn (AssertableInertia $p) => $p->component('centre/WardDoor')->where('door.ward', 'Ward B')->where('door.mine', ['Ward A'])->where('door.minutes', 90));
    });

    it('goes with the patient to the next ward', function (): void {
        ($this->in)(function (): void {
            BedTime::query()->where('stay_id', $this->stayB)->update(['until_at' => now()->subMinute()]);
            BedTime::create(['stay_id' => $this->stayB, 'bed_id' => Bed::create(['ward_id' => $this->wardA, 'name' => '2'])->id, 'from_at' => now(), 'given_by' => $this->staff['Zodwa'], 'patient_id' => $this->patientB]);
        });
        expect(($this->door)(WGATE_NURSE, "/centre/stays/{$this->stayB}"))->toBe('centre/Stay')->and(($this->door)(WGATE_OTHER, "/centre/stays/{$this->stayB}"))->toBe('centre/WardDoor');
    });

    it('never closes for the roles that the hospital chose', function (): void {
        expect(($this->door)(WGATE_LEAD, "/centre/stays/{$this->stayB}"))->toBe('centre/Stay')->and(($this->door)(WGATE_OWNER, "/centre/stays/{$this->stayA}"))->toBe('centre/Stay');
    });

    it('stands before the file, the story and the app too', function (): void {
        // A doctor without a shift, whom the hospital did not name.
        foreach (["/centre/patients/{$this->patientA}", "/centre/patients/{$this->patientA}/story"] as $path) {
            expect(($this->door)(WGATE_DOCTOR, $path))->toBe('centre/WardDoor');
        }

        ($this->as)(WGATE_DOCTOR)->post("/centre/patients/{$this->patientA}/notes", [])->assertSessionHas('message.title', 'Another ward');
        $t = Account::forPhone(Phone::from(WGATE_DOCTOR))->createToken('phone');
        $t->accessToken->forceFill(['second_step_at' => now(), 'door_open' => true])->save();
        $token = $t->plainTextToken;
        app('auth')->forgetGuards();
        $reply = $this->flushSession()->withToken($token)->getJson("/api/v1/centres/{$this->centre->id}/patients/{$this->patientA}/story");
        expect($reply->status())->toBe(403)->and($reply->json('code'))->toBe('other_ward')->and($reply->getContent())->not->toContain('Nomvula');
    });

    it('leaves people alone who are on no ward', function (): void {
        ($this->in)(fn () => BedTime::query()->where('stay_id', $this->stayA)->update(['until_at' => now()]));
        ($this->in)(fn () => Stay::query()->whereKey($this->stayA)->update(['state' => 'gone', 'ended_at' => now()]));
        expect(($this->door)(WGATE_DOCTOR, "/centre/patients/{$this->patientA}"))->not->toBe('centre/WardDoor')
            // The stay itself belongs to the ward, also afterwards.
            ->and(($this->door)(WGATE_DOCTOR, "/centre/stays/{$this->stayA}"))->toBe('centre/WardDoor');
    });

    it('shows names only on the own ward, and counts the others', function (): void {
        $names = fn (string $by): array => collect(($this->as)($by)->get('/centre/beds?names=1')->viewData('page')['props']['board']['wards'])->flatMap(fn (array $w): array => array_column($w['beds'], 'stay'))->pluck('name')->all();
        expect($names(WGATE_NURSE))->toBe(['Nomvula Sibiya', null])->and($names(WGATE_LEAD))->toBe(['Nomvula Sibiya', 'Hendrik Smit']);
        $page = ($this->as)(WGATE_NURSE)->get('/centre/beds/admissions')->assertOk()->assertDontSee('Hendrik')->viewData('page')['props']['board'];
        expect(array_column($page['rows'], 'name'))->toBe(['Nomvula Sibiya'])->and($page['elsewhere'])->toBe(1);
        $all = ($this->as)(WGATE_LEAD)->get('/centre/beds/admissions')->viewData('page')['props']['board'];
        expect($all['rows'])->toHaveCount(2)->and($all['elsewhere'])->toBe(0);
    });

    it('closes a planned day of another ward, and shows one without a ward', function (): void {
        $plan = fn (?string $ward): string => ($this->in)(fn (): string => StayPlan::create(['patient_id' => $this->patientB, 'ward_id' => $ward, 'day' => '2027-09-09', 'time' => '08:00', 'why' => 'Come early', 'made_by' => $this->staff['Zodwa'], 'key' => (string) str()->uuid()])->id);
        $b = $plan($this->wardB);
        expect(($this->door)(WGATE_NURSE, "/centre/coming/{$b}"))->toBe('centre/WardDoor');
        ($this->as)(WGATE_NURSE)->get('/centre/beds/coming')->assertInertia(fn (AssertableInertia $p) => $p->where('board.elsewhere', 1)->where('board.rows', []));
        ($this->in)(fn () => StayPlan::query()->whereKey($b)->update(['state' => 'off']));
        $plan(null);
        ($this->as)(WGATE_NURSE)->get('/centre/beds/coming')->assertInertia(fn (AssertableInertia $p) => $p->where('board.elsewhere', 0)->has('board.rows', 1));
    });
});

describe('I need it now', function (): void {
    beforeEach(fn () => ($this->rule)());

    it('opens at once with a reason, for as long as the hospital wrote', function (): void {
        ($this->door)(WGATE_NURSE, "/centre/stays/{$this->stayB}");
        ($this->open)(WGATE_NURSE, $this->patientB, '')->assertSessionHasErrors('why');
        ($this->open)(WGATE_NURSE, $this->patientB)->assertRedirect("/centre/stays/{$this->stayB}");
        ($this->as)(WGATE_NURSE)->get("/centre/stays/{$this->stayB}")->assertInertia(fn (AssertableInertia $p) => $p->component('centre/Stay'));
        // Twice is once.
        ($this->open)(WGATE_NURSE, $this->patientB);
        ($this->in)(function (): void {
            $o = WardOpening::query()->sole();
            expect($o->why)->toBe('Called for help there')->and($o->ward_id)->toBe($this->wardB)->and($o->until_at->diffInMinutes($o->created_at, true))->toBe(90.0)
                ->and(DB::table('ward_openings')->value('why'))->not->toContain('help')
                ->and(Activity::query()->where('action', 'ward.opened')->sole()->patient_id)->toBe($this->patientB);
        });
        // Only this person, and only so long.
        expect(($this->door)(WGATE_OTHER, "/centre/stays/{$this->stayA}"))->toBe('centre/WardDoor');
        $this->travel(91)->minutes();
        expect(($this->door)(WGATE_NURSE, "/centre/stays/{$this->stayB}"))->toBe('centre/WardDoor');
    });

    it('brings the person back to the page behind the door', function (): void {
        $all = at($this, WGATE_NURSE, $this->centre);
        $all->get("/centre/stays/{$this->stayB}")->assertSessionHas('ward_door', "/centre/stays/{$this->stayB}");
        $all->withSession(['ward_door' => "/centre/stays/{$this->stayB}"])->post('/centre/beds/openings', ['patient' => $this->patientB, 'why' => 'Called for help'])->assertRedirect("/centre/stays/{$this->stayB}");
        // An address from outside is never followed.
        $all->withSession(['ward_door' => '//bad.example/centre/'])->post('/centre/beds/openings', ['patient' => $this->patientB, 'why' => 'Called for help'])->assertRedirect('/centre/beds');
    });

    it('gives nothing to somebody whose role opens no patients', function (): void {
        ($this->open)(WGATE_PORTER, $this->patientB)->assertForbidden();
        ($this->as)(WGATE_PORTER)->get("/centre/stays/{$this->stayB}");
        expect(($this->in)(fn (): int => WardOpening::query()->count()))->toBe(0);
    });

    it('waits until another person has looked at it, once', function (): void {
        ($this->open)(WGATE_NURSE, $this->patientB);
        $id = ($this->in)(fn (): string => WardOpening::query()->sole()->id);
        $look = fn (string $by, array $what) => ($this->as)($by)->post("/centre/beds/openings/{$id}", $what);
        $look(WGATE_NURSE, ['right' => true])->assertForbidden();
        ($this->as)(WGATE_LEAD)->get('/centre/beds/access')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('page.rows.0.why', 'Called for help there')->where('page.rows.0.look', null)->where('page.can.set', false));
        $look(WGATE_LEAD, ['right' => false])->assertSessionHas('message.kind', 'stopped');
        $look(WGATE_LEAD, ['right' => false, 'words' => 'We talk tomorrow'])->assertSessionHas('message.kind', 'done');
        $look(WGATE_OWNER, ['right' => true])->assertSessionHas('message.kind', 'stopped');
        expect(($this->in)(fn (): int => Activity::query()->where('action', 'ward.look_wrong')->count()))->toBe(1);
    });

    it('lets nobody look at the own opening', function (): void {
        ($this->rule)(['always' => ['centre-owner']]);
        ($this->open)(WGATE_LEAD, $this->patientB);
        $id = ($this->in)(fn (): string => WardOpening::query()->sole()->id);
        ($this->as)(WGATE_LEAD)->post("/centre/beds/openings/{$id}", ['right' => true])->assertSessionHas('message.kind', 'stopped');
        expect(($this->in)(fn (): int => DB::table('ward_opening_looks')->count()))->toBe(0);
    });
});

describe('the size of a band', function (): void {
    beforeEach(function (): void {
        $this->save = fn (array $more = [], string $by = WGATE_OWNER) => ($this->as)($by)->post('/centre/beds/bands/setup', ['kind' => 'roll', 'width' => 25, 'length' => 279, 'margin' => 2, 'code' => 'square', 'turned' => false, 'printer' => '', ...$more]);
        $this->css = fn (): string => (string) ($this->as)(WGATE_OWNER)->get('/centre/beds/bands/size.css')->assertOk()->assertHeader('Content-Type', 'text/css; charset=utf-8')->getContent();
    });

    it('is the strip of before until the hospital writes its own', function (): void {
        expect(($this->css)())->toContain('width: 250mm; height: 25mm')->toContain('size: landscape');
        ($this->save)()->assertSessionHas('message.kind', 'done');
        expect(($this->css)())->toContain('@page { size: 279mm 25mm; margin: 0; }')->toContain('width: 279mm; height: 25mm')->not->toContain('rotate');
        ($this->save)(['turned' => true]);
        expect(($this->css)())->toContain('@page { size: 25mm 279mm; margin: 0; }')->toContain('rotate(90deg)');
    });

    it('refuses a size that no code fits on', function (): void {
        ($this->save)(['width' => 15, 'margin' => 3])->assertSessionHas('message.kind', 'stopped');
        ($this->save)(['width' => 11])->assertSessionHasErrors('width');
        ($this->save)(['length' => 301])->assertSessionHasErrors('length');
        ($this->save)(by: WGATE_NURSE)->assertForbidden();
    });

    it('is tested by scanning, and has to be tested again with another size', function (): void {
        $scan = fn (string $code) => ($this->as)(WGATE_OWNER)->post('/centre/beds/bands/test', ['code' => $code]);
        $tested = fn (): mixed => ($this->as)(WGATE_OWNER)->get('/centre/beds/bands/setup')->viewData('page')['props']['page']['tested'];
        $scan('0123456789')->assertSessionHas('message.kind', 'stopped');
        ($this->save)();
        $scan('9999999999')->assertSessionHas('message.kind', 'stopped');
        expect($tested())->toBeNull();
        $scan("0123 456 789\n")->assertSessionHas('message.kind', 'done');
        expect($tested())->toBe('2027-09-06 10:00');
        ($this->save)(['width' => 19]);
        expect($tested())->toBeNull();
        ($this->as)(WGATE_OWNER)->get('/centre/beds/bands/test')->assertOk()->assertSee('TEST, not a patient')->assertDontSee('Nomvula');
    });
});

describe('a cell for one group', function (): void {
    beforeEach(function (): void {
        $this->promise = fn (?string $name, string $why = 'Contract of August') => at($this, '0820000001')->from('/hq/cells')->post('/hq/cells/group', ['name' => $name, 'why' => $why]);
        $this->heard = fn (string $name, ?string $only): Cell => Cell::create(['name' => $name, 'title' => ucfirst($name), 'address' => "https://{$name}.example", 'secret' => str_repeat('ab', 32), 'said_at' => now(), 'seen_at' => now(), 'report' => [...app(CellTalk::class)->own(), 'used' => 0, 'room' => 1000, 'backup' => now()->subHour()->getTimestamp(), 'only' => $only]]);
        $this->new = fn (array $more = []) => at($this, '0820000001')->from('/hq/centres')->post('/hq/centres', ['name' => 'Peak Hospital', 'package' => 'hospital', 'owner_name' => 'Thandi', 'owner_phone' => '0821919999', ...$more]);
    });

    it('can only be promised as long as nobody is inside', function (): void {
        ($this->promise)('Mountain Hospitals')->assertSessionHas('message.kind', 'stopped');
        expect(DB::table('cell_groups')->count())->toBe(0);
        Centre::query()->update(['cell' => 'za-9']);
        ($this->promise)('Mountain Hospitals', '')->assertSessionHasErrors('why');
        ($this->promise)('Mountain Hospitals')->assertSessionHas('message.kind', 'done');
        expect(app(CellTalk::class)->own()['only'])->toBe('Mountain Hospitals');
        // Others never, also not with a yes.
        ($this->new)(['here' => true])->assertSessionHasErrors('here');
        ($this->new)(['here' => true, 'group' => 'Valley Hospitals'])->assertSessionHasErrors('here');
        ($this->new)(['group' => 'mountain hospitals'])->assertSessionHasNoErrors()->assertSessionHas('message.kind', 'done');
        ($this->promise)(null)->assertSessionHas('message.kind', 'stopped');
    });

    it('is where centres of the group go, and nobody else', function (): void {
        ($this->heard)('za-m', 'Mountain Hospitals');
        $place = app(NextPlace::class);
        expect($place->find()['cell'])->toBe('za-1')->and(array_column($place->find()['not'], 'why', 'title'))->toBe(['Za-m' => 'Only for Mountain Hospitals'])
            ->and($place->find('Mountain Hospitals')['cell'])->toBe('za-m')->and($place->find('Mountain Hospitals')['never'])->toBeFalse()
            ->and(array_column($place->groups(), 'name'))->toBe(['Mountain Hospitals']);
        ($this->new)(['group' => 'Mountain Hospitals'])->assertSessionHasErrors('here');
    });

    it('is set by a super admin only', function (): void {
        hqMember('hq-support', '0820000072');
        at($this, '0820000072')->post('/hq/cells/group', ['name' => 'X group', 'why' => 'Because of it'])->assertForbidden();
        expect(HqMember::query()->count())->toBe(2);
    });
});

it('has a demo with a nurse who is on Ward A at any hour', function (): void {
    foreach (['2027-09-06 03:00' => '1', '2027-09-06 12:00' => '2', '2027-09-06 23:00' => '3'] as $time => $n) {
        $this->travelTo(new DateTimeImmutable($time, new DateTimeZone('Africa/Johannesburg')));
        $phone = "082191010{$n}";
        $this->artisan('demo:centre', ['phone' => "082191011{$n}", 'name' => "Demo hospital {$n}", '--beds' => '', '--coming' => '', '--access' => $phone])->assertSuccessful();
        $demo = Centre::query()->where('name', "Demo hospital {$n}")->sole();
        at($this, $phone, $demo)->get('/centre/beds/admissions')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('board.elsewhere', fn (int $many): bool => $many > 0));
        at($this, "082191011{$n}", $demo)->get('/centre/beds/access')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('page.rule.on', true)->has('page.rows', 6));
        app()->forgetScopedInstances();
        [$out] = app(CentreContext::class)->run($demo->id, fn (): array => [Stay::query()->whereIn('id', BedTime::query()->whereNull('until_at')->whereIn('bed_id', Bed::query()->whereIn('ward_id', Ward::query()->where('name', 'Ward A')->select('id'))->select('id'))->select('stay_id'))->value('id')]);
        at($this, $phone, $demo)->get("/centre/stays/{$out}")->assertInertia(fn (AssertableInertia $p) => $p->component('centre/Stay'));
    }
});
