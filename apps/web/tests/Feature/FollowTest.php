<?php

declare(strict_types=1);

use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Demo\DemoBench;
use App\Diary\DaysAway;
use App\FollowUps\FollowLine;
use App\FollowUps\FollowUp;
use App\FollowUps\ResultHand;
use App\FollowUps\StoryOrders;
use App\Identity\Account;
use App\Identity\Phone;
use App\Imaging\ImageExam;
use App\Imaging\ImageMachine;
use App\Lab\LabBench;
use App\Lab\LabOrder;
use App\Lab\LabSetup;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\Messages\CentreMessage;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Staff\HandOver;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Testing\TestResponse;

const FO_OWNER = '0821544001';
const FO_DOCTOR = '0821544002';
const FO_SECOND = '0821544003';
const FO_TECH = '0821544004';
const FO_NURSE = '0821544005';
const FO_DESK = '0821544006';
const FO_TALK = '0821544007';

beforeEach(function (): void {
    // A Monday.
    $this->travelTo(new DateTimeImmutable('2027-09-06 08:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Sunrise', FO_OWNER, 'hospital');
    $this->turn = function (array $keys = ['laboratory', 'lab-results', 'plain-results', 'imaging', 'follow-ups']): void {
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

        foreach ([[FO_DOCTOR, 'Dr Bongi', 'doctor-and-solo-gp'], [FO_SECOND, 'Dr Cele', 'doctor-and-solo-gp'], [FO_TECH, 'Tau', 'lab-technologist'], [FO_NURSE, 'Nurse Dora', 'nurse'], [FO_DESK, 'Eve', 'receptionist'], [FO_TALK, 'Femi', 'counsellor-psychologist-or-social-worker']] as [$phone, $name, $role]) {
            $this->ids[$phone] = app(Team::class)->invite(Phone::from($phone), $name, [$role], $this->owner)->id;
        }

        StaffMember::query()->where('status', 'invited')->update(['status' => 'active']);
        $this->lerato = app(PatientBook::class)->register(new PatientDetails('Lerato', 'Khumalo', '1980-04-15', 'female', 'none', null, null, 'cash', null), [], 1, $this->owner);
        $za = Country::of('ZA');
        $setup = app(LabSetup::class);
        $own = $setup->place(null, 'Ours', true, '', true, $this->owner);
        $away = $setup->place(null, 'Far away', false, '', true, $this->owner);

        // Invented numbers, only for this test.
        foreach ([['Potassium', $own, false], ['HIV test', $own, true], ['Lipids', $away, false]] as [$name, $lab, $careful]) {
            $test = $setup->test(null, ['lab_id' => $lab->id, 'name' => $name, 'tube' => 'gold', 'keep' => 'room', 'hours' => null, 'prepare' => '', 'alone' => false, 'active' => true, 'careful' => $careful], $za, $this->owner);
            $lab->own && $setup->parts($test, [['name' => $name, 'unit' => 'mmol/l', 'kind' => 'number', 'least' => '', 'most' => '', 'ranges' => [['sex' => 'any', 'from' => 0, 'to' => null, 'low' => '3.5', 'high' => '5.1', 'callLow' => '2.5', 'callHigh' => '6.5']]]], null, null, $za, $this->owner);
            $this->tests[$name] = $test->id;
        }
    });
    $this->as = fn (string $phone): object => at($this, $phone, $this->centre);
    $this->props = fn (TestResponse $r): array => $r->assertOk()->viewData('page')['props'];
    $this->order = fn (array $tests, array $more = [], string $who = FO_DOCTOR): TestResponse => ($this->as)($who)->postJson("/centre/tests/patients/{$this->lerato->id}", ['key' => (string) str()->uuid(), 'tests' => array_map(fn (string $t): string => $this->tests[$t], $tests), 'reason' => 'Tired', ...$more]);
    /** Ordered by this doctor, typed by one person and released by another. */
    $this->result = fn (string $value = '4.2', string $test = 'Potassium', string $by = FO_DOCTOR): string => ($this->in)(function () use ($value, $test, $by): string {
        $t = LabTest::query()->findOrFail($this->tests[$test]);
        $doctor = StaffMember::query()->findOrFail($this->ids[$by]);
        $work = app(DemoBench::class)->tube($this->lerato, $t, 30, false, $this->centre, $doctor);
        app(LabBench::class)->type($work, [$t->parts[0]['key'] => $value], '', '', false, 0, StaffMember::query()->findOrFail($this->ids[FO_TECH]));
        app(LabBench::class)->release($work->refresh(), [], 1, $this->centre, $this->owner);

        return $work->id;
    });
    $this->holder = fn (string $id): string => (string) ($this->in)(fn (): ?string => StaffMember::query()->find(LabWork::query()->findOrFail($id)->holder_id)?->name);
    $this->page = fn (string $who = FO_DOCTOR): array => ($this->props)(($this->as)($who)->get('/centre/follow-ups'))['page'];
    $this->make = fn (array $more = [], string $who = FO_DOCTOR): TestResponse => ($this->as)($who)->post("/centre/follow-ups/patients/{$this->lerato->id}", ['title' => 'Call about the pressure', 'who' => $this->ids[FO_DOCTOR], 'due' => '2027-09-06', 'key' => (string) str()->uuid(), ...$more]);
    $this->story = fn (string $who = FO_DOCTOR): array => ($this->props)(($this->as)($who)->get("/centre/patients/{$this->lerato->id}/story"));
    $this->sent = fn (string $template): int => ($this->in)(fn (): int => CentreMessage::query()->where('template', $template)->count());
});

/* ---------- Order from the note ---------- */

it('orders tests from the note without leaving it, and asks a second time about the same test', function (): void {
    ($this->order)([])->assertStatus(422);
    ($this->order)(['Potassium'])->assertCreated()->assertJsonPath('order.number', 1);
    expect(($this->order)(['Potassium'])->assertOk()->json('doubts.0'))->toContain('Potassium was ordered');
    ($this->order)(['Potassium'], ['sure' => true])->assertCreated()->assertJsonPath('order.number', 2);
    // The rules of the other page hold here too.
    ($this->order)(['HIV test'])->assertJsonValidationErrors('talked');
    ($this->order)(['Lipids'])->assertJsonValidationErrors('by');
    ($this->order)(['Potassium'], ['sure' => true], FO_DESK)->assertForbidden();
    expect(($this->in)(fn (): int => LabOrder::query()->count()))->toBe(2);
});

it('orders a picture from the note', function (): void {
    $exam = ($this->in)(function (): string {
        ImageMachine::query()->create(['name' => 'Room 1', 'kind' => 'xray', 'place' => 'Ground floor', 'from' => '08:00', 'until' => '16:00', 'active' => true]);

        return ImageExam::query()->create(['name' => 'Hand', 'kind' => 'xray', 'minutes' => 15, 'prepare' => '', 'sided' => true, 'womb' => false, 'asks' => [], 'active' => true, 'written_by' => $this->owner->id])->id;
    });
    $send = fn (array $more, string $who = FO_DOCTOR): TestResponse => ($this->as)($who)->postJson("/centre/imaging/patients/{$this->lerato->id}", ['key' => (string) str()->uuid(), 'exam' => $exam, 'reason' => 'Fell on it', ...$more]);
    $send([])->assertJsonValidationErrors('side');
    $send(['side' => 'left'])->assertCreated();
    expect($send(['side' => 'left'])->assertOk()->json('doubts'))->toHaveCount(1);
    $orders = ($this->story)()['orders'];
    expect($orders['exams'][0]['name'])->toBe('Hand')->and($orders['waiting'][0])->toMatchArray(['kind' => 'picture', 'what' => 'Hand, left', 'state' => 'wait']);
});

/* ---------- Results in the story ---------- */

it('brings results into the story, and never the name of an HIV test', function (): void {
    ($this->order)(['Potassium']);
    expect(($this->story)()['orders'])->waiting->toHaveCount(1)->tests->often->toBe([$this->tests['Potassium']]);
    $id = ($this->result)('5.6');
    ($this->result)('4.0', 'HIV test');
    $tests = collect(($this->story)()['entries'])->where('kind', 'test')->keyBy('id');
    expect($tests)->toHaveCount(2)->and($tests[$id])->toMatchArray(['title' => 'Potassium', 'text' => 'Potassium 5.6 mmol/l (above)'])->and($tests[$id]['result'])->toMatchArray(['seen' => false, 'call' => false, 'flag' => 'odd']);
    $all = json_encode(array_diff_key(($this->story)(), ['orders' => 0]));
    expect($all)->toContain(StoryOrders::CAREFUL)->not->toContain('HIV test 4');
    // Somebody who reads notes, but orders no tests, sees no result.
    expect(collect(($this->story)(FO_TALK)['entries'])->where('kind', 'test'))->toHaveCount(0)->and(($this->story)(FO_TALK)['orders']['tests'])->toBeNull();
});

/* ---------- Follow-ups ---------- */

it('gives something to do a person and a day, and keeps every step', function (): void {
    ($this->make)(['title' => ''])->assertSessionHasErrors('title');
    ($this->make)(['due' => '2027-09-05'])->assertSessionHasErrors('due');
    ($this->make)(['who' => $this->ids[FO_DESK]])->assertSessionHas('message.kind', 'stopped');
    ($this->make)([], FO_DESK)->assertForbidden();
    ($this->make)()->assertSessionHas('message.kind', 'done');
    ($this->make)(['who' => $this->ids[FO_NURSE], 'title' => 'Measure again', 'due' => '2027-09-10'])->assertSessionHas('message.kind', 'done');
    expect(($this->sent)('task_given'))->toBe(1);
    $page = ($this->page)();
    expect($page['numbers'])->toMatchArray(['today' => 1, 'late' => 0])->and($page['given'][0])->toMatchArray(['title' => 'Measure again', 'who' => 'Nurse Dora'])->and(($this->props)(($this->as)(FO_DOCTOR)->get('/centre'))['follow'])->toBe(1);
    $id = $page['rows'][0]['id'];
    ($this->as)(FO_DOCTOR)->post("/centre/follow-ups/{$id}/move", ['due' => '2027-09-08', 'words' => ''])->assertSessionHasErrors('words');
    ($this->as)(FO_DOCTOR)->post("/centre/follow-ups/{$id}/move", ['due' => '2027-09-08', 'words' => 'Nobody at home'])->assertSessionHas('message.kind', 'done');
    ($this->as)(FO_DOCTOR)->post("/centre/follow-ups/{$id}/hand", ['who' => $this->ids[FO_SECOND]])->assertSessionHas('message.kind', 'done');
    ($this->as)(FO_SECOND)->post("/centre/follow-ups/{$id}/done", ['words' => 'She is fine'])->assertSessionHas('message.kind', 'done');
    ($this->as)(FO_SECOND)->post("/centre/follow-ups/{$id}/done")->assertSessionHas('message.kind', 'stopped');
    expect(($this->in)(fn (): array => FollowLine::query()->where('follow_id', $id)->orderBy('id')->get()->pluck('words')->all()))->toBe(['Written down for Dr Bongi, until 6 Sep 2027', 'Moved from 6 Sep 2027 to 8 Sep 2027: Nobody at home', 'Given to Dr Cele', 'Done: She is fine']);
    expect(fn () => ($this->in)(fn () => FollowLine::query()->delete()))->toThrow(QueryException::class);
});

it('shows every doctor what is late for days or belongs to somebody who has left', function (): void {
    ($this->make)();
    $sees = fn (string $who): int => count(($this->page)($who)['rows']);
    expect([$sees(FO_SECOND), $sees(FO_NURSE)])->toBe([0, 0]);
    $this->travel(3)->days();
    expect([$sees(FO_SECOND), $sees(FO_NURSE)])->toBe([1, 0])->and(($this->page)(FO_SECOND)['rows'][0]['late'])->toBe(3);
    ($this->make)(['who' => $this->ids[FO_NURSE], 'due' => '2027-12-01']);
    expect($sees(FO_SECOND))->toBe(1);
    ($this->in)(fn () => StaffMember::query()->whereKey($this->ids[FO_NURSE])->update(['status' => 'left']));
    expect($sees(FO_SECOND))->toBe(2);
});

it('makes the next step of the patient a follow-up, and ends it when the test is ordered again', function (): void {
    $id = ($this->result)('5.6');
    $show = fn (array $more): TestResponse => ($this->as)(FO_DOCTOR)->post("/centre/tests/letters/{$id}/show", ['seen' => 1, 'head' => 'small', 'lang' => 'en', 'advice' => 'A little high', ...$more])->assertSessionHasNoErrors();
    $open = fn (): array => ($this->in)(fn (): array => FollowUp::query()->whereNull('done_at')->get()->map(fn (FollowUp $f): array => [$f->title, $f->due_on])->all());
    $show(['next' => 'none']);
    expect($open())->toBe([]);
    $show(['next' => 'call']);
    expect($open())->toBe([['Call the patient about Potassium', '2027-09-06']]);
    // Other words: the old step does not count any more.
    $show(['next' => 'again', 'next_on' => '2027-12-06']);
    expect($open())->toBe([['Test again: Potassium', '2027-12-06']]);
    $this->travel(30)->days();
    ($this->order)(['Potassium'])->assertCreated();
    expect($open())->toBe([])->and(($this->in)(fn (): array => FollowUp::query()->orderBy('created_at')->orderBy('id')->pluck('ended')->all()))->toEqualCanonicalizing(['gone', 'again']);
});

it('looks for the paper of another laboratory', function (): void {
    ($this->order)(['Lipids'], ['by' => 'patient'])->assertCreated();
    expect(($this->in)(fn (): array => FollowUp::query()->sole()->only(['title', 'due_on', 'source'])))->toBe(['title' => 'Has the result come? Order 1, Lipids', 'due_on' => '2027-09-09', 'source' => 'order']);
    $this->travel(2)->days();
    // Never taken, so it also stands under "no result yet".
    expect(($this->page)()['tests'][0])->toMatchArray(['tests' => ['Lipids'], 'days' => 2, 'state' => 'wait']);
});

it('sends one message in the morning for what is due today', function (): void {
    ($this->make)();
    ($this->make)(['title' => 'Something else']);
    ($this->make)(['due' => '2027-09-07']);
    $this->artisan('follow:morning')->assertSuccessful();
    expect(($this->sent)('follow_today'))->toBe(1);
    ($this->turn)(['laboratory']);
    $this->artisan('follow:morning');
    expect(($this->sent)('follow_today'))->toBe(1);
});

it('hands follow-ups over when somebody is away', function (): void {
    ($this->make)();
    $r = ($this->in)(function (): array {
        $of = StaffMember::query()->findOrFail($this->ids[FO_DOCTOR]);
        $lines = app(HandOver::class)->lines($of, '2027-09-06', '2027-09-10', Country::of('ZA'), $this->owner);

        return [$lines, app(HandOver::class)->give($of, '2027-09-06', '2027-09-10', array_column($lines, 'id'), $this->ids[FO_SECOND], $this->centre, $this->owner)];
    });
    expect($r[0][0])->toMatchArray(['kind' => 'follow', 'patient' => 'Lerato Khumalo'])->and($r[1]['given'])->toBe(1)->and(($this->page)(FO_SECOND)['rows'])->toHaveCount(1);
});

/* ---------- A result that cannot wait ---------- */

it('always gives a result that cannot wait to one person by name, and passes it on', function (): void {
    ($this->as)(FO_DOCTOR)->put('/centre/follow-ups/duty', ['people' => [$this->ids[FO_SECOND], $this->ids[FO_NURSE]]])->assertSessionHas('message.kind', 'done');
    $id = ($this->result)('7.2');
    expect(($this->holder)($id))->toBe('Dr Bongi')->and(($this->sent)('result_now'))->toBe(1);
    $watch = function (int $minutes): void {
        $this->travel($minutes)->minutes();
        $this->artisan('results:watch')->assertSuccessful();
    };
    $watch(10);
    expect(($this->holder)($id))->toBe('Dr Bongi');
    $watch(5);
    expect(($this->holder)($id))->toBe('Dr Cele')->and(($this->sent)('result_now'))->toBe(2);
    expect(($this->page)(FO_SECOND)['urgent'][0])->toMatchArray(['mine' => true, 'holder' => 'Dr Cele', 'test' => 'Potassium'])->and(($this->props)(($this->as)(FO_SECOND)->get('/centre'))['follow'])->toBe(1);
    // Nobody is left who was not asked, so the first one is reminded.
    $watch(15);
    expect(($this->holder)($id))->toBe('Dr Bongi');
    ($this->as)(FO_DOCTOR)->postJson("/centre/tests/results/{$id}/seen", ['seen' => 1])->assertOk();
    $watch(15);
    expect(($this->in)(fn (): array => ResultHand::query()->orderBy('id')->pluck('why')->all()))->toBe(['asked', 'duty', 'again']);
});

it('gives a name also to a result that came out before the switch was on', function (): void {
    ($this->turn)(['laboratory', 'lab-results', 'plain-results']);
    $id = ($this->result)('7.4');
    expect(($this->holder)($id))->toBe('');
    ($this->turn)(['laboratory', 'lab-results', 'plain-results', 'follow-ups']);
    $this->artisan('results:watch')->assertSuccessful();
    expect(($this->holder)($id))->not->toBe('');
});

it('skips who is away, and stops after some rounds', function (): void {
    ($this->in)(fn () => DaysAway::query()->create(['staff_member_id' => $this->ids[FO_DOCTOR], 'first_day' => '2027-09-01', 'last_day' => '2027-09-30']));
    $id = ($this->result)('7.2');
    expect(($this->holder)($id))->toBe('Dr Cele');

    foreach (range(1, 12) as $i) {
        $this->travel(15)->minutes();
        $this->artisan('results:watch');
    }

    expect(($this->in)(fn (): int => ResultHand::query()->count()))->toBe(8);
});

it('names somebody also in a centre where only the person who asked is a doctor and is away', function (): void {
    ($this->in)(function (): void {
        StaffMember::query()->whereKey($this->ids[FO_SECOND])->update(['status' => 'left']);
        DaysAway::query()->create(['staff_member_id' => $this->ids[FO_DOCTOR], 'first_day' => '2027-09-01', 'last_day' => '2027-09-30']);
    });
    expect(($this->holder)(($this->result)('7.2')))->toBe('Dr Bongi');
});

/* ---------- App and switch ---------- */

it('works the same in the care app', function (): void {
    $this->token = function (string $who): string {
        $t = Account::forPhone(Phone::from($who))->createToken('a phone');
        $t->accessToken->forceFill(['second_step_at' => now()])->save();
        app('auth')->forgetGuards();

        return $t->plainTextToken;
    };
    $api = fn (string $way, string $path, array $data = [], string $who = FO_DOCTOR): TestResponse => $this->withToken(($this->token)($who))->json($way, "/api/v1/centres/{$this->centre->id}{$path}", $data);
    $api('POST', "/tests/patients/{$this->lerato->id}", ['key' => (string) str()->uuid(), 'tests' => [$this->tests['Potassium']], 'reason' => 'Tired'])->assertCreated();
    $api('POST', "/follow-ups/patients/{$this->lerato->id}", ['title' => 'Call her', 'who' => $this->ids[FO_DOCTOR], 'due' => '2027-09-06', 'key' => (string) str()->uuid()])->assertCreated();
    $id = $api('GET', '/follow-ups')->assertOk()->assertJsonPath('page.numbers.today', 1)->json('page.rows.0.id');
    $api('POST', "/follow-ups/{$id}/done", ['words' => 'Told her'])->assertOk()->assertJsonPath('message.kind', 'done');
    $api('GET', '/follow-ups', [], FO_DESK)->assertForbidden();
});

it('goes back to the old way when the switch is off', function (): void {
    ($this->make)();
    ($this->turn)(['laboratory', 'lab-results', 'plain-results']);
    ($this->as)(FO_DOCTOR)->get('/centre/follow-ups')->assertNotFound();
    ($this->make)()->assertNotFound();
    $id = ($this->result)('7.2');
    expect(($this->holder)($id))->toBe('')->and(($this->sent)('result_now'))->toBe(1);
    $story = ($this->story)();
    expect($story['orders'])->toBeNull()->and(collect($story['entries'])->where('kind', 'test'))->toHaveCount(0)->and(($this->props)(($this->as)(FO_DOCTOR)->get('/centre'))['follow'])->toBeNull();
    ($this->order)(['Lipids'], ['by' => 'patient'])->assertCreated();
    expect(($this->in)(fn (): int => FollowUp::query()->count()))->toBe(1);
});
