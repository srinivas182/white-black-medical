<?php

declare(strict_types=1);

use App\Booking\BookingSettings;
use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Account;
use App\Identity\Phone;
use App\Lab\BenchReport;
use App\Lab\LabMachine;
use App\Lab\LabMachineCheck;
use App\Lab\LabResult;
use App\Lab\LabResultLine;
use App\Lab\LabSample;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\Lab\ValueReader;
use App\Messages\CentreMessage;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

const B_OWNER = '0821522001';
const B_DOCTOR = '0821522002';
const B_TECH = '0821522003';
const B_TECH2 = '0821522004';
const B_TAKER = '0821522005';
const B_NURSE = '0821522006';
const B_DESK = '0821522007';
const B_ME = '0721522008';

beforeEach(function (): void {
    // A Monday.
    $this->travelTo(new DateTimeImmutable('2027-09-06 08:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Sunrise', B_OWNER, 'hospital');
    $this->turn = function (array $keys = ['laboratory', 'lab-results']): void {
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

        foreach ([[B_DOCTOR, 'doctor-and-solo-gp'], [B_TECH, 'lab-technologist'], [B_TECH2, 'pathologist'], [B_TAKER, 'sample-collector'], [B_NURSE, 'nurse'], [B_DESK, 'receptionist']] as [$phone, $role]) {
            app(Team::class)->invite(Phone::from($phone), "P {$phone}", [$role], $owner);
        }

        StaffMember::query()->where('status', 'invited')->update(['status' => 'active']);
        $new = fn (string $first, string $born, ?string $phone = null): string => app(PatientBook::class)->register(new PatientDetails($first, 'Khumalo', $born, 'female', 'none', null, $phone, 'cash', null, $phone === null ? null : 'yes'), [], 1, $owner)->id;
        $this->lerato = $new('Lerato', '1980-04-15', '+27721522099');
        $this->naledi = $new('Naledi', '1991-09-02');
    });
    $this->as = fn (string $phone): object => at($this, $phone, $this->centre);
    $this->props = fn (TestResponse $r): array => $r->assertOk()->viewData('page')['props'];
    ($this->as)(B_OWNER)->post('/centre/tests/setup/places', ['name' => 'Ours', 'own' => true])->assertSessionHas('message.kind', 'done');
    $lab = ($this->props)(($this->as)(B_OWNER)->get('/centre/tests/setup'))['labs'][0]['id'];

    foreach ([['Potassium', 'gold', false], ['HIV test', 'red', true], ['Strip', 'urine', false]] as [$name, $tube, $careful]) {
        ($this->as)(B_OWNER)->post('/centre/tests/setup/tests', ['lab' => $lab, 'name' => $name, 'tube' => $tube, 'keep' => 'room', 'careful' => $careful, 'copied' => true])->assertSessionHas('message.kind', 'done');
    }

    $this->tests = collect(($this->props)(($this->as)(B_OWNER)->get('/centre/tests/setup'))['tests'])->pluck('id', 'name')->all();
    ($this->as)(B_OWNER)->post('/centre/bench/machines', ['name' => 'Analyser', 'hours' => 24, 'copied' => true, 'levels' => [['name' => 'Low control', 'unit' => 'mmol/l', 'low' => '2,8', 'high' => '3.2'], ['name' => 'High control', 'unit' => 'mmol/l', 'low' => '5.8', 'high' => '6.2']]])->assertSessionHasNoErrors();
    $this->machine = ($this->in)(fn (): string => LabMachine::query()->sole()->id);
    // Invented numbers, only for this test.
    $this->number = ['name' => 'Potassium', 'unit' => 'mmol/l', 'kind' => 'number', 'least' => '1', 'most' => '12', 'ranges' => [['sex' => 'any', 'from' => 18, 'low' => '3.5', 'high' => '5.1', 'callLow' => '2.5', 'callHigh' => '6.5']]];
    $this->pick = ['name' => 'Answer', 'kind' => 'pick', 'words' => [['word' => 'Not found'], ['word' => 'Found', 'flag' => 'odd'], ['word' => 'Found, a lot', 'flag' => 'call']]];
    $this->describe = fn (string $test, array $parts, ?string $machine = null, ?int $minutes = null) => ($this->as)(B_OWNER)->post("/centre/bench/tests/{$this->tests[$test]}", ['parts' => $parts, 'machine' => $machine, 'minutes' => $minutes, 'copied' => true]);
    ($this->describe)('Potassium', [$this->number], $this->machine, 60)->assertSessionHasNoErrors();
    ($this->describe)('HIV test', [$this->pick])->assertSessionHasNoErrors();
    $this->key = fn (string $test): string => ($this->in)(fn (): string => LabTest::query()->findOrFail($this->tests[$test])->parts[0]['key']);
    $this->measure = function (string $low = '3.0', string $high = '6.0', string $words = '', string $who = B_TECH): TestResponse {
        $keys = ($this->in)(fn (): array => array_column(LabMachine::query()->sole()->levels, 'key'));

        return ($this->as)($who)->post("/centre/bench/machines/{$this->machine}/check", ['values' => array_combine($keys, [$low, $high]), 'words' => $words]);
    };
    /** Ordered, taken and received. */
    $this->tube = function (string $test = 'Potassium', ?string $patient = null, array $more = []): string {
        $patient ??= $this->lerato;
        ($this->as)(B_DOCTOR)->post("/centre/tests/patients/{$patient}", ['key' => (string) str()->uuid(), 'tests' => [$this->tests[$test]], 'reason' => 'Tired', 'sure' => true, 'talked' => true, ...$more])->assertSessionHasNoErrors();
        $s = ($this->in)(fn (): string => LabSample::query()->latest('created_at')->orderByDesc('id')->firstOrFail()->id);
        $born = ($this->in)(fn (): string => Patient::query()->findOrFail($patient)->birth_date);
        ($this->as)(B_TAKER)->post("/centre/tests/take/{$patient}", ['born' => $born, 'name' => true, 'way' => 'said', 'samples' => [$s]])->assertSessionHas('message.kind', 'done');
        ($this->as)(B_TAKER)->post("/centre/tests/samples/{$s}/taken", ['code' => ($this->in)(fn (): string => (string) LabSample::query()->findOrFail($s)->code)])->assertSessionHas('message.kind', 'done');
        ($this->as)(B_TECH)->post("/centre/tests/samples/{$s}/answer", ['to' => 'here'])->assertSessionHas('message.kind', 'done');

        return ($this->in)(fn (): string => LabWork::query()->where('sample_id', $s)->firstOrFail()->id);
    };
    $this->work = fn (string $id): LabWork => ($this->in)(fn (): LabWork => LabWork::query()->findOrFail($id));
    $this->type = fn (string $id, string $value, string $who = B_TECH, array $more = [], string $test = 'Potassium') => ($this->as)($who)->post("/centre/bench/{$id}/type", ['seen' => ($this->work)($id)->version, 'values' => [($this->key)($test) => $value], ...$more]);
    $this->release = fn (string $id, string $who = B_TECH2, array $more = []) => ($this->as)($who)->post("/centre/bench/{$id}/release", ['seen' => ($this->work)($id)->version, 'compared' => true, ...$more]);
    $this->sent = fn (string $template): int => ($this->in)(fn (): int => CentreMessage::query()->where('template', $template)->count());
});

/* ---------- Values and ranges ---------- */

it('compares a value with the range of this person, and says so when there is none', function (): void {
    ($this->in)(function (): void {
        $part = ['key' => 'k', 'words' => [], ...$this->number];
        $part['ranges'] = [['sex' => 'female', 'from' => 18, 'to' => 60, 'low' => '3.5', 'high' => '5.1', 'callLow' => '2.5', 'callHigh' => '6.5']];
        $flag = fn (string $v, string $on = '2027-09-06'): string => app(ValueReader::class)->read([$part], ['k' => $v], Patient::query()->findOrFail($this->lerato), now()->parse($on), true)[0]['flag'];
        expect($flag('4'))->toBe('')->and($flag('3.5'))->toBe('')->and($flag('5,2'))->toBe('high')->and($flag('3.4'))->toBe('low')->and($flag('6.6'))->toBe('call')->and($flag('<2.4'))->toBe('call')
            // With 61 years there is no range, and nobody may think that all is well.
            ->and($flag('9', '2041-09-06'))->toBe('none');
    });
    expect([ValueReader::number('5,4'), ValueReader::number('< 0.1'), ValueReader::number('5.4.1'), ValueReader::number('five'), ValueReader::number('')])->toBe([5.4, 0.1, null, null, null]);
});

it('takes only ranges that make sense, and never two for the same person', function (): void {
    $r = fn (array $more): array => [...$this->number, 'ranges' => [[...$this->number['ranges'][0], ...$more]]];
    ($this->describe)('Potassium', [$r(['low' => '6', 'high' => '5'])])->assertSessionHasErrors('parts.0.ranges.0');
    ($this->describe)('Potassium', [$r(['callHigh' => '4'])])->assertSessionHasErrors('parts.0.ranges.0');
    ($this->describe)('Potassium', [[...$this->number, 'ranges' => [$this->number['ranges'][0], ['sex' => 'female', 'from' => 50, 'low' => '3', 'high' => '5']]]])->assertSessionHasErrors('parts.0.ranges.1');
    ($this->describe)('HIV test', [['name' => 'Answer', 'kind' => 'pick', 'words' => [['word' => 'Found']]]])->assertSessionHasErrors('parts.0.words');
    ($this->as)(B_TAKER)->post("/centre/bench/tests/{$this->tests['Potassium']}", ['parts' => [$this->number], 'copied' => true])->assertForbidden();
});

/* ---------- Two people ---------- */

it('lets one person type and another one release, and the doctor reads it only then', function (): void {
    ($this->measure)()->assertSessionHas('message.kind', 'done');
    $id = ($this->tube)();
    ($this->as)(B_DOCTOR)->get("/centre/tests/results/{$id}")->assertNotFound();
    ($this->type)($id, '4.2')->assertSessionHasNoErrors();
    // Whoever typed it cannot release it.
    ($this->release)($id, B_TECH)->assertSessionHas('message.kind', 'stopped');
    ($this->as)(B_DOCTOR)->get("/centre/tests/results/{$id}")->assertNotFound();
    ($this->release)($id, B_TECH2, ['compared' => false])->assertSessionHasErrors('compared');
    ($this->release)($id)->assertSessionHas('message.kind', 'done');
    expect(($this->props)(($this->as)(B_DOCTOR)->get('/centre'))['lab'])->toBe(1);
    $letters = ($this->props)(($this->as)(B_DOCTOR)->get('/centre/tests'))['letters'];
    expect(array_column($letters, 'id'))->toBe([$id]);
    $page = ($this->props)(($this->as)(B_DOCTOR)->get("/centre/tests/results/{$id}"))['page'];
    expect($page['versions'][0]['values'][0])->toMatchArray(['value' => '4.2', 'low' => '3.5', 'high' => '5.1', 'flag' => '']);
    ($this->as)(B_DOCTOR)->post("/centre/tests/results/{$id}/seen", ['seen' => 1, 'words' => 'Again in a month'])->assertSessionHas('message.kind', 'done');
    expect(($this->props)(($this->as)(B_DOCTOR)->get('/centre'))['lab'])->toBe(0)->and(($this->sent)('result_now'))->toBe(0);
    // In the database nobody reads a value without the key of the centre.
    expect(json_encode(($this->in)(fn (): array => [DB::table('lab_results')->get()->all(), DB::table('lab_works')->get()->all()])))->not->toContain('4.2')->not->toContain('Potassium');
});

it('stops a slip of the finger, and an old page', function (): void {
    ($this->measure)();
    $id = ($this->tube)();
    ($this->type)($id, '')->assertSessionHasErrors();
    ($this->type)($id, 'four')->assertSessionHasErrors();
    ($this->type)($id, '42')->assertSessionHasErrors();
    ($this->type)($id, '14', more: ['sure' => true])->assertSessionHasNoErrors();
    ($this->as)(B_TECH2)->post("/centre/bench/{$id}/release", ['seen' => 0 + 9, 'compared' => true])->assertSessionHas('message.kind', 'stopped');
    // The second person sees that it is wrong.
    ($this->as)(B_TECH2)->post("/centre/bench/{$id}/back", ['seen' => 1, 'why' => 'The machine shows 4.1'])->assertSessionHas('message.kind', 'done');
    expect(($this->work)($id)->state)->toBe('todo');
    ($this->type)($id, '4.1');
    ($this->release)($id);
    expect(($this->work)($id)->version)->toBe(2)->and(($this->in)(fn (): int => LabResult::query()->count()))->toBe(2);
});

it('lets somebody who works alone release only what was typed twice without looking', function (): void {
    ($this->measure)();
    $id = ($this->tube)();
    ($this->in)(fn () => StaffMember::query()->where('status', 'active')->get()->reject(fn (StaffMember $m): bool => $m->name === 'P '.B_TECH || in_array('centre-owner', $m->roles, true))->each(fn (StaffMember $m) => $m->update(['status' => 'stopped'])));
    ($this->type)($id, '4.2');
    $page = ($this->props)(($this->as)(B_TECH)->get("/centre/bench/{$id}"))['page'];
    expect($page['blind'])->toBeTrue()->and($page['versions'][0]['values'])->toBe([])->and($page['may']['release'])->toBeTrue();
    ($this->release)($id, B_TECH, ['values' => [($this->key)('Potassium') => '4.3']])->assertSessionHasErrors();
    ($this->release)($id, B_TECH, ['values' => [($this->key)('Potassium') => '4,2']])->assertSessionHasNoErrors();
    expect(($this->work)($id)->state)->toBe('out')->and(($this->in)(fn (): string => LabResultLine::query()->orderByDesc('id')->firstOrFail()->words))->toContain('Typed twice by the same person');
});

/* ---------- Corrections ---------- */

it('corrects with a reason as a new version, and the first one stays', function (): void {
    ($this->measure)();
    $id = ($this->tube)();
    ($this->type)($id, '4.2');
    ($this->release)($id);
    ($this->as)(B_DOCTOR)->post("/centre/tests/results/{$id}/show", ['seen' => 1, 'advice' => 'All is well'])->assertSessionHas('message.kind', 'done');
    ($this->type)($id, '5.9')->assertSessionHasErrors('reason');
    ($this->type)($id, '5.9', more: ['reason' => 'Wrong line of the machine'])->assertSessionHasNoErrors();
    // Until the second person says so, the old one counts, and the page of the doctor says that it is being corrected.
    $page = ($this->props)(($this->as)(B_DOCTOR)->get("/centre/tests/results/{$id}"))['page'];
    expect($page['versions'])->toHaveCount(1)->and($page['row']['corrects'])->toBeTrue();
    ($this->as)(B_DOCTOR)->post("/centre/tests/results/{$id}/show", ['seen' => 2, 'advice' => 'All is well'])->assertSessionHas('message.kind', 'stopped');
    ($this->release)($id)->assertSessionHas('message.kind', 'done');
    $row = ($this->props)(($this->as)(B_DOCTOR)->get("/centre/tests/results/{$id}"))['page']['row'];
    expect($row)->toMatchArray(['corrected' => true, 'shown' => 'old', 'seen' => null])->and(($this->sent)('result_now'))->toBe(1);
    ($this->in)(function () use ($id): void {
        expect(LabResult::query()->where('work_id', $id)->orderBy('version')->get()->map(fn (LabResult $r): string => $r->values[0]['value'])->all())->toBe(['4.2', '5.9']);

        foreach (['update lab_results set version = 9', 'delete from lab_results', 'update lab_result_lines set words = null', 'delete from lab_machine_checks', 'delete from lab_works'] as $sql) {
            expect(fn () => DB::transaction(fn () => DB::statement($sql)))->toThrow(QueryException::class);
        }
    });
});

/* ---------- What cannot wait ---------- */

it('keeps a result on top until somebody has said it back', function (): void {
    ($this->measure)();
    $id = ($this->tube)();
    ($this->type)($id, '6.9');
    ($this->release)($id)->assertRedirect("/centre/bench/{$id}");
    expect(($this->work)($id)->call)->toBe('open')->and(($this->work)($id)->flag)->toBe('call')->and(($this->sent)('result_now'))->toBe(1);
    $text = ($this->in)(fn (): string => json_encode(CentreMessage::query()->where('template', 'result_now')->firstOrFail()->values, JSON_THROW_ON_ERROR));
    expect($text)->not->toContain('Potassium')->not->toContain('Lerato')->not->toContain('6.9');
    $tell = fn (array $more) => ($this->as)(B_TECH)->post("/centre/bench/{$id}/told", ['who' => 'Dr P', 'how' => 'phone', 'reached' => true, 'read_back' => true, ...$more]);
    $tell(['reached' => false])->assertSessionHas('message.kind', 'done');
    $tell(['read_back' => false])->assertSessionHasErrors('read_back');
    expect(($this->work)($id)->call)->toBe('open')->and(($this->in)(fn (): int => app(BenchReport::class)->waiting()))->toBe(1);
    // After half an hour the other doctors see it too.
    expect(($this->props)(($this->as)(B_NURSE)->get('/centre/tests'))['letters'])->toBe([]);
    $this->travel(31)->minutes();
    expect(($this->props)(($this->as)(B_NURSE)->get('/centre/tests'))['letters'])->toHaveCount(1);
    $tell([])->assertSessionHas('message.kind', 'done');
    expect(($this->work)($id)->call)->toBe('done');
    $tell([])->assertSessionHas('message.kind', 'stopped');
    // The patient must not read this alone.
    ($this->as)(B_DOCTOR)->post("/centre/tests/results/{$id}/show", ['seen' => 1, 'advice' => 'Come in'])->assertSessionHasErrors('told');
    ($this->as)(B_DOCTOR)->post("/centre/tests/results/{$id}/show", ['seen' => 1, 'advice' => 'Come in', 'told' => true])->assertSessionHas('message.kind', 'done');
});

it('shows results that nobody has read to the colleagues after three days', function (): void {
    ($this->measure)();
    $id = ($this->tube)();
    ($this->type)($id, '4.2');
    ($this->release)($id);
    expect(($this->props)(($this->as)(B_NURSE)->get('/centre/tests'))['letters'])->toBe([]);
    $this->travel(73)->hours();
    expect(($this->props)(($this->as)(B_NURSE)->get('/centre/tests'))['letters'])->toHaveCount(1);
});

/* ---------- Machines ---------- */

it('takes no result without a good check, and looks back when a check fails', function (): void {
    $one = ($this->tube)();
    ($this->type)($one, '4.2')->assertSessionHas('message.kind', 'stopped');
    ($this->measure)()->assertSessionHas('message.kind', 'done');
    ($this->type)($one, '4.2')->assertSessionHasNoErrors();
    ($this->release)($one);
    $two = ($this->tube)('Potassium', $this->naledi);
    ($this->type)($two, '4.4');
    ($this->as)(B_DOCTOR)->post("/centre/tests/results/{$one}/show", ['seen' => 1, 'advice' => 'All is well']);
    ($this->measure)('3.6')->assertSessionHasErrors('words');
    ($this->measure)('3.6', '6.0', 'New control opened')->assertSessionHas('message.title', 'The machine is closed');
    expect(($this->work)($two)->state)->toBe('todo')->and(($this->work)($one)->doubt)->toBeTrue();
    ($this->type)($two, '4.4')->assertSessionHas('message.kind', 'stopped');
    ($this->as)(B_DOCTOR)->post("/centre/tests/results/{$one}/show", ['seen' => 1, 'advice' => 'x y z'])->assertSessionHas('message.kind', 'stopped');
    $board = ($this->props)(($this->as)(B_TECH)->get('/centre/bench'))['board'];
    expect($board['numbers'])->toMatchArray(['doubts' => 1, 'todo' => 1])->and($board['machines'][0]['state'])->toBe('bad')->and($board['rows'][0]['id'])->toBe($one)->and($board['rows'][1]['held'])->toBeTrue();
    // A second bad check does not count again what somebody has looked at.
    ($this->as)(B_TECH2)->post("/centre/bench/{$one}/sure", ['why' => 'Tested again by hand, the same'])->assertSessionHas('message.kind', 'done');
    ($this->measure)('3.6', '6.0', 'Still wrong');
    expect(($this->work)($one)->doubt)->toBeFalse();
    ($this->measure)()->assertSessionHas('message.kind', 'done');
    ($this->type)($two, '4.4')->assertSessionHasNoErrors();
    $this->travel(25)->hours();
    ($this->release)($two)->assertSessionHas('message.kind', 'done');
    ($this->type)($two, '4.5', more: ['reason' => 'Typed wrong'])->assertSessionHas('message.kind', 'stopped');
});

it('asks for a new check when somebody closes a machine or changes its limits', function (): void {
    ($this->measure)();
    ($this->as)(B_TECH)->post("/centre/bench/machines/{$this->machine}/close", ['why' => 'It makes a noise'])->assertSessionHas('message.kind', 'done');
    $state = fn (): string => ($this->props)(($this->as)(B_TECH)->get('/centre/bench/machines'))['page']['machines'][0]['state'];
    expect($state())->toBe('closed');
    ($this->measure)();
    expect($state())->toBe('ready');
    $levels = ($this->in)(fn (): array => LabMachine::query()->sole()->levels);
    $save = fn (array $levels) => ($this->as)(B_OWNER)->post('/centre/bench/machines', ['id' => $this->machine, 'name' => 'Analyser', 'hours' => 24, 'copied' => true, 'levels' => $levels]);
    $save($levels);
    expect($state())->toBe('ready');
    $levels[0]['high'] = '3.1';
    $save($levels)->assertSessionHasNoErrors();
    expect($state())->toBe('closed');
    $save([[...$levels[0], 'low' => '9']])->assertSessionHasErrors('levels.0');
    ($this->as)(B_TECH)->post('/centre/bench/machines', ['name' => 'X'])->assertSessionHasErrors();
    ($this->as)(B_DOCTOR)->post('/centre/bench/machines', ['name' => 'X'])->assertForbidden();
    expect(($this->in)(fn (): int => LabMachineCheck::query()->count()))->toBe(4);
});

/* ---------- Tests with rules of their own, and the patient ---------- */

it('asks for a talk before an HIV test, keeps its name out of the app, and wants the patient to be told in person', function (): void {
    $order = fn (array $more) => ($this->as)(B_DOCTOR)->post("/centre/tests/patients/{$this->lerato}", ['key' => (string) str()->uuid(), 'tests' => [$this->tests['HIV test']], 'reason' => 'Asked for it', ...$more]);
    $order([])->assertSessionHasErrors('talked');
    $order(['talked' => true, 'in_app' => true])->assertSessionHasErrors('in_app');
    $id = ($this->tube)('HIV test');
    ($this->type)($id, 'Perhaps', test: 'HIV test')->assertSessionHasErrors();
    ($this->type)($id, 'Not found', test: 'HIV test')->assertSessionHasNoErrors();
    ($this->release)($id);
    ($this->as)(B_DOCTOR)->post("/centre/tests/results/{$id}/show", ['seen' => 1, 'advice' => 'As we said'])->assertSessionHasErrors('told');
    ($this->as)(B_NURSE)->post("/centre/tests/results/{$id}/show", ['seen' => 1, 'advice' => 'As we said', 'told' => true])->assertForbidden();
});

it('shows the patient a result only after the doctor, and no value while it is in doubt', function (): void {
    $person = Account::forPhone(Phone::from(B_ME))->people()->create(['first_name' => 'Lerato', 'last_name' => 'Khumalo', 'birth_date' => '1980-04-15', 'relation' => 'self']);
    ($this->in)(fn () => CareLink::create(['person_id' => $person->id, 'for_centre_id' => $this->centre->id, 'patient_id' => $this->lerato, 'checked_at' => now(), 'sees_all' => true]));
    $mine = fn (): array => ($this->props)(at($this, B_ME)->get('/me/treatment'))['mine']['results'];
    ($this->measure)();
    $id = ($this->tube)();
    ($this->type)($id, '4.2');
    ($this->release)($id);
    expect($mine())->toBe([]);
    ($this->as)(B_DOCTOR)->post("/centre/tests/results/{$id}/show", ['seen' => 1, 'advice' => ''])->assertSessionHasErrors('advice');
    ($this->as)(B_DOCTOR)->post("/centre/tests/results/{$id}/show", ['seen' => 1, 'advice' => 'All is well']);
    expect($mine()[0])->toMatchArray(['test' => 'Potassium', 'again' => false, 'advice' => 'All is well'])->and($mine()[0]['values'][0]['value'])->toBe('4.2');
    ($this->measure)('3.9', '6.0', 'Broken');
    expect($mine()[0])->toMatchArray(['again' => true, 'values' => [], 'advice' => '']);
    ($this->as)(B_DOCTOR)->post("/centre/tests/results/{$id}/hide")->assertSessionHas('message.kind', 'done');
    expect($mine())->toBe([]);
});

/* ---------- Samples: open points of before ---------- */

it('writes down how a person was known, and that the file was open a moment ago', function (): void {
    ($this->as)(B_DOCTOR)->post("/centre/tests/patients/{$this->lerato}", ['key' => (string) str()->uuid(), 'tests' => [$this->tests['Potassium']], 'reason' => 'Tired']);
    $s = ($this->in)(fn (): string => LabSample::query()->sole()->id);
    ($this->as)(B_NURSE)->get("/centre/patients/{$this->lerato}")->assertOk();
    $take = fn (array $more) => ($this->as)(B_NURSE)->post("/centre/tests/take/{$this->lerato}", ['born' => '1980-04-15', 'name' => true, 'samples' => [$s], ...$more]);
    $take([])->assertSessionHasErrors('way');
    $take(['way' => 'paper'])->assertSessionHas('message.kind', 'done');
    $page = ($this->props)(($this->as)(B_NURSE)->get("/centre/tests/samples/{$s}"))['page'];
    expect($page['way'])->toBe('ID or other paper')->and($page['lines'][0]['words'])->toContain('ID or other paper');
});

it('asks a patient to call when a sample has to be taken again, without saying why', function (): void {
    ($this->measure)();
    $id = ($this->tube)();
    $s = ($this->work)($id)->sample_id;
    ($this->as)(B_TECH)->post("/centre/tests/samples/{$s}/answer", ['to' => 'refused', 'refusal' => 'clot'])->assertSessionHas('message.kind', 'done');
    expect(($this->work)($id)->state)->toBe('off');
    ($this->as)(B_NURSE)->post("/centre/tests/samples/{$s}/again", ['message' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->in)(fn () => BookingSettings::current()->fill(['phone' => '016 555 0100'])->save());
    ($this->as)(B_NURSE)->post("/centre/tests/samples/{$s}/again", ['message' => true])->assertSessionHas('message.kind', 'done');
    expect(($this->sent)('come_again'))->toBe(1);
});

it('does not let a tube be refused after its result is out', function (): void {
    ($this->measure)();
    $id = ($this->tube)();
    ($this->type)($id, '4.2');
    ($this->release)($id);
    $s = ($this->work)($id)->sample_id;
    ($this->as)(B_TECH)->post("/centre/tests/samples/{$s}/answer", ['to' => 'refused', 'refusal' => 'clot'])->assertSessionHas('message.kind', 'stopped');
});

/* ---------- Who, and the switch ---------- */

it('gives each role only its part', function (): void {
    ($this->measure)();
    $id = ($this->tube)();
    ($this->type)($id, '4.2');
    ($this->release)($id);

    foreach ([B_TAKER, B_DESK] as $phone) {
        ($this->as)($phone)->get('/centre/bench')->assertForbidden();
        ($this->as)($phone)->get("/centre/bench/{$id}")->assertForbidden();
        ($this->as)($phone)->get("/centre/tests/results/{$id}")->assertForbidden();
        expect(($this->props)(($this->as)($phone)->get('/centre'))['bench'])->toBeNull();
    }

    // The laboratory opens no files of patients.
    ($this->as)(B_TECH)->get("/centre/tests/results/{$id}")->assertForbidden();
    $other = openCentre('Other', '0821522009', 'hospital');
    ($this->in)(fn () => StaffMember::query()->update(['roles' => ['doctor-and-solo-gp']]), $other);
    at($this, '0821522009', $other)->get("/centre/bench/{$id}")->assertNotFound();
});

it('closes the laboratory while the switch is off, but a result that is out can still be read', function (): void {
    ($this->measure)();
    $id = ($this->tube)();
    ($this->type)($id, '4.2');
    ($this->release)($id);
    ($this->turn)(['laboratory']);
    ($this->as)(B_TECH)->get('/centre/bench')->assertNotFound();
    ($this->as)(B_TECH)->get('/centre/bench/machines')->assertNotFound();
    expect(($this->props)(($this->as)(B_TECH)->get('/centre'))['bench'])->toBeNull();
    ($this->as)(B_DOCTOR)->get("/centre/tests/results/{$id}")->assertOk();
    // Samples go on as before, and make no work.
    $count = ($this->in)(fn (): int => LabWork::query()->count());
    expect(fn () => ($this->tube)())->toThrow(ModelNotFoundException::class);
    expect(($this->in)(fn (): int => LabWork::query()->count()))->toBe($count);
});

it('makes a filled laboratory to try', function (): void {
    config(['platform.demo' => true]);
    $this->artisan('demo:centre', ['phone' => '0821522010', 'name' => 'Lab demo', '--results' => ''])->assertSuccessful();
    $demo = Centre::query()->where('name', 'Lab demo')->sole();
    $board = ($this->props)(at($this, '0821522010', $demo)->get('/centre/bench'))['board'];
    expect($board['numbers']['calls'])->toBe(1)->and($board['numbers']['typed'])->toBeGreaterThan(0)->and($board['numbers']['todo'])->toBeGreaterThan(1)->and($board['numbers']['minutes'])->not->toBeNull();
});
