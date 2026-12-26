<?php

declare(strict_types=1);

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Phone;
use App\Lab\LabMachine;
use App\Lab\LabPhrase;
use App\Lab\LabResultLine;
use App\Lab\LabSample;
use App\Lab\LabSign;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\Lab\Signatures;
use App\Messages\CentreMessage;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Safety\WorkPaper;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

const G_OWNER = '0821533001';
const G_DOCTOR = '0821533002';
const G_TECH = '0821533003';
const G_TECH2 = '0821533004';
const G_TAKER = '0821533005';
const G_NURSE = '0821533006';
const G_DESK = '0821533007';
const G_ME = '0721533008';

beforeEach(function (): void {
    // A Monday.
    $this->travelTo(new DateTimeImmutable('2027-09-06 08:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Sunrise', G_OWNER, 'hospital');
    $this->turn = function (array $keys = ['laboratory', 'lab-results', 'signing']): void {
        Update::query()->delete();
        array_map(fn (string $k) => Update::query()->create(['key' => $k, 'state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]), $keys);
        app()->forgetScopedInstances();
    };
    ($this->turn)();
    $this->in = function (Closure $work, ?Centre $c = null): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run(($c ?? $this->centre)->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->oldest()->firstOrFail();

        foreach ([[G_DOCTOR, 'doctor-and-solo-gp'], [G_TECH, 'lab-technologist'], [G_TECH2, 'pathologist'], [G_TAKER, 'sample-collector'], [G_NURSE, 'nurse'], [G_DESK, 'receptionist']] as [$phone, $role]) {
            app(Team::class)->invite(Phone::from($phone), "P {$phone}", [$role], $owner);
        }

        StaffMember::query()->where('status', 'invited')->update(['status' => 'active']);
        $new = fn (string $first, string $born, ?string $phone = null): string => app(PatientBook::class)->register(new PatientDetails($first, 'Khumalo', $born, 'female', 'none', null, $phone, 'cash', null, $phone === null ? null : 'yes'), [], 1, $owner)->id;
        $this->lerato = $new('Lerato', '1980-04-15', '+27721532099');
        $this->naledi = $new('Naledi', '1991-09-02');
    });
    $this->as = fn (string $phone): object => at($this, $phone, $this->centre);
    $this->props = fn (TestResponse $r): array => $r->assertOk()->viewData('page')['props'];
    ($this->as)(G_OWNER)->post('/centre/tests/setup/places', ['name' => 'Ours', 'own' => true])->assertSessionHas('message.kind', 'done');
    $lab = ($this->props)(($this->as)(G_OWNER)->get('/centre/tests/setup'))['labs'][0]['id'];

    foreach ([['Potassium', 'gold', false], ['HIV test', 'red', true], ['Strip', 'urine', false]] as [$name, $tube, $careful]) {
        ($this->as)(G_OWNER)->post('/centre/tests/setup/tests', ['lab' => $lab, 'name' => $name, 'tube' => $tube, 'keep' => 'room', 'careful' => $careful, 'copied' => true])->assertSessionHas('message.kind', 'done');
    }

    $this->tests = collect(($this->props)(($this->as)(G_OWNER)->get('/centre/tests/setup'))['tests'])->pluck('id', 'name')->all();
    ($this->as)(G_OWNER)->post('/centre/bench/machines', ['name' => 'Analyser', 'hours' => 24, 'copied' => true, 'levels' => [['name' => 'Low control', 'unit' => 'mmol/l', 'low' => '2,8', 'high' => '3.2'], ['name' => 'High control', 'unit' => 'mmol/l', 'low' => '5.8', 'high' => '6.2']]])->assertSessionHasNoErrors();
    $this->machine = ($this->in)(fn (): string => LabMachine::query()->sole()->id);
    // Invented numbers, only for this test.
    $this->number = ['name' => 'Potassium', 'unit' => 'mmol/l', 'kind' => 'number', 'least' => '1', 'most' => '12', 'ranges' => [['sex' => 'any', 'from' => 18, 'low' => '3.5', 'high' => '5.1', 'callLow' => '2.5', 'callHigh' => '6.5']]];
    $this->pick = ['name' => 'Answer', 'kind' => 'pick', 'words' => [['word' => 'Not found'], ['word' => 'Found', 'flag' => 'odd'], ['word' => 'Found, a lot', 'flag' => 'call']]];
    $this->describe = fn (string $test, array $parts, ?string $machine = null, ?int $minutes = null) => ($this->as)(G_OWNER)->post("/centre/bench/tests/{$this->tests[$test]}", ['parts' => $parts, 'machine' => $machine, 'minutes' => $minutes, 'copied' => true]);
    ($this->describe)('Potassium', [$this->number], $this->machine, 60)->assertSessionHasNoErrors();
    ($this->describe)('HIV test', [$this->pick])->assertSessionHasNoErrors();
    $this->key = fn (string $test): string => ($this->in)(fn (): string => LabTest::query()->findOrFail($this->tests[$test])->parts[0]['key']);
    $this->measure = function (string $low = '3.0', string $high = '6.0', string $words = '', string $who = G_TECH): TestResponse {
        $keys = ($this->in)(fn (): array => array_column(LabMachine::query()->sole()->levels, 'key'));

        return ($this->as)($who)->post("/centre/bench/machines/{$this->machine}/check", ['values' => array_combine($keys, [$low, $high]), 'words' => $words]);
    };
    /** Ordered, taken and received. */
    $this->tube = function (string $test = 'Potassium', ?string $patient = null, array $more = []): string {
        $patient ??= $this->lerato;
        ($this->as)(G_DOCTOR)->post("/centre/tests/patients/{$patient}", ['key' => (string) str()->uuid(), 'tests' => [$this->tests[$test]], 'reason' => 'Tired', 'sure' => true, 'talked' => true, ...$more])->assertSessionHasNoErrors();
        $s = ($this->in)(fn (): string => LabSample::query()->latest('created_at')->orderByDesc('id')->firstOrFail()->id);
        $born = ($this->in)(fn (): string => Patient::query()->findOrFail($patient)->birth_date);
        ($this->as)(G_TAKER)->post("/centre/tests/take/{$patient}", ['born' => $born, 'name' => true, 'way' => 'said', 'samples' => [$s]])->assertSessionHas('message.kind', 'done');
        ($this->as)(G_TAKER)->post("/centre/tests/samples/{$s}/taken", ['code' => ($this->in)(fn (): string => (string) LabSample::query()->findOrFail($s)->code)])->assertSessionHas('message.kind', 'done');
        ($this->as)(G_TECH)->post("/centre/tests/samples/{$s}/answer", ['to' => 'here'])->assertSessionHas('message.kind', 'done');

        return ($this->in)(fn (): string => LabWork::query()->where('sample_id', $s)->firstOrFail()->id);
    };
    $this->work = fn (string $id): LabWork => ($this->in)(fn (): LabWork => LabWork::query()->findOrFail($id));
    $this->type = fn (string $id, string $value, string $who = G_TECH, array $more = [], string $test = 'Potassium') => ($this->as)($who)->post("/centre/bench/{$id}/type", ['seen' => ($this->work)($id)->version, 'values' => [($this->key)($test) => $value], ...$more]);
    $this->release = fn (string $id, string $who = G_TECH2, array $more = []) => ($this->as)($who)->post("/centre/bench/{$id}/release", ['seen' => ($this->work)($id)->version, 'compared' => true, ...$more]);
    $this->sent = fn (string $template): int => ($this->in)(fn (): int => CentreMessage::query()->where('template', $template)->count());

    /** The laboratory writes down who signs, and if usual ones may go together. */
    $this->rule = fn (string $signer = 'any', bool $grouped = true, string $jump = '') => ($this->as)(G_OWNER)->post("/centre/bench/tests/{$this->tests['Potassium']}", ['parts' => [['key' => ($this->key)('Potassium'), ...$this->number, 'jump' => $jump]], 'machine' => $this->machine, 'copied' => true, 'signer' => $signer, 'grouped' => $grouped]);
    $this->sheet = fn (string $who = G_TECH2): array => ($this->props)(($this->as)($who)->get('/centre/bench/sign'))['page'];
    $this->why = fn (string $who = G_TECH2): array => array_column(($this->sheet)($who)['rows'], 'why', 'id');
    /** @param  list<string>  $ids */
    $this->sign = fn (array $ids, string $who = G_TECH2, array $more = []) => ($this->as)($who)->post('/centre/bench/sign', ['rows' => array_map(fn (string $id): array => ['id' => $id, 'seen' => ($this->work)($id)->version], $ids), 'compared' => true, ...$more]);
    /** Typed by the technologist. */
    $this->ready = function (string $value = '4.2', ?string $patient = null, array $more = []): string {
        $id = ($this->tube)('Potassium', $patient);
        ($this->type)($id, $value, more: $more)->assertSessionHasNoErrors();

        return $id;
    };
    ($this->measure)();
});

/* ---------- Together ---------- */

it('signs usual results together, each with an own signature', function (): void {
    ($this->rule)()->assertSessionHasNoErrors();
    $ids = [($this->ready)(), ($this->ready)('4.6', $this->naledi)];
    expect(($this->why)())->toEqual([$ids[0] => [], $ids[1] => []]);
    ($this->sign)($ids, G_TECH2, ['compared' => false])->assertSessionHasErrors('compared');
    ($this->sign)($ids)->assertSessionHas('message.title', '2 results are signed');
    ($this->in)(function () use ($ids): void {
        $signs = LabSign::query()->get();
        expect($signs)->toHaveCount(2)->and($signs->pluck('group_id')->unique())->toHaveCount(1)->and($signs->pluck('group_id')->first())->not->toBeNull()->and($signs->pluck('name')->unique()->all())->toBe(['P '.G_TECH2])->and($signs->every(fn (LabSign $s): bool => $s->pathologist))->toBeTrue()
            ->and(LabWork::query()->whereKey($ids)->where('state', 'out')->count())->toBe(2)
            ->and(LabResultLine::query()->where('work_id', $ids[0])->get()->pluck('words')->implode('|'))->toContain('Signed together with others');
    });
    // Pressed twice.
    ($this->sign)($ids)->assertSessionHas('message.kind', 'stopped');
    expect(($this->in)(fn (): int => LabSign::query()->count()))->toBe(2);
    $sheet = ($this->sheet)();
    expect(end($sheet['days']['together']))->toBe(2)->and(end($sheet['days']['alone']))->toBe(0)->and($sheet['numbers']['minutes'])->toBe(0);
});

it('never lets anything special slip into a group, whatever the page sends', function (): void {
    ($this->rule)(jump: '20')->assertSessionHasNoErrors();
    $usual = ($this->ready)('4.0');
    ($this->sign)([$usual])->assertSessionHas('message.kind', 'done');
    $this->travel(1)->hours();
    $ids = [
        'odd' => ($this->ready)('5.9', $this->naledi), 'jump' => ($this->ready)('5.0'), 'words' => ($this->ready)('4.1', null, ['words' => 'A little clotted']),
        'far' => ($this->ready)('0.9', $this->naledi, ['sure' => true]), 'fine' => ($this->ready)('4.7'),
    ];
    $why = ($this->why)();
    expect($why[$ids['odd']])->toBe(['odd'])->and($why[$ids['jump']])->toBe(['jump'])->and($why[$ids['words']])->toBe(['words'])->and($why[$ids['far']])->toContain('odd', 'far')->and($why[$ids['fine']])->toBe([]);
    ($this->sign)(array_values($ids))->assertSessionHas('message.text', 'Not signed: 4. They have changed, or need a look one by one.');
    expect(($this->in)(fn (): array => LabWork::query()->where('state', 'typed')->pluck('id')->sort()->values()->all()))->toBe(collect($ids)->except('fine')->sort()->values()->all());
    // Sent back and typed again: somebody was in doubt.
    ($this->as)(G_TECH2)->post("/centre/bench/{$ids['odd']}/back", ['seen' => 1, 'why' => 'Look again']);
    ($this->type)($ids['odd'], '4.9');
    expect(($this->why)()[$ids['odd']])->toBe(['again']);
    // The own work, and a test that the laboratory did not allow. An own value is not shown: it has to be typed again blind.
    expect(($this->why)(G_TECH)[$ids['jump']])->toBe(['jump', 'mine'])->and(collect(($this->sheet)(G_TECH)['rows'])->firstWhere('id', $ids['jump'])['values'])->toBe([]);
    ($this->rule)(grouped: false);
    ($this->sign)([$ids['odd']])->assertSessionHas('message.kind', 'stopped');
});

it('signs nothing together when the machine failed, the page is old or the kinds are mixed', function (): void {
    ($this->rule)();
    [$a, $b] = [($this->ready)(), ($this->ready)('4.4', $this->naledi)];
    ($this->as)(G_TECH2)->post('/centre/bench/sign', ['rows' => [['id' => $a, 'seen' => 7]], 'compared' => true])->assertSessionHas('message.kind', 'stopped');
    $this->travel(25)->hours();
    expect(($this->why)()[$a])->toBe(['machine']);
    ($this->sign)([$a, $b])->assertSessionHas('message.kind', 'stopped');
    ($this->measure)();
    ($this->describe)('HIV test', [$this->pick]);
    $hiv = ($this->tube)('HIV test');
    ($this->type)($hiv, 'Not found', test: 'HIV test');
    expect(($this->why)()[$hiv])->toContain('careful', 'alone');
    ($this->sign)([$a, $hiv])->assertSessionHas('message.text', 'Sign one kind of test at a time.');
    $many = array_map(fn (int $i): array => ['id' => (string) str()->uuid(), 'seen' => 1], range(1, 21));
    ($this->as)(G_TECH2)->post('/centre/bench/sign', ['rows' => $many, 'compared' => true])->assertSessionHas('message.kind', 'stopped');
    expect(($this->in)(fn (): int => LabSign::query()->count()))->toBe(0);
});

it('finds the last result also in a file that was joined', function (): void {
    ($this->rule)(jump: '10');
    ($this->sign)([($this->ready)('4.0', $this->naledi)]);
    ($this->in)(fn () => Patient::query()->whereKey($this->naledi)->update(['merged_into' => $this->lerato]));
    $this->travel(1)->hours();
    ($this->ready)('4.9');
    expect(array_values(($this->why)()))->toBe([['jump']]);
    expect(Signatures::jumps('', '9', '1'))->toBeFalse()->and(Signatures::jumps('10', '4.4', '4.0'))->toBeFalse()->and(Signatures::jumps('10', '4.5', '4.0'))->toBeTrue()->and(Signatures::jumps('10', '1', '0'))->toBeTrue()->and(Signatures::jumps('10', '<0.1', '0.1'))->toBeFalse();
});

/* ---------- Only a pathologist ---------- */

it('keeps a test for the pathologist, but never lets a life wait for a signature', function (): void {
    ($this->rule)('pathologist')->assertSessionHasNoErrors();
    $id = ($this->ready)();
    // The doctor may release elsewhere, not here.
    ($this->release)($id, G_DOCTOR)->assertSessionHas('message.kind', 'stopped');
    ($this->sign)([$id], G_DOCTOR)->assertSessionHas('message.kind', 'stopped');
    expect(($this->work)($id)->state)->toBe('typed');
    ($this->release)($id, more: ['comment' => 'As before. No new test is needed.'])->assertSessionHas('message.kind', 'done');
    expect(($this->work)($id))->sign->toBe('done');
    $letter = ($this->props)(($this->as)(G_DOCTOR)->get("/centre/tests/results/{$id}"))['page'];
    expect($letter['signs'][0])->toMatchArray(['kind' => 'sign', 'words' => 'As before. No new test is needed.', 'name' => 'P '.G_TECH2, 'paper' => '', 'pathologist' => true, 'counts' => true])->and($letter['phrases'])->toBe([]);

    $urgent = ($this->ready)('6.9', $this->naledi);
    ($this->release)($urgent, G_DOCTOR)->assertSessionHas('message.title', 'Released. Now call');
    expect(($this->work)($urgent))->sign->toBe('open')->call->toBe('open');
    expect(($this->props)(($this->as)(G_DOCTOR)->get("/centre/tests/results/{$urgent}"))['page']['row']['sign'])->toBe('open');
    ($this->as)(G_DOCTOR)->post("/centre/tests/results/{$urgent}/seen", ['seen' => 1]);
    expect(array_column(($this->sheet)()['later'], 'id'))->toBe([$urgent]);
    ($this->as)(G_DOCTOR)->post("/centre/bench/{$urgent}/later", ['seen' => 1])->assertForbidden();
    ($this->as)(G_TECH2)->post("/centre/bench/{$urgent}/later", ['seen' => 1, 'words' => 'I agree. Please repeat it today.'])->assertSessionHas('message.kind', 'done');
    ($this->as)(G_TECH2)->post("/centre/bench/{$urgent}/later", ['seen' => 1])->assertSessionHas('message.kind', 'stopped');
    // New words: the doctor has to read it again.
    expect(($this->work)($urgent))->sign->toBe('done')->seen_at->toBeNull();
});

it('needs a pathologist in the team before a test can wait for one', function (): void {
    ($this->in)(fn () => StaffMember::query()->where('status', 'active')->get()->first(fn (StaffMember $m): bool => $m->name === 'P '.G_TECH2)?->update(['status' => 'stopped']));
    ($this->rule)('pathologist')->assertSessionHasErrors('signer');
    ($this->rule)('any')->assertSessionHasNoErrors();
    ($this->rule)('somebody')->assertSessionHasErrors('signer');
    ($this->rule)(jump: '0')->assertSessionHasErrors('parts.0.jump');
});

it('lets the pathologist say that a result cannot wait, and nobody else', function (): void {
    $id = ($this->ready)('5.4');
    ($this->release)($id, G_DOCTOR, ['now' => true]);
    expect(($this->work)($id)->call)->toBe('');
    $id = ($this->ready)('5.4', $this->naledi);
    ($this->release)($id, more: ['now' => true, 'comment' => 'Together with the other test this is urgent.'])->assertSessionHas('message.title', 'Released. Now call');
    expect(($this->work)($id))->call->toBe('open')->flag->toBe('call')->and(($this->sent)('result_now'))->toBe(1);
});

/* ---------- Words ---------- */

it('adds words later without losing the first ones, and the doctor reads it again', function (): void {
    ($this->in)(function (): void {
        $me = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->name === 'P '.G_TECH2);
        WorkPaper::create(['staff_member_id' => $me->id, 'kind' => 'hpcsa', 'number' => 'MP 0123456', 'ends_on' => '2027-12-31']);
    });
    $id = ($this->ready)();
    ($this->release)($id, more: ['comment' => 'First words'])->assertSessionHas('message.kind', 'done');
    ($this->as)(G_DOCTOR)->post("/centre/tests/results/{$id}/seen", ['seen' => 1]);
    ($this->as)(G_TECH2)->post("/centre/bench/{$id}/more", ['seen' => 1, 'words' => ''])->assertSessionHasErrors('words');
    ($this->as)(G_NURSE)->post("/centre/bench/{$id}/more", ['seen' => 1, 'words' => 'Something'])->assertForbidden();
    ($this->as)(G_TECH2)->post("/centre/bench/{$id}/more", ['seen' => 1, 'words' => 'Second words'])->assertSessionHas('message.kind', 'done');
    $signs = ($this->props)(($this->as)(G_DOCTOR)->get("/centre/tests/results/{$id}"))['page']['signs'];
    expect(array_column($signs, 'words'))->toBe(['First words', 'Second words'])->and($signs[0]['paper'])->toBe('MP 0123456')->and(($this->work)($id)->seen_at)->toBeNull();
    // Under a new version stand only the words for that version.
    ($this->type)($id, '4.4', more: ['reason' => 'Wrong line']);
    ($this->release)($id);
    expect(array_column(($this->props)(($this->as)(G_DOCTOR)->get("/centre/tests/results/{$id}"))['page']['signs'], 'counts'))->toBe([false, false, true]);
    // Locked, and nobody can change a signature. Not even the program.
    expect(json_encode(($this->in)(fn (): array => DB::table('lab_signs')->get()->all())))->not->toContain('First words')->not->toContain('0123456')->not->toContain(G_TECH2);
    expect(fn () => ($this->in)(fn () => DB::table('lab_signs')->update(['words' => null])))->toThrow(QueryException::class, 'permission denied');
});

it('keeps the ready sentences of the laboratory', function (): void {
    $save = fn (array $x, string $who = G_TECH2) => ($this->as)($who)->post('/centre/bench/phrases', $x);
    $save(['title' => '', 'words' => ''])->assertSessionHasErrors(['title', 'words']);
    $save(['title' => 'Repeat', 'words' => 'Please repeat this test in two weeks.'], G_NURSE)->assertForbidden();
    $save(['title' => 'Repeat', 'words' => 'Please repeat this test in two weeks.'])->assertSessionHas('message.kind', 'done');
    $save(['title' => 'Repeat', 'words' => 'Please repeat this test in one month.']);
    expect(array_column(($this->sheet)()['phrases'], 'words'))->toBe(['Please repeat this test in one month.']);
    $id = ($this->in)(fn (): string => LabPhrase::query()->sole()->id);
    ($this->as)(G_TECH2)->post("/centre/bench/phrases/{$id}/gone")->assertSessionHas('message.kind', 'done');
    expect(($this->sheet)()['phrases'])->toBe([]);
});

/* ---------- Nobody confirms ---------- */

it('raises the alarm once when nobody confirms a result that cannot wait', function (): void {
    ($this->release)($id = ($this->ready)('6.9'));
    expect(($this->sent)('result_now'))->toBe(1);
    $this->travel(29)->minutes();
    $this->artisan('results:watch')->assertSuccessful();
    expect(($this->sent)('result_now'))->toBe(1);
    $this->travel(2)->minutes();
    $this->artisan('results:watch');
    // The doctor and the pathologist.
    expect(($this->sent)('result_now'))->toBe(3)->and(($this->sheet)()['calls'][0])->toMatchArray(['id' => $id, 'raised' => true, 'out' => 31]);
    $this->artisan('results:watch');
    expect(($this->sent)('result_now'))->toBe(3)->and(($this->in)(fn (): string => LabResultLine::query()->get()->pluck('words')->implode('|')))->toContain('Nobody confirmed it for 30 minutes. 2 people got a message');
    ($this->as)(G_TECH)->post("/centre/bench/{$id}/told", ['who' => 'Dr P', 'how' => 'phone', 'reached' => true, 'read_back' => true]);
    $sheet = ($this->sheet)();
    expect($sheet['calls'])->toBe([])->and($sheet['numbers'])->toMatchArray(['calls' => 1, 'inTime' => 0]);
});

/* ---------- Who, and the switch ---------- */

it('opens the page only for who may release, and closes it with the switch', function (): void {
    ($this->rule)('pathologist');
    $id = ($this->ready)();

    foreach ([G_NURSE, G_DESK, G_TAKER, G_OWNER] as $who) {
        ($this->as)($who)->get('/centre/bench/sign')->assertForbidden();
        ($this->sign)([$id], $who)->assertForbidden();
    }

    $other = openCentre('Moonlight', '0821533099', 'hospital');
    ($this->turn)(['laboratory', 'lab-results']);
    ($this->as)(G_TECH2)->get('/centre/bench/sign')->assertNotFound();
    ($this->sign)([$id])->assertNotFound();
    ($this->as)(G_TECH2)->post("/centre/bench/{$id}/more", ['seen' => 1, 'words' => 'Something'])->assertNotFound();
    ($this->as)(G_TECH2)->post('/centre/bench/phrases', ['title' => 'Repeat', 'words' => 'Something'])->assertNotFound();
    $this->artisan('results:watch')->assertSuccessful();
    // Nothing gets stuck: a second person releases it as before, without a signature.
    ($this->release)($id, G_DOCTOR)->assertSessionHas('message.kind', 'done');
    expect(($this->work)($id)->state)->toBe('out')->and(($this->in)(fn (): int => LabSign::query()->count()))->toBe(0)->and(($this->in)(fn (): int => LabSign::query()->count(), $other))->toBe(0);
});

it('makes a filled desk of a pathologist to try', function (): void {
    config(['platform.demo' => true]);
    Update::query()->delete();
    $this->artisan('demo:centre', ['phone' => '0821533090', 'name' => 'Sign demo', '--sign' => '0821533091'])->assertSuccessful();
    $centre = Centre::query()->where('name', 'Sign demo')->sole();
    $asked = 0;
    $page = at($this, '0821533091', $centre);
    DB::listen(function () use (&$asked): void {
        $asked++;
    });
    $sheet = $page->get('/centre/bench/sign')->assertOk()->viewData('page')['props']['page'];
    expect($asked)->toBeLessThan(70);
    $free = array_filter($sheet['rows'], fn (array $r): bool => $r['why'] === []);
    expect(count($free))->toBe(8)->and(count($sheet['later']))->toBe(1)->and($sheet['phrases'])->toHaveCount(3)->and(array_sum($sheet['days']['together']))->toBeGreaterThan(5);
});
