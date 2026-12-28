<?php

declare(strict_types=1);

use App\Activity\Activity;
use App\Centres\CentreHome;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Demo\DemoBench;
use App\Diary\DaysAway;
use App\FollowUps\StoryOrders;
use App\Identity\Account;
use App\Identity\Phone;
use App\Inbox\OrderSet;
use App\Inbox\ResultStandIn;
use App\Lab\LabBench;
use App\Lab\LabOrder;
use App\Lab\LabSetup;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\Messages\CentreMessage;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Testing\TestResponse;

const RI_OWNER = '0821555001';
const RI_DOCTOR = '0821555002';
const RI_SECOND = '0821555003';
const RI_TECH = '0821555004';
const RI_NURSE = '0821555005';
const RI_DESK = '0821555006';
const RI_TALK = '0821555007';

beforeEach(function (): void {
    // A Monday.
    $this->travelTo(new DateTimeImmutable('2027-09-06 08:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Sunrise', RI_OWNER, 'hospital');
    $this->turn = function (array $keys = ['laboratory', 'lab-results', 'plain-results', 'imaging', 'follow-ups', 'order-sets', 'result-inbox']): void {
        Update::query()->delete();
        array_map(fn (string $k) => Update::query()->create(['key' => $k, 'state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]), $keys);
        app()->forgetScopedInstances();
    };
    ($this->turn)();
    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    $this->ids = [];
    ($this->in)(function (): void {
        $this->owner = StaffMember::query()->oldest()->firstOrFail();

        foreach ([[RI_DOCTOR, 'Dr Bongi', 'doctor-and-solo-gp'], [RI_SECOND, 'Dr Cele', 'doctor-and-solo-gp'], [RI_TECH, 'Tau', 'lab-technologist'], [RI_NURSE, 'Nurse Dora', 'nurse'], [RI_DESK, 'Eve', 'receptionist'], [RI_TALK, 'Femi', 'counsellor-psychologist-or-social-worker']] as [$phone, $name, $role]) {
            $this->ids[$phone] = app(Team::class)->invite(Phone::from($phone), $name, [$role], $this->owner)->id;
        }

        StaffMember::query()->where('status', 'invited')->update(['status' => 'active']);
        $this->lerato = app(PatientBook::class)->register(new PatientDetails('Lerato', 'Khumalo', '1980-04-15', 'female', 'none', null, null, 'cash', null), [], 1, $this->owner);
        $za = Country::of('ZA');
        $setup = app(LabSetup::class);
        $own = $setup->place(null, 'Ours', true, '', true, $this->owner);
        $away = $setup->place(null, 'Far away', false, '', true, $this->owner);

        // Invented numbers, only for this test.
        foreach ([['Potassium', $own, false], ['Sodium', $own, false], ['HIV test', $own, true], ['Lipids', $away, false]] as [$name, $lab, $careful]) {
            $test = $setup->test(null, ['lab_id' => $lab->id, 'name' => $name, 'tube' => 'gold', 'keep' => 'room', 'hours' => null, 'prepare' => '', 'alone' => false, 'active' => true, 'careful' => $careful], $za, $this->owner);
            $lab->own && $setup->parts($test, [['name' => $name, 'unit' => 'mmol/l', 'kind' => 'number', 'least' => '', 'most' => '', 'ranges' => [['sex' => 'any', 'from' => 0, 'to' => null, 'low' => '3.5', 'high' => '5.1', 'callLow' => '2.5', 'callHigh' => '6.5']]]], null, null, $za, $this->owner);
            $this->tests[$name] = $test->id;
        }
    });
    $this->as = fn (string $phone): object => at($this, $phone, $this->centre);
    $this->props = fn (TestResponse $r): array => $r->assertOk()->viewData('page')['props'];
    $this->order = fn (array $tests, array $more = [], string $who = RI_DOCTOR): TestResponse => ($this->as)($who)->postJson("/centre/tests/patients/{$this->lerato->id}", ['key' => (string) str()->uuid(), 'tests' => array_map(fn (string $t): string => $this->tests[$t], $tests), 'reason' => 'Tired', ...$more]);
    /** Ordered by this doctor, typed by one person and released by another. */
    $this->result = fn (string $value = '4.2', string $test = 'Potassium', string $by = RI_DOCTOR): string => ($this->in)(function () use ($value, $test, $by): string {
        $t = LabTest::query()->findOrFail($this->tests[$test]);
        $doctor = StaffMember::query()->findOrFail($this->ids[$by]);
        $work = app(DemoBench::class)->tube($this->lerato, $t, 30, false, $this->centre, $doctor);
        app(LabBench::class)->type($work, [$t->parts[0]['key'] => $value], '', '', false, 0, StaffMember::query()->findOrFail($this->ids[RI_TECH]));
        app(LabBench::class)->release($work->refresh(), [], 1, $this->centre, $this->owner);

        return $work->id;
    });
    $this->holder = fn (string $id): string => (string) ($this->in)(fn (): ?string => StaffMember::query()->find(LabWork::query()->findOrFail($id)->holder_id)?->name);
    $this->page = fn (string $who = RI_DOCTOR): array => ($this->props)(($this->as)($who)->get('/centre/results'))['page'];
    $this->kinds = fn (string $who = RI_DOCTOR): array => array_column(($this->page)($who)['rows'], 'kind');
    $this->stand = fn (array $more = [], string $who = RI_DOCTOR): TestResponse => ($this->as)($who)->post('/centre/results/stand-ins', ['who' => $this->ids[RI_DOCTOR], 'cover' => $this->ids[RI_SECOND], 'first' => '2027-09-06', 'last' => '2027-09-10', ...$more]);
    $this->keep = fn (array $tests, array $more = [], string $who = RI_DOCTOR): TestResponse => ($this->as)($who)->postJson('/centre/results/sets', ['name' => 'Heart', 'tests' => array_map(fn (string $t): string => $this->tests[$t], $tests), ...$more]);
    $this->quick = fn (string $who = RI_DOCTOR): ?array => ($this->story)($who)['orders']['tests']['quick'];
    $this->story = fn (string $who = RI_DOCTOR): array => ($this->props)(($this->as)($who)->get("/centre/patients/{$this->lerato->id}/story"));
    $this->version = fn (string $id): int => ($this->in)(fn (): int => LabWork::query()->findOrFail($id)->version);
    $this->sent = fn (string $template): int => ($this->in)(fn (): int => CentreMessage::query()->where('template', $template)->count());
});

/* ---------- Fewer taps in an order ---------- */

it('keeps tests as a set for one person or for everybody, and offers it in the note and on the page of tests', function (): void {
    ($this->keep)(['Potassium', 'Sodium'], ['reason' => 'Blood pressure'])->assertCreated();
    $set = ($this->quick)()['sets'][0];
    expect($set)->toMatchArray(['name' => 'Heart', 'names' => ['Potassium', 'Sodium'], 'reason' => 'Blood pressure', 'mine' => true, 'may' => true, 'partly' => false])->and(($this->quick)(RI_SECOND)['sets'])->toBe([]);
    ($this->keep)(['Potassium', 'Sodium'], ['name' => 'heart'])->assertJsonValidationErrors('name');
    ($this->keep)(['Potassium', 'Sodium', 'Lipids'], ['all' => true, 'name' => 'Yearly'])->assertCreated();
    expect(array_column(($this->quick)(RI_SECOND)['sets'], 'name'))->toBe(['Yearly']);
    expect(($this->props)(($this->as)(RI_SECOND)->get("/centre/tests/patients/{$this->lerato->id}"))['file']['quick']['sets'][0]['name'])->toBe('Yearly');
    // Nobody else takes a set of somebody away.
    ($this->as)(RI_SECOND)->deleteJson("/centre/results/sets/{$set['id']}")->assertNotFound();
    ($this->as)(RI_DOCTOR)->deleteJson("/centre/results/sets/{$set['id']}")->assertOk();
    expect(array_column(($this->quick)()['sets'], 'name'))->toBe(['Yearly'])->and(($this->in)(fn (): int => OrderSet::query()->count()))->toBe(2);
});

it('never puts a test with rules of its own into a set, and refuses a set of one', function (): void {
    ($this->keep)(['Potassium', 'HIV test'])->assertStatus(409);
    ($this->keep)(['Potassium'])->assertStatus(409);
    ($this->keep)(['Potassium', 'Sodium'], ['name' => ''])->assertJsonValidationErrors('name');
    ($this->keep)(['Potassium', 'Sodium'], [], RI_DESK)->assertForbidden();
    expect(($this->in)(fn (): int => OrderSet::query()->count()))->toBe(0);
    // It became careful later: then it falls out, and the page says that something is missing.
    ($this->keep)(['Potassium', 'Sodium', 'Lipids'])->assertCreated();
    ($this->in)(fn () => LabTest::query()->whereKey($this->tests['Lipids'])->update(['careful' => true]));
    expect(($this->quick)()['sets'][0])->toMatchArray(['names' => ['Potassium', 'Sodium'], 'partly' => true]);
});

it('offers what this patient had the last time, and says when something is left out', function (): void {
    expect(($this->quick)()['last'])->toBeNull();
    ($this->order)(['Potassium', 'HIV test'], ['talked' => true])->assertCreated();
    expect(($this->quick)()['last'])->toMatchArray(['at' => '2027-09-06', 'names' => ['Potassium'], 'partly' => true]);
    // The name of the other one is said nowhere.
    expect(json_encode(($this->quick)()['last']))->not->toContain('HIV');
});

it('takes no question about safety away', function (): void {
    ($this->keep)(['Potassium', 'Lipids'])->assertCreated();
    $all = ($this->quick)()['sets'][0]['names'];
    ($this->order)($all, ['reason' => ''])->assertJsonValidationErrors('reason');
    ($this->order)($all)->assertJsonValidationErrors('by');
    ($this->order)($all, ['by' => 'patient'])->assertCreated();
    expect(($this->order)($all, ['by' => 'patient'])->assertOk()->json('doubts'))->toHaveCount(2);
});

it('never answers a new order with an old one', function (): void {
    $key = (string) str()->uuid();
    ($this->order)(['Potassium'], ['key' => $key])->assertCreated()->assertJsonPath('order.number', 1);
    // The same tap twice is one order.
    ($this->order)(['Potassium'], ['key' => $key])->assertCreated()->assertJsonPath('order.number', 1);
    ($this->order)(['Sodium'], ['key' => $key])->assertStatus(409);
    expect(($this->in)(fn (): int => LabOrder::query()->count()))->toBe(1);
});

/* ---------- One list for all results ---------- */

it('puts everything that waits into one list, what cannot wait on top', function (): void {
    $usual = ($this->result)('4.2');
    $odd = ($this->result)('5.6');
    $now = ($this->result)('7.0');
    $page = ($this->page)();
    expect(array_column($page['rows'], 'id'))->toBe([$now, $odd, $usual])->and(array_column($page['rows'], 'kind'))->toBe(['now', 'odd', 'result'])->and($page['numbers'])->toBe(['now' => 1, 'fresh' => 2, 'questions' => 0, 'tell' => 0]);
    // No value stands in the list before somebody opens it.
    expect(json_encode($page['rows']))->not->toContain('5.6')->and(($this->kinds)(RI_SECOND))->toBe([]);
    $look = ($this->as)(RI_DOCTOR)->getJson("/centre/results/look/{$odd}")->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('look');
    expect($look['values'][0])->toMatchArray(['value' => '5.6', 'flag' => 'high'])->and($look['test'])->toBe('Potassium');
    expect(($this->in)(fn (): int => Activity::query()->where('action', 'lab.result')->count()))->toBe(1);
    ($this->as)(RI_DOCTOR)->post("/centre/tests/results/{$odd}/seen", ['seen' => $look['version']])->assertSessionHas('message.kind', 'done');
    expect(($this->kinds)())->toBe(['now', 'result']);
    ($this->as)(RI_DESK)->get('/centre/results')->assertForbidden();
    ($this->as)(RI_DESK)->getJson("/centre/results/look/{$odd}")->assertForbidden();
});

it('hides the name of a test with rules of its own, also that it is not as usual', function (): void {
    ($this->result)('5.6', 'HIV test');
    $row = ($this->page)()['rows'][0];
    expect($row)->toMatchArray(['what' => StoryOrders::CAREFUL, 'kind' => 'result', 'odd' => false, 'careful' => true])->and(json_encode($row))->not->toContain('HIV');
});

it('counts in the menu once: under Results, and not under Tests and Follow-up too', function (): void {
    ($this->result)('4.2');
    ($this->result)('7.0');
    $frame = ($this->props)(($this->as)(RI_DOCTOR)->get('/centre/results'));
    expect($frame['inbox'])->toBe(2)->and($frame['lab'])->toBe(0)->and($frame['follow'])->toBe(0)->and(count($frame['page']['rows']))->toBe(2);
    // The care app has no such page yet: there nothing may fall out of the count.
    $home = ($this->in)(fn (): array => app(CentreHome::class)->frame($this->centre, StaffMember::query()->findOrFail($this->ids[RI_DOCTOR]), true));
    expect($home['inbox'])->toBeNull()->and($home['follow'])->toBe(1)->and($home['lab'])->toBe(2);
    ($this->turn)(['laboratory', 'lab-results', 'plain-results', 'imaging', 'follow-ups']);
    $old = ($this->props)(($this->as)(RI_DOCTOR)->get('/centre/follow-ups'));
    expect($old['inbox'])->toBeNull()->and($old['lab'])->toBe(2)->and($old['follow'])->toBe(1)->and(($this->quick)())->toBeNull();
    ($this->as)(RI_DOCTOR)->get('/centre/results')->assertNotFound();
    ($this->stand)()->assertNotFound();
    ($this->keep)(['Potassium', 'Sodium'])->assertNotFound();
});

it('shows a question, and what nobody has told the patient', function (): void {
    $id = ($this->result)('4.2');
    ($this->as)(RI_DOCTOR)->post("/centre/tests/results/{$id}/seen", ['seen' => ($this->version)($id)]);
    expect(($this->kinds)())->toBe([]);
    $this->travel(8)->days();
    $row = ($this->page)()['rows'][0];
    expect($row)->toMatchArray(['kind' => 'tell', 'id' => $id, 'for' => ''])->and(($this->kinds)(RI_SECOND))->toBe([]);
    ($this->as)(RI_DOCTOR)->post("/centre/tests/letters/{$id}/told", ['words' => 'On the phone'])->assertSessionHas('message.kind', 'done');
    expect(($this->kinds)())->toBe([]);
});

/* ---------- Who stands in ---------- */

it('gives the results of a doctor who is away to the colleague, and takes them back', function (): void {
    $id = ($this->result)('4.2');
    ($this->stand)()->assertSessionHas('message.kind', 'done');
    expect(($this->sent)('stand_in'))->toBe(1);
    $page = ($this->page)(RI_SECOND);
    expect($page['standing'])->toBe(['Dr Bongi'])->and($page['rows'][0])->toMatchArray(['id' => $id, 'for' => 'Dr Bongi']);
    // One that cannot wait goes to the colleague at once, and not to a phone on a beach.
    $now = ($this->result)('7.0');
    expect(($this->holder)($now))->toBe('Dr Cele')->and(($this->kinds)(RI_SECOND)[0])->toBe('now');
    // The colleague reads it, with the own name.
    ($this->as)(RI_SECOND)->post("/centre/tests/results/{$id}/seen", ['seen' => ($this->version)($id)])->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn (): ?string => LabWork::query()->findOrFail($id)->seen_by))->toBe($this->ids[RI_SECOND]);
    $stand = $page['stands'][0]['id'];
    ($this->as)(RI_NURSE)->post("/centre/results/stand-ins/{$stand}/end")->assertNotFound();
    ($this->as)(RI_SECOND)->post("/centre/results/stand-ins/{$stand}/end")->assertSessionHas('message.kind', 'done');
    expect(($this->page)(RI_SECOND)['standing'])->toBe([]);
    $this->travel(1)->minutes();
    expect(($this->holder)(($this->result)('7.1')))->toBe('Dr Bongi');
});

it('starts and ends on the days that were written down', function (): void {
    ($this->stand)(['first' => '2027-09-08', 'last' => '2027-09-09'])->assertSessionHas('message.kind', 'done');
    expect(($this->page)(RI_SECOND)['standing'])->toBe([]);
    $this->travelTo(new DateTimeImmutable('2027-09-08 00:05', new DateTimeZone('Africa/Johannesburg')));
    expect(($this->page)(RI_SECOND)['standing'])->toBe(['Dr Bongi']);
    $this->travelTo(new DateTimeImmutable('2027-09-10 00:05', new DateTimeZone('Africa/Johannesburg')));
    expect(($this->page)(RI_SECOND)['standing'])->toBe([]);
});

it('lets nobody stand in who cannot, and no circle', function (): void {
    ($this->stand)(['cover' => $this->ids[RI_DOCTOR]])->assertSessionHasErrors('cover');
    ($this->stand)(['cover' => $this->ids[RI_DESK]])->assertSessionHasErrors('cover');
    // A nurse may order tests, but a doctor needs a doctor.
    ($this->stand)(['cover' => $this->ids[RI_NURSE]])->assertSessionHasErrors('cover');
    ($this->stand)(['first' => '2027-09-05'])->assertSessionHasErrors('first');
    ($this->stand)(['last' => '2027-09-05'])->assertSessionHasErrors('last');
    ($this->stand)(['last' => '2027-12-01'])->assertSessionHasErrors('last');
    ($this->stand)(['who' => $this->ids[RI_SECOND], 'cover' => $this->ids[RI_DOCTOR]])->assertSessionHas('message.kind', 'stopped');
    ($this->stand)()->assertSessionHas('message.kind', 'done');
    ($this->stand)()->assertSessionHas('message.kind', 'stopped');
    ($this->stand)(['who' => $this->ids[RI_SECOND], 'cover' => $this->ids[RI_DOCTOR]], RI_SECOND)->assertSessionHasErrors('cover');
    expect(($this->in)(fn (): int => ResultStandIn::query()->count()))->toBe(1);
    // An owner who is a doctor too writes it down for somebody who is ill. Others do it under People.
    ($this->stand)(['who' => $this->ids[RI_NURSE], 'cover' => $this->ids[RI_SECOND]], RI_OWNER)->assertForbidden();
    ($this->in)(fn () => $this->owner->update(['roles' => [...$this->owner->roles, 'doctor-and-solo-gp']]));
    ($this->stand)(['who' => $this->ids[RI_NURSE], 'cover' => $this->ids[RI_SECOND]], RI_OWNER)->assertSessionHas('message.kind', 'done');
});

it('finds somebody also when nobody was written down: the list for urgent results, then the next doctor', function (): void {
    ($this->result)('4.2');
    ($this->in)(fn () => DaysAway::query()->create(['staff_member_id' => $this->ids[RI_DOCTOR], 'first_day' => '2027-09-06', 'last_day' => '2027-09-07']));
    ($this->as)(RI_OWNER)->put('/centre/follow-ups/duty', ['people' => [$this->ids[RI_SECOND]]]);
    expect(($this->page)(RI_SECOND)['standing'])->toBe(['Dr Bongi']);
});

it('forgets the stand-ins when the switch is off', function (): void {
    ($this->stand)();
    ($this->turn)(['laboratory', 'lab-results', 'plain-results', 'follow-ups']);
    expect(($this->holder)(($this->result)('7.0')))->toBe('Dr Bongi');
});

it('keeps lists and stand-ins of one centre away from another, and nothing can be deleted', function (): void {
    ($this->keep)(['Potassium', 'Sodium'])->assertCreated();
    ($this->stand)();
    $other = openCentre('Other', '0821555099', 'hospital');
    app()->forgetScopedInstances();
    expect(app(CentreContext::class)->run($other->id, fn (): array => [OrderSet::query()->count(), ResultStandIn::query()->count()]))->toBe([0, 0]);
    foreach ([OrderSet::class, ResultStandIn::class] as $model) {
        expect(fn () => ($this->in)(fn () => $model::query()->delete()))->toThrow(QueryException::class);
    }
});

it('gives the care app the same list, with the values only after a tap', function (): void {
    $work = ($this->result)('4.2');
    $token = Account::forPhone(Phone::from(RI_DOCTOR))->createToken('phone');
    $token->accessToken->forceFill(['second_step_at' => now()])->save();
    $api = function (string $way, string $path, array $said = []) use ($token): TestResponse {
        app('auth')->forgetGuards();
        app()->forgetScopedInstances();

        return $this->withToken($token->plainTextToken)->json($way, "/api/v1/centres/{$this->centre->id}/{$path}", $said);
    };
    $page = $api('GET', 'results')->assertOk()->json('page');
    expect($page['rows'][0])->toMatchArray(['kind' => 'result', 'patient' => 'Lerato Khumalo'])->and($page['elsewhere'])->toBe([])->and(json_encode($page))->not->toContain('4.2');
    expect($api('GET', "results/{$work}")->assertOk()->json('look.values.0.value'))->toBe('4.2');
    $api('POST', "results/{$work}/told", ['words' => 'x'])->assertUnprocessable();
    ($this->turn)(['laboratory', 'lab-results']);
    $api('GET', 'results')->assertNotFound();
});
