<?php

declare(strict_types=1);

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\GoingHome\HomeDesk;
use App\HospitalDay\FoodChoice;
use App\HospitalDay\FoodDish;
use App\HospitalDay\FoodMeal;
use App\HospitalDay\MealDesk;
use App\HospitalJobs\HospitalJob;
use App\HospitalJobs\JobDesk;
use App\HospitalJobs\JobKind;
use App\HospitalJobs\JobLine;
use App\HospitalJobs\LeaveHold;
use App\HospitalJobs\LeaveReason;
use App\HospitalJobs\MealTray;
use App\Identity\Phone;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\Stay;
use App\Wards\Ward;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const HJOB_OWNER = '0821950001';
const HJOB_NURSE = '0821950002';
const HJOB_PORTER = '0821950003';
const HJOB_OTHER = '0821950004';
const HJOB_HOME = '0821950005';
const HJOB_DESK = '0821950006';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-20 12:20', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', HJOB_OWNER, 'hospital');

    foreach (['wards', 'ward-round', 'ward-nurse', 'ward-paper', 'hospital-day', HomeDesk::UPDATE, JobDesk::UPDATE] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[HJOB_NURSE, 'Grace', ['ward-nurse']], [HJOB_PORTER, 'Jabu', ['porter-cleaning-and-kitchen']], [HJOB_OTHER, 'Maria', ['porter-cleaning-and-kitchen']], [HJOB_HOME, 'Busi', ['discharge-coordinator']], [HJOB_DESK, 'Rita', ['receptionist']]] as [$phone, $name, $roles]) {
            app(Team::class)->invite(Phone::from($phone), $name, $roles, $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $ward = Ward::create(['name' => 'Ward A'])->id;

        foreach (['Nomvula', 'Sipho'] as $i => $first) {
            $p = app(PatientBook::class)->register(new PatientDetails($first, 'Dube', "198{$i}-02-25", 'female', 'none', null, null, 'cash', null, null), [], 40, $owner)->id;
            $stay = Stay::create(['number' => $i + 1, 'patient_id' => $p, 'why' => 'A secret illness', 'state' => 'in', 'asked_by' => $owner->id, 'asked_at' => now()->subDay(), 'in_at' => now()->subDay(), 'key' => (string) str()->uuid()])->id;
            BedTime::create(['stay_id' => $stay, 'patient_id' => $p, 'bed_id' => Bed::create(['ward_id' => $ward, 'name' => (string) ($i + 1)])->id, 'from_at' => now()->subDay(), 'given_by' => $owner->id]);
            $this->{$first} = $stay;
        }
    });
    $this->key = fn (): string => (string) str()->uuid();
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/jobs');
    $this->post = fn (string $path, array $said = [], string $by = HJOB_NURSE) => ($this->as)($by)->post("/centre/jobs{$path}", ['key' => ($this->key)(), ...$said]);
    $this->kind = function (string $name, string $group = 'carry', bool $person = true, ?int $minutes = null): string {
        ($this->post)('/setup/kinds', ['name' => $name, 'group' => $group, 'person' => $person, 'minutes' => $minutes], HJOB_OWNER)->assertSessionHas('message.kind', 'done');

        return ($this->in)(fn () => JobKind::query()->where('name', $name)->sole()->id);
    };
    $this->ask = function (array $said): string {
        ($this->post)('', $said)->assertSessionHas('message.kind', 'done');

        return ($this->in)(fn () => HospitalJob::query()->orderByDesc('created_at')->firstOrFail()->id);
    };
    $this->board = fn (string $by = HJOB_PORTER): array => ($this->as)($by)->get('/centre/jobs')->assertOk()->viewData('page')['props']['board'];
    $this->leaving = fn (): array => ($this->as)(HJOB_HOME)->get('/centre/jobs/leaving')->assertOk()->viewData('page')['props']['board'];
});

it('is gone when it is off, and opens only for the right people', function (): void {
    ($this->as)(HJOB_DESK)->get('/centre/jobs')->assertForbidden();
    ($this->as)(HJOB_PORTER)->get('/centre/jobs/setup')->assertForbidden();
    ($this->as)(HJOB_PORTER)->get('/centre/jobs/leaving')->assertForbidden();
    ($this->as)(HJOB_HOME)->get('/centre/jobs/trays')->assertForbidden();
    ($this->post)('', ['kind' => ($this->key)()], HJOB_PORTER)->assertForbidden();
    $page = ($this->as)(HJOB_PORTER)->get('/centre/jobs')->viewData('page')['props'];
    expect($page['jobs'])->toBe(0)->and($page['leaving'])->toBeNull()->and($page['board']['kinds'])->toBe([]);
    Update::query()->where('key', JobDesk::UPDATE)->delete();
    app()->forgetScopedInstances();

    foreach (['', '/setup', '/trays', '/leaving'] as $path) {
        ($this->as)(HJOB_OWNER)->get("/centre/jobs{$path}")->assertNotFound();
    }
});

it('shows a porter the place and what is needed, and the name only with the own job', function (): void {
    $id = ($this->ask)(['kind' => ($this->kind)('Take a patient'), 'stay' => $this->Nomvula, 'goal' => 'X-ray', 'needs' => 'Wheelchair']);
    $read = ($this->as)(HJOB_PORTER)->get('/centre/jobs')->assertOk()->assertDontSee('Nomvula')->assertDontSee('secret illness');
    expect($read->viewData('page')['props']['board']['rows'][0])->toMatchArray(['place' => 'Ward A, bed 1', 'goal' => 'X-ray', 'needs' => 'Wheelchair', 'who' => null, 'state' => 'open'])->and($read->viewData('page')['props']['board']['people'])->toBe([]);
    ($this->post)("/{$id}/take", [], HJOB_PORTER)->assertSessionHas('message.kind', 'done');
    expect(($this->board)()['rows'][0]['who'])->toBe(['name' => 'Nomvula Dube', 'born' => '1980-02-25']);
    ($this->as)(HJOB_OTHER)->get('/centre/jobs')->assertDontSee('Nomvula')->assertDontSee('secret illness');
    // Two people tap at the same time.
    ($this->post)("/{$id}/take", [], HJOB_OTHER)->assertSessionHas('message.kind', 'stopped');
    ($this->post)("/{$id}/done", [], HJOB_OTHER)->assertSessionHas('message.kind', 'stopped');
    // First the name and the band, then go.
    ($this->post)("/{$id}/done", [], HJOB_PORTER)->assertSessionHas('message.kind', 'stopped');
    ($this->post)("/{$id}/begin", [], HJOB_PORTER)->assertSessionHasErrors('checked');
    ($this->post)("/{$id}/begin", ['checked' => true], HJOB_PORTER)->assertSessionHas('message.kind', 'done');
    $this->travel(12)->minutes();
    ($this->post)("/{$id}/done", [], HJOB_PORTER)->assertSessionHas('message.kind', 'done');
    expect(($this->board)()['rows'])->toBe([])->and(($this->board)()['done'])->toBe(['today' => 1, 'middle' => 12]);
    ($this->as)(HJOB_PORTER)->get('/centre/jobs')->assertDontSee('Nomvula');
});

it('gives a job back with a reason, and takes nobody who is not here any more', function (): void {
    $id = ($this->ask)(['kind' => ($this->kind)('Take a patient', minutes: 20), 'stay' => $this->Sipho, 'goal' => 'X-ray']);
    ($this->post)("/{$id}/take", [], HJOB_PORTER);
    ($this->post)("/{$id}/back", [], HJOB_PORTER)->assertSessionHasErrors('words');
    ($this->post)("/{$id}/back", ['words' => 'No wheelchair'], HJOB_PORTER)->assertSessionHas('message.kind', 'done');
    $this->travel(21)->minutes();
    expect(($this->board)(HJOB_OTHER)['rows'][0])->toMatchArray(['state' => 'open', 'late' => true, 'back' => ['words' => 'No wheelchair', 'by' => 'Jabu']]);
    ($this->in)(fn () => Stay::query()->findOrFail($this->Sipho)->update(['state' => 'gone', 'way' => 'home', 'ended_at' => now()]));
    expect(($this->board)()['rows'][0])->toMatchArray(['gone' => true, 'place' => '']);
    ($this->post)("/{$id}/take", [], HJOB_OTHER)->assertSessionHas('message.kind', 'stopped');
    ($this->post)("/{$id}/off", ['words' => 'Went home'], HJOB_OTHER)->assertSessionHas('message.kind', 'stopped');
    ($this->post)("/{$id}/off", ['words' => 'Went home'])->assertSessionHas('message.kind', 'done');
    expect(($this->board)()['rows'])->toBe([]);
});

it('asks only for what makes sense, once, and waits for the hour', function (): void {
    $person = ($this->kind)('Take a patient');
    $spill = ($this->kind)('Clean a spill', 'clean', true);
    ($this->post)('', ['kind' => $person, 'goal' => 'X-ray'])->assertSessionHas('message.kind', 'stopped');
    ($this->post)('', ['kind' => $person, 'stay' => $this->Sipho])->assertSessionHas('message.kind', 'stopped');
    ($this->post)('', ['kind' => $spill])->assertSessionHas('message.kind', 'stopped');
    $said = ['kind' => $spill, 'place' => 'Corridor', 'first' => true, 'at' => '2027-09-20 14:00', 'key' => ($this->key)()];
    ($this->post)('', $said);
    ($this->post)('', $said);
    expect(($this->board)()['rows'])->toHaveCount(1)->and(($this->board)()['rows'][0])->toMatchArray(['later' => true, 'at' => '2027-09-20 14:00', 'minutes' => 0, 'person' => false])
        ->and(($this->as)(HJOB_PORTER)->get('/centre/jobs')->viewData('page')['props']['jobs'])->toBe(0);
    $this->travelTo(new DateTimeImmutable('2027-09-20 14:05', new DateTimeZone('Africa/Johannesburg')));
    expect(($this->board)()['rows'][0])->toMatchArray(['later' => false, 'minutes' => 5]);
});

it('stops a tray for somebody who must not eat, also when it changed a moment ago', function (): void {
    $by = ($this->in)(fn () => StaffMember::query()->get()->firstWhere('name', 'Grace'));
    $meal = ($this->in)(function () use ($by): string {
        $desk = app(MealDesk::class);
        $desk->meal(null, ['name' => 'Lunch', 'at' => '12:30', 'until' => '09:00', 'day_before' => false, 'active' => true], $by);
        $meal = FoodMeal::query()->sole()->id;
        $desk->dish(null, ['name' => 'Soup', 'words' => 'Pumpkin', 'meals' => [$meal], 'kinds' => [], 'days' => [], 'active' => true], $by);
        $c = new FoodChoice(['stay_id' => $this->Nomvula, 'patient_id' => Stay::query()->findOrFail($this->Nomvula)->patient_id, 'day' => '2027-09-20', 'meal_id' => $meal, 'dish_id' => FoodDish::query()->sole()->id, 'made_by' => $by->id, 'key' => ($this->key)()]);
        $c->created_at = now()->subHours(5);
        $c->save();

        return $meal;
    });
    $bring = fn (string $stay, array $more = []) => ($this->post)("/trays/{$stay}", ['meal' => $meal, 'brought' => true, ...$more], HJOB_PORTER);
    $row = fn (string $stay): array => collect(($this->as)(HJOB_PORTER)->get('/centre/jobs/trays')->assertOk()->assertDontSee('secret illness')->viewData('page')['props']['list']['rows'])->firstWhere('id', $stay);
    expect($row($this->Nomvula))->toMatchArray(['state' => 'dish', 'dish' => 'Soup', 'tray' => null]);
    // Nobody chose: ask first.
    $bring($this->Sipho)->assertSessionHas('message.kind', 'stopped');
    $bring($this->Sipho, ['asked' => true])->assertSessionHas('message.kind', 'done');
    ($this->in)(fn () => app(MealDesk::class)->rule($this->Nomvula, ['eats' => false, 'kind' => null, 'words' => null, 'key' => ($this->key)()], $by));
    $bring($this->Nomvula, ['asked' => true])->assertSessionHas('message.kind', 'stopped');
    $bring($this->Nomvula, ['brought' => false])->assertSessionHasErrors('why');
    $bring($this->Nomvula, ['brought' => false, 'why' => 'ward'])->assertSessionHas('message.kind', 'done');
    expect($row($this->Nomvula))->toMatchArray(['state' => 'nothing'])->and($row($this->Nomvula)['tray'])->toMatchArray(['kind' => 'left', 'why' => 'The ward said no', 'by' => 'Jabu'])
        ->and(($this->in)(fn () => MealTray::query()->count()))->toBe(2);
});

it('shows what holds somebody back, and never says that somebody may go', function (): void {
    ($this->post)('/setup/reasons', ['name' => 'Waits for medicines', 'who' => 'Pharmacy'], HJOB_OWNER)->assertSessionHas('message.kind', 'done');
    ($this->post)('/setup/reasons', ['name' => 'waits for MEDICINES'], HJOB_OWNER)->assertSessionHas('message.kind', 'stopped');
    $reason = ($this->in)(fn () => LeaveReason::query()->sole()->id);
    $row = fn (): array => collect(($this->leaving)()['rows'])->firstWhere('id', $this->Nomvula);
    expect($row())->toMatchArray(['may' => null, 'waits' => null, 'paper' => 'none', 'medicines' => null, 'ride' => null, 'holds' => []]);
    ($this->in)(fn () => Stay::query()->findOrFail($this->Nomvula)->update(['ready_by' => ($this->key)(), 'ready_at' => now()]));
    ($this->post)("/leaving/{$this->Nomvula}/hold", ['reason' => $reason, 'words' => 'Two boxes'], HJOB_HOME)->assertSessionHas('message.kind', 'done');
    ($this->post)("/leaving/{$this->Nomvula}/hold", ['reason' => $reason], HJOB_HOME)->assertSessionHas('message.kind', 'stopped');
    ($this->post)("/leaving/{$this->Nomvula}/ride", ['kind' => 'family', 'words' => 'The brother', 'at' => '2027-09-20 16:00'], HJOB_HOME)->assertSessionHas('message.kind', 'done');
    $this->travel(3)->hours();
    expect($row())->toMatchArray(['waits' => 180])->and($row()['holds'][0])->toMatchArray(['name' => 'Waits for medicines', 'who' => 'Pharmacy', 'words' => 'Two boxes', 'minutes' => 180])->and($row()['ride'])->toMatchArray(['kind' => 'family', 'at' => '2027-09-20 16:00'])
        ->and(($this->as)(HJOB_HOME)->get('/centre/jobs/leaving')->assertDontSee('secret illness')->viewData('page')['props']['leaving'])->toBe(1);
    $hold = ($this->in)(fn () => LeaveHold::query()->sole()->id);
    ($this->post)("/holds/{$hold}/solved", [], HJOB_HOME)->assertSessionHas('message.kind', 'done');
    ($this->in)(fn () => Stay::query()->findOrFail($this->Nomvula)->update(['state' => 'gone', 'way' => 'home', 'ended_at' => now()]));
    $b = ($this->leaving)();
    expect($b['gone'])->toBe(1)->and($b['why'])->toBe([['name' => 'Waits for medicines', 'people' => 1, 'hours' => 3]])->and(array_sum($b['chart']['hours']))->toEqual(3);
    ($this->post)("/leaving/{$this->Nomvula}/hold", ['reason' => $reason], HJOB_HOME)->assertSessionHas('message.kind', 'stopped');
});

it('keeps every step, locks the words, and counts no person', function (): void {
    $id = ($this->ask)(['kind' => ($this->kind)('Take a patient'), 'stay' => $this->Sipho, 'goal' => 'X-ray', 'needs' => 'Wheelchair please']);
    ($this->post)("/{$id}/take", [], HJOB_PORTER);
    expect(json_encode(DB::connection('pgsql_owner')->table('hospital_jobs')->pluck('needs')))->not->toContain('Wheelchair')
        ->and(json_encode(($this->board)(HJOB_OWNER)['chart']))->not->toContain('Jabu');

    foreach (['update job_lines set kind = \'done\'', 'delete from hospital_jobs', 'update meal_trays set kind = \'brought\'', 'delete from leave_holds', 'update leave_rides set kind = \'taxi\''] as $sql) {
        expect(fn () => ($this->in)(fn () => DB::transaction(fn () => DB::statement($sql))))->toThrow(QueryException::class, 'permission denied');
    }

    // Another hospital finds nothing.
    $theirs = openCentre('Other', '0821950099', 'hospital');
    at($this, '0821950099', $theirs)->post("/centre/jobs/{$id}/off", ['key' => ($this->key)(), 'words' => 'Not mine'])->assertNotFound();
    expect(($this->in)(fn () => JobLine::query()->count()))->toBe(1);
});

it('fills a test system with made-up jobs', function (): void {
    config(['platform.demo' => true]);
    $this->artisan('demo:centre', ['phone' => '0821950100', 'name' => 'Demo', '--beds' => '', '--round' => '', '--nurse' => '', '--day' => '', '--home' => true, '--jobs' => '0821950101', '--leaving' => '0821950102'])->assertSuccessful();
    $demo = Centre::query()->where('name', 'Demo')->sole();
    $jobs = at($this, '0821950101', $demo)->get('/centre/jobs')->assertOk()->viewData('page')['props']['board'];
    $leave = at($this, '0821950102', $demo)->get('/centre/jobs/leaving')->assertOk()->viewData('page')['props']['board'];
    expect($jobs['rows'])->toHaveCount(6)->and($jobs['rows'][0]['first'])->toBeTrue()->and(collect($leave['rows'])->whereNotNull('may'))->toHaveCount(3);
});
