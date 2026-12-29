<?php

declare(strict_types=1);

use App\Activity\Activity;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Identity\Phone;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Wards\Bed;
use App\Wards\BedCleaning;
use App\Wards\BedHold;
use App\Wards\BedMark;
use App\Wards\BedTime;
use App\Wards\Stay;
use App\Wards\StayPlan;
use App\Wards\Ward;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

const BBOARD_OWNER = '0821920001';
const BBOARD_GIVER = '0821920002';
const BBOARD_CLEANER = '0821920003';
const BBOARD_DOCTOR = '0821920004';
const BBOARD_SECOND = '0821920005';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-06 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', BBOARD_OWNER, 'hospital');

    foreach (['wards', 'stay-ahead', 'bed-board'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[BBOARD_GIVER, 'Zodwa', ['bed-manager']], [BBOARD_CLEANER, 'Patience', ['porter-cleaning-and-kitchen']], [BBOARD_DOCTOR, 'Themba', ['ward-doctor']], [BBOARD_SECOND, 'Kabelo', ['porter-cleaning-and-kitchen']]] as [$phone, $name, $roles]) {
            app(Team::class)->invite(Phone::from($phone), $name, $roles, $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $this->staff = StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [$m->name => $m->id])->all();
        $ward = Ward::create(['name' => 'Ward A']);
        $this->beds = collect(['1', '2', '3'])->mapWithKeys(fn (string $n): array => [$n => Bed::create(['ward_id' => $ward->id, 'name' => $n])->id])->all();
        $this->people = collect([['Nomvula', 'Sibiya', '1983-02-25'], ['Hendrik', 'Smit', '1951-03-09']])->map(fn (array $p, int $i): string => app(PatientBook::class)->register(new PatientDetails($p[0], $p[1], $p[2], 'female', 'none', null, "+2782192100{$i}", 'cash', null, 'yes'), [], 40, $owner)->id)->all();
    });
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/beds');
    $this->stay = fn (int $who = 0): string => ($this->in)(fn (): string => Stay::create(['number' => (int) Stay::query()->max('number') + 1, 'patient_id' => $this->people[$who], 'why' => 'A secret reason', 'asked_by' => $this->staff['Themba'], 'asked_at' => now()->subMinutes(30), 'key' => (string) str()->uuid()])->id);
    $this->plan = fn (int $who = 1, string $day = '2027-09-08'): string => ($this->in)(fn (): string => StayPlan::create(['patient_id' => $this->people[$who], 'day' => $day, 'why' => 'Planned', 'made_by' => $this->staff['Themba'], 'key' => (string) str()->uuid()])->id);
    $this->give = fn (string $stay, string $bed, array $more = []) => ($this->as)(BBOARD_GIVER)->post("/centre/stays/{$stay}/bed", ['bed' => $this->beds[$bed], ...$more]);
    $this->hold = fn (string $plan, string $bed, bool $now = false) => ($this->as)(BBOARD_GIVER)->post("/centre/coming/{$plan}/hold", ['bed' => $this->beds[$bed], 'at_once' => $now]);
    $this->state = fn (string $phone, string $bed, string $state, array $more = []) => ($this->as)($phone)->post("/centre/beds/{$this->beds[$bed]}/state", ['state' => $state, ...$more]);
    $this->list = fn (string $phone = BBOARD_CLEANER): array => ($this->as)($phone)->get('/centre/beds/clean')->assertOk()->viewData('page')['props']['clean'];
});

it('is off until it is turned on, and the old way goes on', function (): void {
    Update::query()->whereKey('bed-board')->delete();
    app()->forgetScopedInstances();
    $stay = ($this->stay)();
    ($this->as)(BBOARD_GIVER)->get('/centre/beds')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('board.live', null));
    ($this->as)(BBOARD_GIVER)->get("/centre/stays/{$stay}")->assertInertia(fn (AssertableInertia $p) => $p->where('stay.find', null)->has('stay.free', 1));
    ($this->as)(BBOARD_CLEANER)->get('/centre/beds/clean')->assertNotFound();
    ($this->hold)(($this->plan)(), '1')->assertNotFound();
    // A bed that was held before does not hold any more.
    ($this->in)(fn () => BedHold::create(['bed_id' => $this->beds['1'], 'plan_id' => StayPlan::query()->sole()->id, 'at_once' => true, 'made_by' => $this->staff['Zodwa']]));
    ($this->give)($stay, '1')->assertSessionHas('message.kind', 'done');
});

describe('cleaning', function (): void {
    it('goes from empty to clean with a name and the minutes', function (): void {
        $stay = ($this->stay)();
        ($this->give)($stay, '1');
        ($this->in)(fn () => Stay::query()->whereKey($stay)->update(['ready_at' => now(), 'ready_by' => $this->staff['Themba']]));
        ($this->as)(BBOARD_GIVER)->post("/centre/stays/{$stay}/end", ['way' => 'home']);
        $this->travel(10)->minutes();
        expect(($this->list)()['rows'])->toHaveCount(1)->and(($this->list)()['rows'][0])->toMatchArray(['ward' => 'Ward A', 'name' => '1', 'minutes' => 10, 'by' => null]);
        ($this->as)(BBOARD_CLEANER)->post("/centre/beds/{$this->beds['1']}/begin")->assertSessionHas('message.kind', 'done');
        $this->travel(20)->minutes();
        expect(($this->list)()['rows'][0])->toMatchArray(['minutes' => 30, 'by' => 'Patience', 'mine' => true, 'began' => 20])->and(($this->list)(BBOARD_SECOND)['rows'][0]['mine'])->toBeFalse();
        ($this->state)(BBOARD_CLEANER, '1', 'open')->assertSessionHas('message.kind', 'done');
        expect(($this->list)())->toMatchArray(['rows' => [], 'done' => ['all' => 1, 'mine' => 1, 'middle' => 30]])->and(array_slice(($this->list)()['chart'], -1))->toBe([30]);
    });

    it('never shows who lay there', function (): void {
        $stay = ($this->stay)();
        ($this->give)($stay, '1');
        ($this->as)(BBOARD_GIVER)->post("/centre/stays/{$stay}/end", ['way' => 'home', 'words' => 'Wanted to go']);
        ($this->stay)(1);
        ($this->as)(BBOARD_CLEANER)->get('/centre/beds/clean')->assertOk()->assertDontSee('Nomvula')->assertDontSee('Hendrik')->assertDontSee('secret')->assertInertia(fn (AssertableInertia $p) => $p->where('clean.waits', 1));
        ($this->as)(BBOARD_DOCTOR)->get('/centre/beds/clean')->assertForbidden();
    });

    it('counts also when nobody said that it began, and lets a second person take over', function (): void {
        ($this->state)(BBOARD_CLEANER, '2', 'cleaning');
        $this->travel(15)->minutes();
        ($this->as)(BBOARD_CLEANER)->post("/centre/beds/{$this->beds['2']}/begin");
        $this->travel(5)->minutes();
        ($this->as)(BBOARD_SECOND)->post("/centre/beds/{$this->beds['2']}/begin");
        expect(($this->list)(BBOARD_SECOND)['rows'][0])->toMatchArray(['by' => 'Kabelo', 'mine' => true, 'began' => 5]);
        ($this->state)(BBOARD_CLEANER, '3', 'cleaning');
        $this->travel(7)->minutes();
        ($this->state)(BBOARD_GIVER, '3', 'open');
        ($this->in)(fn () => expect(BedCleaning::query()->where('bed_id', $this->beds['3'])->sole())->started_at->toBeNull()->clean->toBeTrue()->and(BedCleaning::query()->count())->toBe(2));
    });

    it('does not count a bed that turned out broken', function (): void {
        ($this->state)(BBOARD_CLEANER, '2', 'cleaning');
        $this->travel(15)->minutes();
        ($this->state)(BBOARD_CLEANER, '2', 'repair', ['why' => 'The wheel']);
        expect(($this->list)()['done']['all'])->toBe(0);
        ($this->as)(BBOARD_CLEANER)->post("/centre/beds/{$this->beds['2']}/begin")->assertSessionHas('message.kind', 'stopped');
        ($this->in)(fn () => expect(BedCleaning::query()->sole()->clean)->toBeFalse());
    });

    it('puts the bed first that somebody needs, and forgets it when it is clean', function (): void {
        foreach (['1', '2', '3'] as $i => $n) {
            ($this->state)(BBOARD_CLEANER, $n, 'cleaning');
            $this->travel(5)->minutes();
        }

        ($this->hold)(($this->plan)(1, '2027-09-06'), '2');
        ($this->as)(BBOARD_CLEANER)->post("/centre/beds/{$this->beds['3']}/first", ['first' => true])->assertForbidden();
        ($this->as)(BBOARD_GIVER)->post("/centre/beds/{$this->beds['3']}/first", ['first' => true, 'words' => 'Blue bucket'])->assertSessionHas('message.kind', 'done');
        expect(array_column(($this->list)()['rows'], 'name'))->toBe(['3', '2', '1'])->and(($this->list)()['rows'][0]['words'])->toBe('Blue bucket')->and(($this->list)()['rows'][1]['today'])->toBeTrue();
        ($this->state)(BBOARD_CLEANER, '3', 'open');
        ($this->state)(BBOARD_CLEANER, '3', 'cleaning');
        expect(collect(($this->list)()['rows'])->firstWhere('name', '3'))->toMatchArray(['first' => false, 'words' => '']);
    });

    it('calls a bed late only by the number of the hospital', function (): void {
        ($this->state)(BBOARD_CLEANER, '1', 'cleaning');
        $this->travel(5)->hours();
        expect(($this->list)()['rows'][0]['late'])->toBeFalse();
        $aim = fn (string $by, ?int $n) => ($this->as)($by)->post('/centre/beds/aim', ['minutes' => $n]);
        $aim(BBOARD_CLEANER, 60)->assertForbidden();
        $aim(BBOARD_OWNER, 4)->assertSessionHasErrors('minutes');
        $aim(BBOARD_OWNER, 60);
        expect(($this->list)())->aim->toBe(60)->rows->{0}->late->toBeTrue();
        $aim(BBOARD_OWNER, null);
        expect(($this->list)()['rows'][0]['late'])->toBeFalse()->and(fn () => ($this->in)(fn () => DB::table('cleaning_aims')->update(['minutes' => 1])))->toThrow(QueryException::class);
    });
});

describe('what a bed has', function (): void {
    it('is written by the hospital, and sorts the beds for a person', function (): void {
        ($this->as)(BBOARD_GIVER)->post('/centre/beds/marks', ['name' => 'Oxygen'])->assertSessionHas('message.kind', 'done');
        ($this->as)(BBOARD_GIVER)->post('/centre/beds/marks', ['name' => 'oxygen'])->assertSessionHas('message.kind', 'stopped');
        ($this->as)(BBOARD_DOCTOR)->post('/centre/beds/marks', ['name' => 'Window'])->assertForbidden();
        $mark = ($this->in)(fn (): string => BedMark::query()->sole()->id);
        ($this->as)(BBOARD_GIVER)->post("/centre/beds/marks/{$mark}", ['beds' => [$this->beds['1'], $this->beds['3']]]);
        ($this->as)(BBOARD_GIVER)->post("/centre/beds/marks/{$mark}", ['beds' => [$this->beds['3']]])->assertSessionHas('message.text', '1 bed has it.');
        $stay = ($this->stay)();
        ($this->as)(BBOARD_CLEANER)->post("/centre/stays/{$stay}/wishes", ['wishes' => [$mark]])->assertForbidden();
        // A word that nobody knows is left out.
        ($this->as)(BBOARD_DOCTOR)->post("/centre/stays/{$stay}/wishes", ['wishes' => [$mark, (string) str()->uuid()]])->assertSessionHas('message.kind', 'done');
        $find = ($this->as)(BBOARD_GIVER)->get("/centre/stays/{$stay}")->viewData('page')['props']['stay']['find'];
        expect($find['wishes'])->toBe([$mark])->and(array_column($find['beds'], 'marks', 'name'))->toBe(['1' => [], '2' => [], '3' => [$mark]]);
        // It only advises: any free bed can be given.
        ($this->give)($stay, '1')->assertSessionHas('message.kind', 'done');
        ($this->as)(BBOARD_GIVER)->post("/centre/beds/marks/{$mark}/off");
        expect(($this->as)(BBOARD_GIVER)->get('/centre/beds')->viewData('page')['props']['board']['live']['marks'])->toBe([]);
    });

    it('goes with a planned person into the stay', function (): void {
        ($this->as)(BBOARD_GIVER)->post('/centre/beds/marks', ['name' => 'Oxygen']);
        $mark = ($this->in)(fn (): string => BedMark::query()->sole()->id);
        $plan = ($this->plan)(1, '2027-09-06');
        ($this->as)(BBOARD_DOCTOR)->post("/centre/coming/{$plan}/wishes", ['wishes' => [$mark]])->assertSessionHas('message.kind', 'done');
        ($this->as)(BBOARD_GIVER)->post("/centre/coming/{$plan}/here");
        expect(($this->in)(fn (): array => Stay::query()->sole()->wishes))->toBe([$mark]);
    });
});

describe('a bed that is held', function (): void {
    it('stays free until the day, and then needs a reason to go to somebody else', function (): void {
        ($this->hold)(($this->plan)(), '1')->assertSessionHas('message.kind', 'done');
        $stay = ($this->stay)();
        // Two days before, anybody can lie there.
        ($this->give)($stay, '1')->assertSessionHas('message.kind', 'done');
        ($this->give)($stay, '2', ['why' => 'Quieter there']);
        ($this->state)(BBOARD_CLEANER, '1', 'open');
        $this->travelTo(new DateTimeImmutable('2027-09-08 07:00', new DateTimeZone('Africa/Johannesburg')));
        ($this->give)($stay, '1', ['why' => 'Back again'])->assertSessionHas('message.kind', 'stopped');
        ($this->in)(fn () => expect(BedTime::query()->whereNull('until_at')->sole()->bed_id)->toBe($this->beds['2'])->and(BedHold::query()->sole()->ended_at)->toBeNull());
        ($this->give)($stay, '1', ['why' => 'Back again', 'over' => 'An emergency came'])->assertSessionHas('message.kind', 'done');
        ($this->in)(fn () => expect(BedHold::query()->sole()->end_words)->toBe('An emergency came')->and(Activity::query()->where('action', 'bed.hold_off')->count())->toBe(1));
    });

    it('is free for the person it waits for, and ends then', function (): void {
        $plan = ($this->plan)(1, '2027-09-06');
        ($this->hold)($plan, '1', true);
        ($this->as)(BBOARD_GIVER)->post("/centre/coming/{$plan}/here");
        $stay = ($this->in)(fn (): string => Stay::query()->sole()->id);
        $find = ($this->as)(BBOARD_GIVER)->get("/centre/stays/{$stay}")->viewData('page')['props']['stay']['find'];
        expect(collect($find['beds'])->firstWhere('name', '1')['held'])->toBe(['day' => '2027-09-06', 'counts' => true, 'mine' => true]);
        ($this->give)($stay, '1')->assertSessionHas('message.kind', 'done');
        expect(($this->in)(fn (): ?string => BedHold::query()->sole()->end_words))->toBe('Has come');
    });

    it('goes to one person only, and moves with another choice', function (): void {
        [$a, $b] = [($this->plan)(0), ($this->plan)(1)];
        ($this->hold)($a, '1');
        ($this->hold)($b, '1')->assertSessionHas('message.kind', 'stopped');
        ($this->hold)($a, '2');
        ($this->hold)($b, '1')->assertSessionHas('message.kind', 'done');
        ($this->state)(BBOARD_CLEANER, '3', 'repair', ['why' => 'Wheel']);
        ($this->hold)($b, '3')->assertSessionHas('message.kind', 'stopped');
        // Called off: the bed is nobody's any more.
        ($this->as)(BBOARD_GIVER)->post("/centre/coming/{$a}/off", ['why' => 'Does not come']);
        ($this->hold)($b, '2')->assertSessionHas('message.kind', 'done');
        ($this->as)(BBOARD_GIVER)->post("/centre/coming/{$b}/hold/off")->assertSessionHas('message.kind', 'done');
        ($this->as)(BBOARD_GIVER)->post("/centre/coming/{$b}/hold/off")->assertSessionHas('message.kind', 'stopped');
        ($this->as)(BBOARD_DOCTOR)->post("/centre/coming/{$b}/hold", ['bed' => $this->beds['1'], 'at_once' => true])->assertForbidden();
    });

    it('is refused twice by the database too', function (): void {
        ($this->hold)(($this->plan)(0), '1');
        $other = ($this->plan)(1);
        expect(fn () => ($this->in)(fn () => BedHold::create(['bed_id' => $this->beds['1'], 'plan_id' => $other, 'at_once' => true, 'made_by' => $this->staff['Zodwa']])))->toThrow(QueryException::class);
    });
});

it('shows what is free soon, without a name, and only to people who see stays', function (): void {
    $stay = ($this->stay)();
    ($this->give)($stay, '1');
    $likely = fn (string $by, ?string $day) => ($this->as)($by)->post("/centre/stays/{$stay}/likely", ['day' => $day]);
    $likely(BBOARD_DOCTOR, '2027-09-05')->assertSessionHas('message.kind', 'stopped');
    $likely(BBOARD_CLEANER, '2027-09-06')->assertForbidden();
    $likely(BBOARD_DOCTOR, '2027-09-06')->assertSessionHas('message.kind', 'done');
    $live = fn (string $by): array => ($this->as)($by)->get('/centre/beds')->assertDontSee('Nomvula')->viewData('page')['props']['board']['live'];
    expect($live(BBOARD_GIVER)['soon'])->toBe(1)->and(((array) $live(BBOARD_GIVER)['beds'])[$this->beds['1']]['soon'])->toBe(['ready' => false, 'day' => '2027-09-06'])->and(array_slice($live(BBOARD_GIVER)['charts']['waited'], -1))->toBe([30])
        ->and($live(BBOARD_CLEANER)['soon'])->toBeNull()->and($live(BBOARD_CLEANER)['charts']['waited'])->toBeNull()->and(((array) $live(BBOARD_CLEANER)['beds'])[$this->beds['1']]['soon'])->toBeNull();
    // Another person who waits sees that this bed may come.
    $next = ($this->stay)(1);
    $find = ($this->as)(BBOARD_GIVER)->get("/centre/stays/{$next}")->assertDontSee('Nomvula')->viewData('page')['props']['stay']['find'];
    expect(collect($find['beds'])->firstWhere('name', '1')['state'])->toBe('taken');
    $likely(BBOARD_DOCTOR, null);
    expect($live(BBOARD_GIVER)['soon'])->toBe(0);
});

it('has a demo', function (): void {
    $this->artisan('demo:centre', ['phone' => '0821920099', 'name' => 'Demo hospital', '--beds' => '', '--coming' => '', '--cleans' => '0821920098'])->assertSuccessful();
    $demo = Centre::query()->where('name', 'Demo hospital')->sole();
    at($this, '0821920098', $demo)->get('/centre/beds/clean')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->has('clean.rows', 2)->where('clean.rows.0.first', true)->where('clean.aim', 60));
    at($this, '0821920099', $demo)->get('/centre/beds')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->has('board.live.marks', 3));
    expect(Country::of($demo->country)->today()->toDateString())->toBe('2027-09-06');
});
