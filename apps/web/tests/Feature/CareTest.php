<?php

declare(strict_types=1);

use App\Access\Ability;
use App\Activity\Activity;
use App\Care\CareBook;
use App\Care\Measures;
use App\Care\VitalSigns;
use App\Care\WarningLevels;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Diary\Visit;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Prices\Service;
use App\Queue\Place;
use App\Tenancy\CentreContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

const CARER = '0821111111';
const SISTER = '0836666666';
const DOORMAN = '0837777777';
const CHAIR = '0820000003';

function inCare(Centre $centre, Closure $work): mixed
{
    app()->forgetScopedInstances();

    return app(CentreContext::class)->run($centre->id, $work);
}

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-01-05 08:50', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('demo:centre', ['phone' => CARER]);
    $this->centre = Centre::query()->sole();
    inCare($this->centre, function (): void {
        Place::query()->delete();
        Visit::query()->update(['state' => 'booked', 'arrived_at' => null, 'inside_at' => null, 'done_at' => null]);
        app(Team::class)->invite(Phone::from(SISTER), 'Thandi Nkosi', ['nurse'], StaffMember::query()->firstOrFail());
        app(Team::class)->invite(Phone::from(DOORMAN), 'Zodwa Sithole', ['receptionist'], StaffMember::query()->firstOrFail());
        // Johan: a man of 65. Ayesha: a woman of 36.
        $this->man = Patient::query()->where('file_number', 3)->sole()->id;
        $this->woman = Patient::query()->where('file_number', 4)->sole()->id;
        $this->visit = Visit::query()->where('patient_id', $this->man)->oldest('starts_at')->firstOrFail()->id;
        $this->dressing = Service::query()->where('name', 'Wound dressing')->sole()->id;
    });
    $this->go = fn (string $method, string $path, array $data = [], string $phone = SISTER) => at($this, $phone, $this->centre)->from('/centre')->{$method}("/centre/patients/{$path}", $data);
    $this->measure = fn (array $values, ?string $who = null) => ($this->go)('post', ($who ?? $this->man).'/vitals', ['key' => (string) Str::uuid(), ...$values]);
    $this->page = fn (?string $who = null): array => ($this->go)('get', ($who ?? $this->man).'/care')->viewData('page')['props'];
    $this->newest = fn (): object => inCare($this->centre, function (): object {
        $v = VitalSigns::query()->latest('created_at')->latest('id')->firstOrFail();

        return (object) ['id' => $v->id, 'signals' => $v->signals];
    });
    $this->approve = function (array $change = []) {
        HqMember::query()->where('account_id', Account::forPhone(Phone::from(CHAIR))->id)->exists() || hqMember('hq-super-admin', CHAIR);

        return at($this, CHAIR)->post('/hq/settings/levels', ['doctor' => 'Dr Made Up', 'registration' => 'MP 0123456', 'note' => 'Signed paper of 4 January 2027, in the safe', 'read' => true, ...$change]);
    };
});

it('keeps what a nurse measures, with name and time, and shows it to the care team', function (): void {
    ($this->measure)(['systolic' => '142', 'diastolic' => '88', 'temperature' => '36,8', 'awake' => 'alert', 'note' => 'After sitting for 5 minutes', 'time' => '08:40'])->assertSessionHas('message.kind', 'done');
    $page = ($this->page)();
    expect((array) $page['sets'][0]['values'])->toBe(['systolic' => 142, 'diastolic' => 88, 'temperature' => 36.8, 'awake' => 'alert'])
        ->and($page['sets'][0])->toMatchArray(['at' => '2027-01-05 08:40', 'by' => 'Thandi Nkosi', 'note' => 'After sitting for 5 minutes', 'old' => false, 'gone' => false]);
    // Nothing can be read in the database itself.
    $row = inCare($this->centre, fn () => DB::table('vital_signs')->where('patient_id', $this->man)->latest('created_at')->first());
    expect($row->values)->not->toContain(':142')->and($row->note)->not->toContain('sitting');
});

it('keeps the desk out, and writes down each look without the values', function (): void {
    ($this->measure)(['pulse' => '80']);

    foreach ([['get', 'care'], ['post', 'vitals'], ['post', 'treatments']] as [$method, $path]) {
        ($this->go)($method, "{$this->man}/{$path}", ['key' => (string) Str::uuid(), 'pulse' => '80', 'what' => 'Test'], DOORMAN)->assertForbidden();
    }

    ($this->page)();
    ($this->page)();
    inCare($this->centre, function (): void {
        $log = Activity::query()->where('patient_id', $this->man)->get();
        expect($log->where('action', 'patient.care_read'))->toHaveCount(1)->and($log->firstWhere('action', 'care.measured')->details)->toBe(['person' => 'Johan Botha']);
    });
});

it('stops typing mistakes, but never says what is healthy', function (): void {
    foreach ([
        ['temperature', ['temperature' => '3.6']], ['temperature', ['temperature' => '368']], ['pulse', ['pulse' => 'fast']], ['oxygen', ['oxygen' => '101']], ['diastolic', ['systolic' => '120']],
        ['systolic', ['systolic' => '80', 'diastolic' => '120']], ['values', []], ['time', ['pulse' => '70', 'time' => '09:30']], ['pain', ['pain' => '-1']],
    ] as [$field, $typed]) {
        ($this->measure)($typed)->assertSessionHasErrors($field);
    }

    // Low, and possible: it is kept.
    ($this->measure)(['temperature' => '33', 'pulse' => '38'])->assertSessionHasNoErrors();
});

it('asks once more when the weight jumps', function (): void {
    ($this->measure)(['weight' => '82'])->assertSessionHasNoErrors();
    ($this->measure)(['weight' => '28'])->assertSessionHasErrors(['weight', 'sure']);
    ($this->measure)(['weight' => '80,5'])->assertSessionHasNoErrors();
    ($this->measure)(['weight' => '28', 'sure' => true])->assertSessionHasNoErrors();
});

it('corrects with a new line, once, and the old one stays', function (): void {
    ($this->measure)(['pulse' => '180']);
    $old = ($this->newest)();
    $fix = fn (array $data) => ($this->go)('post', "{$this->man}/vitals/{$old->id}/correct", ['key' => (string) Str::uuid(), ...$data]);
    $fix(['pulse' => '80'])->assertSessionHasErrors('why');
    $fix(['pulse' => '80', 'why' => 'Wrong key'])->assertSessionHas('message.kind', 'done');
    $fix(['pulse' => '81', 'why' => 'Again'])->assertSessionHas('message.kind', 'stopped');
    $sets = collect(($this->page)()['sets'])->where('at', '2027-01-05 08:50');
    expect($sets->firstWhere('id', $old->id)['old'])->toBeTrue()->and($sets->firstWhere('corrects', $old->id))->toMatchArray(['why' => 'Wrong key', 'old' => false]);

    // Measured at another person: the line is taken out.
    $newest = $sets->firstWhere('corrects', $old->id)['id'];
    ($this->go)('post', "{$this->man}/vitals/{$newest}/correct", ['key' => (string) Str::uuid(), 'taken_out' => true, 'why' => 'Another patient'])->assertSessionHas('message.title', 'Taken out');
    // The file of somebody else cannot reach it.
    ($this->go)('post', "{$this->woman}/vitals/{$old->id}/correct", ['key' => (string) Str::uuid(), 'pulse' => '70', 'why' => 'Test'])->assertNotFound();
    expect(fn () => inCare($this->centre, fn () => DB::table('vital_signs')->update(['note' => 'x'])))->toThrow(QueryException::class)
        ->and(fn () => inCare($this->centre, fn () => DB::table('treatments')->delete()))->toThrow(QueryException::class);
});

it('does not keep the same tap twice', function (): void {
    $before = inCare($this->centre, fn () => VitalSigns::query()->count());
    $key = (string) Str::uuid();
    ($this->measure)(['pulse' => '80', 'key' => $key]);
    ($this->measure)(['pulse' => '80', 'key' => $key])->assertSessionHas('message.kind', 'done');
    expect(inCare($this->centre, fn () => VitalSigns::query()->count()))->toBe($before + 1);
});

it('gives no sign until a doctor approved exactly these levels', function (): void {
    ($this->measure)(['pulse' => '140', 'oxygen' => '85']);
    expect(($this->newest)()->signals)->toBeNull()->and(($this->page)()['levels']['on'])->toBeFalse();

    hqMember('hq-support', '0820000004');
    at($this, '0820000004')->get('/hq/settings/levels')->assertForbidden();
    ($this->approve)(['registration' => 'none'])->assertSessionHasErrors('registration');
    ($this->approve)(['read' => false])->assertSessionHasErrors('read');
    ($this->approve)()->assertSessionHas('message.title', 'The levels are on');
    at($this, CHAIR)->get('/hq/settings/levels')->assertInertia(fn (AssertableInertia $p) => $p->where('approval.registration', 'MP0123456')->where('approval.doctor', 'Dr Made Up'));

    $this->travel(1)->minutes();
    ($this->measure)(['pulse' => '140', 'oxygen' => '95', 'temperature' => '37.0', 'awake' => 'confused']);
    expect(($this->newest)()->signals)->toBe(['version' => app(WarningLevels::class)->levels['version'], 'points' => ['oxygen' => 1, 'pulse' => 3, 'awake' => 3]]);

    // Off again: old lines keep what the nurse saw, new ones have no sign.
    at($this, CHAIR)->post('/hq/settings/levels/stop', ['note' => 'New version comes'])->assertSessionHas('message.kind', 'done');
    $this->travel(1)->minutes();
    ($this->measure)(['pulse' => '140']);
    $sets = ($this->page)()['sets'];
    expect((array) $sets[0]['points'])->toBe([])->and((array) $sets[1]['points'])->toBe(['oxygen' => 1, 'pulse' => 3, 'awake' => 3]);
});

it('uses the published edges exactly, and not for children or in pregnancy', function (): void {
    ($this->approve)();
    $levels = app(WarningLevels::class);
    $points = fn (string $key, int|float $value): int => $levels->look(40, 'male', [$key => $value])['points'][$key] ?? 0;

    foreach ([
        'breaths' => [8 => 3, 9 => 1, 11 => 1, 12 => 0, 20 => 0, 21 => 2, 24 => 2, 25 => 3], 'oxygen' => [91 => 3, 92 => 2, 93 => 2, 94 => 1, 95 => 1, 96 => 0],
        'systolic' => [90 => 3, 91 => 2, 100 => 2, 101 => 1, 110 => 1, 111 => 0, 219 => 0, 220 => 3], 'pulse' => [40 => 3, 41 => 1, 50 => 1, 51 => 0, 90 => 0, 91 => 1, 110 => 1, 111 => 2, 130 => 2, 131 => 3],
    ] as $key => $edges) {
        foreach ($edges as $value => $expected) {
            expect([$key, $value, $points($key, $value)])->toBe([$key, $value, $expected]);
        }
    }

    foreach ([[35.0, 3], [35.1, 1], [36.0, 1], [36.1, 0], [38.0, 0], [38.1, 1], [39.0, 1], [39.1, 2]] as [$value, $expected]) {
        expect($points('temperature', $value))->toBe($expected);
    }

    expect($levels->silentBecause(15, 'male', []))->toBe('child')->and($levels->silentBecause(36, 'female', []))->toBe('ask')
        ->and($levels->silentBecause(36, 'female', ['pregnant' => 'yes']))->toBe('pregnant')->and($levels->silentBecause(36, 'female', ['pregnant' => 'no']))->toBeNull()
        ->and($levels->look(5, 'female', ['pulse' => 140]))->toBeNull();
});

it('lets the nurse say how urgent it is, next to the values', function (): void {
    ($this->go)('put', "{$this->man}/urgency", ['urgency' => 'soon', 'because' => 'Pain'])->assertNotFound();
    at($this, CARER, $this->centre)->post("/centre/visits/{$this->visit}/step", ['to' => 'arrived']);
    expect(($this->page)()['place'])->toMatchArray(['number' => 1, 'urgency' => 'normal']);
    ($this->go)('put', "{$this->man}/urgency", ['urgency' => 'now', 'because' => ''])->assertSessionHasErrors('because');
    ($this->go)('put', "{$this->man}/urgency", ['urgency' => 'now', 'because' => 'Cannot breathe well'])->assertSessionHas('message.kind', 'done');
    expect(($this->page)()['place'])->toMatchArray(['urgency' => 'now', 'because' => 'Cannot breathe well']);
});

it('puts treatment on the bill of the visit, and takes a mistake back', function (): void {
    foreach (['arrived', 'inside'] as $to) {
        at($this, CARER, $this->centre)->post("/centre/visits/{$this->visit}/step", ['to' => $to]);
    }

    $treat = fn (array $data) => ($this->go)('post', "{$this->man}/treatments", ['key' => (string) Str::uuid(), ...$data]);
    $treat([])->assertSessionHasErrors('what');
    $treat(['service' => $this->dressing, 'what' => 'Left hand', 'items' => [['name' => 'Gauze', 'count' => 2, 'batch' => 'B77'], ['name' => '']]])->assertSessionHas('message.kind', 'done');
    $treat(['service' => $this->dressing]);
    $treat(['what' => 'Showed how to change it at home']);
    // The bill is made: the words must not promise it any more.
    inCare($this->centre, fn () => Visit::query()->whereKey($this->visit)->update(['bill_id' => DB::table('bills')->where('patient_id', $this->man)->value('id')]));
    $treat(['service' => inCare($this->centre, fn () => Service::query()->where('name', 'Injection')->sole()->id)])->assertSessionHas('message.text', 'The bill of this visit is made already. Tell the desk.');
    $all = collect(($this->page)()['treatments'])->where('what', '<>', 'Injection')->values();
    expect($all)->toHaveCount(3)->and($all->firstWhere('what', 'Wound dressing: Left hand')['items'])->toBe([['name' => 'Gauze', 'count' => 2, 'batch' => 'B77']]);
    $undo = fn () => ($this->go)('post', "{$this->man}/treatments/{$all->firstWhere('what', 'Wound dressing')['id']}/undo", ['why' => 'Tapped twice']);
    $undo()->assertSessionHas('message.kind', 'done');
    $undo()->assertSessionHas('message.kind', 'stopped');
    at($this, DOORMAN, $this->centre)->get("/centre/patients/{$this->man}/bill?visit={$this->visit}")->assertInertia(fn (AssertableInertia $p) => $p->where("visit.done.{$this->dressing}", 1));
});

it('still finds lines of a file that was put into another one', function (): void {
    ($this->measure)(['pulse' => '77'], $this->woman);
    inCare($this->centre, function (): void {
        Patient::query()->whereKey($this->woman)->update(['merged_into' => $this->man]);
        expect(CareBook::files(Patient::query()->findOrFail($this->man)))->toBe([$this->man, $this->woman]);
    });
    expect(collect(($this->page)()['sets'])->map(fn (array $s) => ((array) $s['values'])['pulse'] ?? null)->all())->toContain(77);
});

it('gives the care app the same page and rules', function (): void {
    $token = Account::forPhone(Phone::from(SISTER))->createToken('Phone');
    $token->accessToken->forceFill(['second_step_at' => now()])->save();
    $app = function (string $method, string $path, array $data = []) use ($token) {
        app()->forgetScopedInstances();
        app('auth')->forgetGuards();

        return $this->withToken($token->plainTextToken)->json($method, "/api/v1/centres/{$this->centre->id}{$path}", $data);
    };
    $app('get', "/patients/{$this->man}/care")->assertOk()->assertJsonPath('patient.name', 'Johan Botha');
    $app('post', "/patients/{$this->man}/vitals", ['key' => (string) Str::uuid(), 'pulse' => '300', 'temperature' => '50'])->assertUnprocessable()->assertJsonValidationErrors(['temperature']);
    $app('post', "/patients/{$this->man}/vitals", ['key' => (string) Str::uuid(), 'pulse' => '72'])->assertOk()->assertJsonPath('sets.0.values.pulse', 72);
    $app('post', "/patients/{$this->man}/treatments", ['key' => (string) Str::uuid(), 'what' => 'Plaster'])->assertOk()->assertJsonPath('treatments.0.what', 'Plaster')->assertJsonPath('words', 'With your name and the time.');
});

it('keeps limits and levels in order', function (): void {
    $measures = app(Measures::class);

    foreach (app(WarningLevels::class)->levels['bands'] as $key => $bands) {
        $edges = array_column($bands, 'to');
        expect($measures->all)->toHaveKey($key)->and(array_pop($edges))->toBeNull()->and($edges)->toBe(collect($edges)->sort()->values()->all());
    }

    expect(array_keys(app(WarningLevels::class)->levels['awake']))->toBe(array_keys($measures->awake))->and(Ability::GiveCare->allowed(['receptionist', 'practice-manager', 'centre-owner']))->toBeFalse();
});

it('lets somebody try the levels on a test system, and only there', function (): void {
    hqMember('hq-super-admin', CHAIR);
    at($this, CHAIR)->post('/hq/settings/levels/test', ['tester' => 'Thabo'])->assertSessionHas('message.kind', 'done');
    expect(app(WarningLevels::class)->approval())->test->toBeTrue()->doctor->toBe('Thabo');
    // The same yes counts for nothing with real patients.
    config()->set('platform.demo', false);
    expect(app(WarningLevels::class)->approval())->toBeNull();
    at($this, CHAIR)->post('/hq/settings/levels/test', ['tester' => 'Thabo'])->assertNotFound();
});
