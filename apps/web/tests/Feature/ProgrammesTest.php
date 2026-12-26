<?php

declare(strict_types=1);

use App\Booking\CareLink;
use App\Care\Treatment;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Diary\Visit;
use App\Http\Middleware\KnowThePerson;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Patients\Patient;
use App\Prices\Service;
use App\Programmes\CarePlan;
use App\Programmes\PlanStep;
use App\Programmes\ProgrammeBook;
use App\Programmes\ProgrammeRules;
use App\Refusal;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

const PLAN_OWNER = '0821251001';
const PLAN_NURSE = '0821251002';
const PLAN_DESK = '0821251003';
const PLAN_OTHER = '0821251004';
const PLAN_MOTHER = '0721251005';

beforeEach(function (): void {
    // A Monday.
    $this->travelTo(new DateTimeImmutable('2027-06-07 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Sunrise', PLAN_OWNER);
    $this->turn = function (string $state = 'done'): void {
        foreach (['programmes', 'home-care'] as $key) {
            Update::query()->updateOrCreate(['key' => $key], ['state' => $state, 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        }

        app()->forgetScopedInstances();
    };
    ($this->turn)();
    $this->in = function (Closure $work, ?Centre $c = null): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run(($c ?? $this->centre)->id, $work);
    };
    ($this->in)(function (): void {
        foreach ([[PLAN_NURSE, 'nurse'], [PLAN_DESK, 'receptionist']] as [$phone, $role]) {
            app(Team::class)->invite(Phone::from($phone), "Person {$role}", [$role], StaffMember::query()->oldest()->firstOrFail());
        }

        StaffMember::query()->where('status', 'invited')->update(['status' => 'active']);
        Service::create(['name' => 'Visit', 'kind' => 'visit', 'minutes' => 15, 'vat_kind' => 'standard']);
    });
    $this->nurse = fn () => at($this, PLAN_NURSE, $this->centre);
    $this->props = fn ($r): array => $r->assertOk()->viewData('page')['props'];
    $this->patient = fn (string $born, string $sex = 'female', ?string $messages = 'yes'): string => ($this->in)(function () use ($born, $sex, $messages): string {
        $n = (int) Patient::query()->max('file_number') + 1;

        return Patient::create(['file_number' => $n, 'first_name' => "Name{$n}", 'last_name' => 'Dube', 'birth_date' => $born, 'id_kind' => 'none', 'sex' => $sex, 'payer' => 'cash', 'phone' => '+2772555'.str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'messages' => $messages, 'birth_mark' => "b{$n}", 'name_marks' => '{}', 'seconds' => 30, 'registered_by' => StaffMember::query()->oldest()->firstOrFail()->id])->id;
    });
    $this->start = fn (string $patient, string $kind, array $more = []) => ($this->nurse)()->post("/centre/programmes/new/{$patient}", [...['kind' => $kind, 'by' => 'patient', 'agreed' => true, 'remind' => true, 'in_app' => true], ...$more]);
    $this->plan = fn (string $patient): string => ($this->in)(fn (): string => CarePlan::query()->where('patient_id', $patient)->latest()->latest('id')->firstOrFail()->id);
    $this->file = fn (string $plan): array => ($this->props)(($this->nurse)()->get("/centre/programmes/{$plan}"))['plan'];
    $this->step = fn (string $plan, string $title): ?array => array_find(($this->file)($plan)['steps'], fn (array $s): bool => $s['title'] === $title && $s['state'] !== 'gone');
    $this->here = fn (string $batch = 'B1'): array => ['how' => 'here', 'batch' => $batch];
    $this->done = fn (string $plan, string $title, array $more = []) => ($this->nurse)()->post("/centre/programmes/{$plan}/steps/".($this->step)($plan, $title)['id'].'/done', ['key' => (string) Str::uuid(), ...$more]);
    $this->sent = fn (): int => ($this->in)(fn (): int => CentreMessage::query()->where('template', 'care_next')->count());
    $this->visit = fn (string $patient, string $at): string => ($this->in)(fn (): string => Visit::create(['patient_id' => $patient, 'staff_member_id' => StaffMember::query()->oldest()->firstOrFail()->id, 'service_id' => Service::query()->firstOrFail()->id, 'starts_at' => Carbon::parse($at, 'Africa/Johannesburg')->utc(), 'ends_at' => Carbon::parse($at, 'Africa/Johannesburg')->addMinutes(15)->utc(), 'state' => 'booked', 'key' => (string) Str::uuid(), 'booked_by' => StaffMember::query()->oldest()->firstOrFail()->id])->id);
});

it('counts the vaccine days as the paper of the department says', function (): void {
    // Born on 31 August: six months later there is no 31 February.
    $baby = ($this->patient)('2026-08-31');
    ($this->start)($baby, 'vaccines', ['by' => 'parent'])->assertSessionHas('message.kind', 'done');
    $steps = array_column(($this->file)(($this->plan)($baby))['steps'], 'due', 'title');
    expect($steps)->toBe(['At birth' => '2026-08-31', '6 weeks' => '2026-10-12', '10 weeks' => '2026-11-09', '14 weeks' => '2026-12-07', '6 months' => '2027-02-28', '9 months' => '2027-05-31', '12 months' => '2027-08-31', '18 months' => '2028-02-29', '6 years' => '2032-08-31', '12 years' => '2038-08-31']);
    $names = array_map(fn (array $s): array => array_column($s['doses'], 'key'), ($this->file)(($this->plan)($baby))['steps']);
    expect($names)->toBe([['bcg', 'opv0'], ['opv1', 'rv1', 'hexa1', 'pcv1'], ['hexa2'], ['rv2', 'hexa3', 'pcv2'], ['mr1'], ['pcv3'], ['mr2'], ['hexa4'], ['tdap1'], ['tdap2']]);
});

it('waits for the booklet before it reminds anybody', function (): void {
    $baby = ($this->patient)('2027-04-20');
    ($this->start)($baby, 'vaccines', ['by' => 'parent']);
    $plan = ($this->plan)($baby);
    expect(($this->file)($plan)['ready'])->toBeFalse();
    $this->artisan('care:remind')->assertSuccessful();
    expect(($this->sent)())->toBe(0);
    ($this->done)($plan, 'At birth', ['doses' => ['bcg' => ['how' => 'before', 'day' => '2027-04-21'], 'opv0' => ['how' => 'before', 'day' => '2027-04-21']]])->assertSessionHas('message.kind', 'done');
    // Copied from the booklet: nothing was given here.
    expect(($this->in)(fn (): int => Treatment::query()->count()))->toBe(0);
    ($this->nurse)()->post("/centre/programmes/{$plan}/booklet")->assertSessionHas('message.kind', 'done');
    $this->artisan('care:remind')->assertSuccessful();
    $this->artisan('care:remind')->assertSuccessful();
    expect(($this->sent)())->toBe(1);
    $words = ($this->in)(fn (): string => json_encode(CentreMessage::query()->where('template', 'care_next')->sole()->values));
    expect($words)->not->toContain('accin')->not->toContain('Name1');
});

it('writes a vaccine with its batch into the treatments, and takes it back', function (): void {
    $baby = ($this->patient)('2027-04-20');
    ($this->start)($baby, 'vaccines', ['by' => 'parent']);
    $plan = ($this->plan)($baby);
    $all = fn (array $more = []): array => ['doses' => [...['opv1' => ($this->here)('P1'), 'rv1' => ($this->here)('R1'), 'hexa1' => ($this->here)('H1'), 'pcv1' => ($this->here)('C1')], ...$more]];
    // Without a batch nobody is found when one is called back.
    ($this->done)($plan, '6 weeks', $all(['rv1' => ['how' => 'here', 'batch' => '']]))->assertSessionHas('message.kind', 'stopped');
    ($this->done)($plan, '6 weeks', ['doses' => ['opv1' => ($this->here)()]])->assertSessionHas('message.kind', 'stopped');
    ($this->done)($plan, '6 weeks', $all())->assertSessionHas('message.kind', 'done');
    $step = ($this->step)($plan, '6 weeks');
    expect($step['done'])->toBe('2027-06-07')->and($step['by'])->toBe('Person nurse')->and($step['doses'][1])->toMatchArray(['how' => 'here', 'batch' => 'R1']);
    expect(($this->in)(fn (): array => Treatment::query()->sole()->items))->toHaveCount(4);
    ($this->nurse)()->post("/centre/programmes/{$plan}/steps/{$step['id']}/back", ['why' => 'Wrong child'])->assertSessionHas('message.kind', 'done');
    expect(($this->step)($plan, '6 weeks')['state'])->toBe('due')->and(($this->in)(fn (): int => Treatment::query()->whereNotNull('undoes_id')->count()))->toBe(1);
});

it('comes back to what was not given today', function (): void {
    $baby = ($this->patient)('2027-04-20');
    ($this->start)($baby, 'vaccines', ['by' => 'parent']);
    $plan = ($this->plan)($baby);
    $one = ($this->here)();
    ($this->done)($plan, '6 weeks', ['doses' => ['opv1' => $one, 'rv1' => ['how' => 'not', 'why' => 'no'], 'hexa1' => $one, 'pcv1' => ['how' => 'not', 'why' => 'stock']]])->assertSessionHas('message.kind', 'done');
    $first = ($this->step)($plan, '6 weeks');
    $missing = ($this->step)($plan, '6 weeks, what was missing');
    // A no of the parent does not come back. An empty fridge does.
    expect($missing['due'])->toBe('2027-06-14')->and(array_column($missing['doses'], 'key'))->toBe(['pcv1']);
    ($this->done)($plan, '6 weeks, what was missing', ['doses' => ['pcv1' => $one]])->assertSessionHas('message.kind', 'done');
    ($this->nurse)()->post("/centre/programmes/{$plan}/steps/{$first['id']}/back", ['why' => 'Wrong child'])->assertSessionHas('message.kind', 'stopped');
    ($this->nurse)()->post("/centre/programmes/{$plan}/steps/{$missing['id']}/back", ['why' => 'Wrong child'])->assertSessionHas('message.kind', 'done');
    expect(array_column(($this->step)($plan, '6 weeks, what was missing')['doses'], 'key'))->toBe(['pcv1']);
    ($this->nurse)()->post("/centre/programmes/{$plan}/steps/{$first['id']}/back", ['why' => 'Wrong child'])->assertSessionHas('message.kind', 'done');
    expect(($this->step)($plan, '6 weeks, what was missing'))->toBeNull();
});

it('stops what is too late, too early or not together', function (): void {
    $rules = app(ProgrammeRules::class);
    // Rotavirus never after 24 weeks, polio drops never from six months on.
    expect($rules->fits('rv1', '2027-01-01', '2027-06-17', [])['stop'])->toBeNull()->and($rules->fits('rv1', '2027-01-01', '2027-06-18', [])['stop'])->toContain('too old')
        ->and($rules->fits('opv1', '2027-01-01', '2027-07-01', [])['stop'])->toContain('too old')
        // Four weeks between two doses, a year before the fourth.
        ->and($rules->fits('hexa2', '2027-01-01', '2027-04-20', ['hexa1' => '2027-03-24'])['ask'])->toContain('21 April 2027')
        ->and($rules->fits('hexa2', '2027-01-01', '2027-04-21', ['hexa1' => '2027-03-24'])['ask'])->toBeNull()
        ->and($rules->fits('hexa4', '2027-01-01', '2028-07-01', ['hexa3' => '2027-09-01'])['ask'])->toContain('31 August 2028')
        ->and($rules->fits('mr1', '2027-01-01', '2027-06-30', [])['ask'])->toContain('1 July 2027')
        // Measles and rubella goes alone, until the child is nine months old.
        ->and($rules->fits('mr1', '2027-01-01', '2027-07-05', ['hexa3' => '2027-07-05'])['stop'])->toContain('goes alone')
        ->and($rules->fits('hexa3', '2027-01-01', '2027-07-05', ['mr1' => '2027-07-05'])['stop'])->toContain('goes alone')
        ->and($rules->fits('mr1', '2027-01-01', '2027-10-01', ['pcv3' => '2027-10-01'])['stop'])->toBeNull();

    // On the page: too early needs a reason of the nurse, too old has no way around.
    $baby = ($this->patient)('2027-05-01');
    ($this->start)($baby, 'vaccines', ['by' => 'parent']);
    $plan = ($this->plan)($baby);
    $all = ['doses' => array_fill_keys(['opv1', 'rv1', 'hexa1', 'pcv1'], ($this->here)())];
    ($this->done)($plan, '6 weeks', $all)->assertSessionHas('message.kind', 'stopped');
    ($this->done)($plan, '6 weeks', [...$all, 'because' => 'Moves abroad on Friday, doctor agreed'])->assertSessionHas('message.kind', 'done');
    $old = ($this->patient)('2026-06-01');
    ($this->start)($old, 'vaccines', ['by' => 'parent']);
    $plan = ($this->plan)($old);
    ($this->done)($plan, '6 weeks', [...$all, 'because' => 'We want to catch up'])->assertSessionHas('message.kind', 'stopped');
    ($this->done)($plan, '6 weeks', ['doses' => ['opv1' => ['how' => 'not', 'why' => 'late'], 'rv1' => ['how' => 'not', 'why' => 'late'], 'hexa1' => ($this->here)(), 'pcv1' => ($this->here)()]])->assertSessionHas('message.kind', 'done');
});

it('notices when the birth date in the file changes', function (): void {
    $baby = ($this->patient)('2027-04-20');
    ($this->start)($baby, 'vaccines', ['by' => 'parent']);
    $plan = ($this->plan)($baby);
    ($this->nurse)()->post("/centre/programmes/{$plan}/booklet");
    ($this->in)(fn () => Patient::query()->findOrFail($baby)->update(['birth_date' => '2027-05-20']));
    expect(($this->file)($plan)['moved'])->toBe('2027-05-20');
    $this->artisan('care:remind');
    expect(($this->sent)())->toBe(0);
    ($this->done)($plan, '6 weeks', ['doses' => array_fill_keys(['opv1', 'rv1', 'hexa1', 'pcv1'], ($this->here)())])->assertSessionHas('message.kind', 'stopped');
    ($this->nurse)()->post("/centre/programmes/{$plan}/recount")->assertSessionHas('message.kind', 'done');
    expect(($this->file)($plan)['moved'])->toBeNull()->and(($this->step)($plan, '6 weeks')['due'])->toBe('2027-07-01');
});

it('counts a pregnancy back from the day of birth, without what was before', function (): void {
    $woman = ($this->patient)('1995-02-02');
    // 28 weeks today.
    ($this->start)($woman, 'pregnancy', ['base' => '2027-08-30'])->assertSessionHas('message.kind', 'done');
    $steps = ($this->file)(($this->plan)($woman))['steps'];
    expect(array_column($steps, 'state'))->toBe(['gone', 'gone', 'ahead', 'ahead', 'ahead', 'ahead', 'ahead', 'ahead'])->and($steps[2])->toMatchArray(['title' => 'Visit at 30 weeks', 'due' => '2027-06-21', 'from' => '2027-06-14'])
        ->and($steps[7]['due'])->toBe('2027-09-06');
    ($this->start)($woman, 'pregnancy', ['base' => '2027-08-30'])->assertSessionHas('message.kind', 'stopped');
    ($this->start)(($this->patient)('1995-02-02'), 'pregnancy', ['base' => '2029-01-01'])->assertSessionHas('message.kind', 'stopped');
    ($this->start)(($this->patient)('1995-02-02', 'male'), 'pregnancy', ['base' => '2027-08-30'])->assertSessionHas('message.kind', 'stopped');
});

it('is silent at once when a pregnancy ends', function (): void {
    $woman = ($this->patient)('1995-02-02');
    ($this->start)($woman, 'pregnancy', ['base' => '2027-08-30']);
    $plan = ($this->plan)($woman);
    $visit = ($this->visit)($woman, '2027-06-22 09:00');
    ($this->nurse)()->post("/centre/programmes/{$plan}/stop", ['why' => 'ended'])->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, '22 June, 09:00'));
    $this->travelTo(new DateTimeImmutable('2027-06-21 10:20', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('care:remind');
    $this->artisan('visits:remind');
    expect(($this->in)(fn (): int => CentreMessage::query()->whereNotNull('patient_id')->count()))->toBe(0)->and(($this->in)(fn (): bool => Visit::query()->findOrFail($visit)->reminded_at !== null))->toBeTrue();
    ($this->nurse)()->post("/centre/programmes/{$plan}/call", ['result' => 'spoke'])->assertSessionHas('message.kind', 'stopped');
    // The reason stands locked in the database.
    expect(($this->in)(fn (): string => json_encode(DB::table('care_plans')->first()).json_encode(DB::table('care_plan_steps')->first()).json_encode(DB::table('care_plan_lines')->first())))->not->toContain('regnancy')->not->toContain('w20')->not->toContain('2027-08-30');
});

it('offers the next programme after a birth, and begins nothing by itself', function (): void {
    $woman = ($this->patient)('1995-02-02');
    ($this->start)($woman, 'pregnancy', ['base' => '2027-06-10']);
    $go = ($this->nurse)()->post('/centre/programmes/'.($this->plan)($woman).'/stop', ['why' => 'born', 'day' => '2027-06-05']);
    $go->assertRedirect("/centre/programmes/new/{$woman}?kind=afterbirth&day=2027-06-05");
    expect(($this->in)(fn (): int => CarePlan::query()->where('state', 'on')->count()))->toBe(0);
    ($this->start)($woman, 'afterbirth', ['base' => '2027-06-05']);
    expect(array_column(($this->file)(($this->plan)($woman))['steps'], 'due'))->toBe(['2027-06-08', '2027-07-17']);
});

it('repeats regular care from the day it was done', function (): void {
    $man = ($this->patient)('1960-02-02', 'male');
    ($this->start)($man, 'pressure', ['months' => ['visit' => 4]])->assertSessionHas('message.kind', 'stopped');
    ($this->start)($man, 'pressure', ['months' => ['visit' => 3, 'yearly' => 12]])->assertSessionHas('message.kind', 'done');
    $plan = ($this->plan)($man);
    $title = 'Regular visit: blood pressure and weight';
    expect(($this->step)($plan, $title))->toMatchArray(['due' => '2027-09-07', 'from' => '2027-08-24', 'late' => '2027-10-07']);
    $this->travelTo(new DateTimeImmutable('2027-09-01 10:00', new DateTimeZone('Africa/Johannesburg')));
    $first = ($this->step)($plan, $title);
    ($this->done)($plan, $title, ['day' => '2027-08-30', 'words' => 'Feels well'])->assertSessionHas('message.kind', 'done');
    $steps = array_values(array_filter(($this->file)($plan)['steps'], fn (array $s): bool => $s['title'] === $title));
    expect(array_column($steps, 'due'))->toBe(['2027-09-07', '2027-11-30']);
    ($this->nurse)()->post("/centre/programmes/{$plan}/steps/{$first['id']}/back", ['why' => 'Another patient']);
    expect(($this->step)($plan, $title)['id'])->toBe($first['id']);
});

it('reminds twice at most, and not who has a visit or said no', function (): void {
    foreach (['yes', 'no', null] as $says) {
        ($this->start)($id = ($this->patient)('1960-02-02', 'male', $says), 'pressure', ['months' => ['visit' => 1]]);
        $plans[] = ($this->plan)($id);
    }

    ($this->start)($booked = ($this->patient)('1960-02-02', 'male'), 'pressure', ['months' => ['visit' => 1]]);
    ($this->visit)($booked, '2027-07-20 09:00');
    // Two programmes make one message.
    ($this->start)(($this->in)(fn (): string => CarePlan::query()->findOrFail($plans[0])->patient_id), 'sugar', ['months' => ['visit' => 1]]);

    for ($day = 0; $day < 90; $day++) {
        $this->travel(1)->days();
        $day < 40 && $this->artisan('care:remind');
    }

    expect(($this->sent)())->toBe(1);
    $this->artisan('care:remind');
    $after = ($this->sent)();
    // The second one, and the booked patient whose visit was long ago.
    expect($after)->toBe(3);

    for ($day = 0; $day < 20; $day++) {
        $this->travel(1)->days();
        $this->artisan('care:remind');
    }

    expect(($this->in)(fn (): int => PlanStep::query()->where('told', '>', 2)->count()))->toBe(0)->and(($this->sent)())->toBeLessThanOrEqual(4);
});

it('shows who is due and who is late, and what came of a call', function (): void {
    ($this->start)($a = ($this->patient)('1960-02-02', 'male'), 'pressure', ['months' => ['visit' => 1]]);
    ($this->start)(($this->patient)('1961-02-02', 'male'), 'pressure', ['months' => ['visit' => 3]]);
    $this->travelTo(new DateTimeImmutable('2027-11-15 10:00', new DateTimeZone('Africa/Johannesburg')));
    $board = fn (): array => ($this->props)(($this->nurse)()->get('/centre/programmes'))['board'];
    expect($board()['numbers'])->toMatchArray(['on' => 2, 'due' => 0, 'late' => 2, 'lost' => 1, 'inTime' => null])->and($board()['rows'][0])->toMatchArray(['patientId' => $a, 'state' => 'late', 'lost' => true, 'called' => null]);
    ($this->nurse)()->post('/centre/programmes/'.($this->plan)($a).'/call', ['result' => 'silent', 'words' => 'Try after five'])->assertSessionHas('message.kind', 'done');
    expect($board()['rows'][0]['called'])->toMatchArray(['words' => 'Nobody answered. Try after five', 'by' => 'Person nurse']);
    ($this->visit)($a, '2027-11-20 09:00');
    expect($board()['rows'][0])->toMatchArray(['booked' => '2027-11-20', 'lost' => false])->and(($this->props)(($this->nurse)()->get('/centre'))['overdue'])->toBe(1);
});

it('asks the right person for the yes', function (): void {
    $child = ($this->patient)('2020-01-01');
    ($this->start)($child, 'vaccines', ['by' => 'patient'])->assertSessionHas('message.kind', 'stopped');
    ($this->start)($child, 'vaccines', ['by' => 'parent', 'agreed' => false])->assertSessionHasErrors('agreed');
    $teen = ($this->patient)('2012-01-01');
    ($this->start)($teen, 'pregnancy', ['by' => 'parent', 'base' => '2027-10-01'])->assertSessionHas('message.kind', 'stopped');
    ($this->start)($teen, 'pregnancy', ['by' => 'patient', 'base' => '2027-10-01'])->assertSessionHas('message.kind', 'done');
});

it('is for the care team of this centre only', function (): void {
    ($this->start)($id = ($this->patient)('1960-02-02', 'male'), 'pressure');
    $plan = ($this->plan)($id);
    at($this, PLAN_DESK, $this->centre)->get('/centre/programmes')->assertForbidden();
    at($this, PLAN_DESK, $this->centre)->get("/centre/programmes/{$plan}")->assertForbidden();
    $other = openCentre('Sunset', PLAN_OTHER);
    ($this->in)(fn () => StaffMember::query()->update(['roles' => ['centre-owner', 'nurse']]), $other);
    at($this, PLAN_OTHER, $other)->get("/centre/programmes/{$plan}")->assertNotFound();
    at($this, PLAN_OTHER, $other)->get("/centre/programmes/new/{$id}")->assertNotFound();
    ($this->turn)('back');
    ($this->nurse)()->get('/centre/programmes')->assertNotFound();
    $this->travel(60)->days();
    $this->artisan('care:remind');
    expect(($this->sent)())->toBe(0);
});

it('never starts a draft for real patients', function (): void {
    $id = ($this->patient)('1960-02-02', 'male');
    app()->detectEnvironment(fn (): string => 'production');

    try {
        ($this->in)(fn () => app(ProgrammeBook::class)->start(Patient::query()->findOrFail($id), 'pressure', '', [], ['by' => 'patient', 'because' => ''], true, true, Country::of('ZA'), StaffMember::query()->oldest()->firstOrFail()));
    } finally {
        app()->detectEnvironment(fn (): string => 'testing');
    }
})->throws(Refusal::class, 'No doctor or nurse has read');

it('shows a parent what comes next, and never the programme of a teenager', function (): void {
    $account = Account::forPhone(Phone::from(PLAN_MOTHER));
    $links = [];

    foreach ([['Amo', '2027-04-20', 'child', 'vaccines', []], ['Lindi', '2012-01-01', 'child', 'pregnancy', ['base' => '2027-10-01', 'by' => 'patient']]] as [$name, $born, $relation, $kind, $more]) {
        $file = ($this->patient)($born);
        $person = $account->people()->create(['first_name' => $name, 'last_name' => 'Dube', 'birth_date' => $born, 'relation' => $relation]);
        CareLink::create(['person_id' => $person->id, 'for_centre_id' => $this->centre->id, 'patient_id' => $file, 'checked_at' => now(), 'sees_all' => true]);
        ($this->start)($file, $kind, ['by' => 'parent', ...$more]);
        ($this->nurse)()->post('/centre/programmes/'.($this->plan)($file).'/booklet');
        $links[] = $file;
    }

    $mine = fn (): array => ($this->props)(at($this, PLAN_MOTHER)->withSession([KnowThePerson::OPEN => $account->id])->get('/me/care'))['plans'];
    expect($mine())->toHaveCount(1)->and($mine()[0])->toMatchArray(['who' => 'Amo', 'title' => 'Vaccines'])->and(json_encode($mine()))->not->toContain('Rotavirus')->not->toContain('birth"');
    ($this->nurse)()->post('/centre/programmes/'.($this->plan)($links[0]).'/phone', ['remind' => true, 'in_app' => false]);
    expect($mine())->toBe([]);
});

it('never lets a line be changed', function (): void {
    ($this->start)(($this->patient)('1960-02-02', 'male'), 'pressure');
    ($this->in)(fn () => DB::table('care_plan_lines')->update(['kind' => 'x']));
})->throws(QueryException::class);

it('counts care in time in the reports', function (): void {
    Update::query()->updateOrCreate(['key' => 'reports'], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);

    for ($i = 0; $i < 12; $i++) {
        ($this->start)($id = ($this->patient)('1960-02-02', 'male'), 'pressure', ['months' => ['visit' => 1]]);
        $plans[] = ($this->plan)($id);
    }

    $this->travelTo(new DateTimeImmutable('2027-07-07 10:00', new DateTimeZone('Africa/Johannesburg')));

    foreach (array_slice($plans, 0, 9) as $plan) {
        ($this->done)($plan, 'Regular visit: blood pressure and weight');
    }

    $this->travelTo(new DateTimeImmutable('2027-09-07 10:00', new DateTimeZone('Africa/Johannesburg')));
    $answer = ($this->props)(at($this, PLAN_OWNER, $this->centre)->get('/centre/reports/show?measure=inTime&split=month&period=quarter'))['answer'];
    // The time of the first visit ended in August: 9 of 12.
    expect($answer['total'])->toBe(75);
});
