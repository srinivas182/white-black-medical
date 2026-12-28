<?php

declare(strict_types=1);

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Phone;
use App\Lab\LabMachine;
use App\Lab\LabSample;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\LabTrial\Compare;
use App\LabTrial\LabTrialDesk;
use App\LabTrial\LabTrialRow;
use App\LabTrial\LabTrialSay;
use App\LabTrial\LabTrialSign;
use App\LabTrial\TrialState;
use App\Messages\CentreMessage;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;

const LT_OWNER = '0821538001';
const LT_DOCTOR = '0821538002';
const LT_TECH = '0821538003';
const LT_TECH2 = '0821538004';
const LT_TAKER = '0821538005';
const LT_NURSE = '0821538006';
const LT_DESK = '0821538007';
const LT_LEAD = '0821538009';
const LT_MANAGER = '0821538010';
const LT_ME = '0721538008';

beforeEach(function (): void {
    // A Monday.
    $this->travelTo(new DateTimeImmutable('2027-05-10 08:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Sunrise', LT_OWNER, 'hospital');
    $this->turn = function (array $keys = ['laboratory', 'lab-results', 'signing', 'lab-trial']): void {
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

        foreach ([[LT_DOCTOR, 'doctor-and-solo-gp'], [LT_TECH, 'lab-technologist'], [LT_TECH2, 'pathologist'], [LT_TAKER, 'sample-collector'], [LT_NURSE, 'nurse'], [LT_DESK, 'receptionist'], [LT_LEAD, 'laboratory-quality-lead'], [LT_MANAGER, 'lab-or-imaging-manager']] as [$phone, $role]) {
            app(Team::class)->invite(Phone::from($phone), "P {$phone}", [$role], $owner);
        }

        StaffMember::query()->where('status', 'invited')->update(['status' => 'active']);
        $new = fn (string $first, string $born, ?string $phone = null): string => app(PatientBook::class)->register(new PatientDetails($first, 'Khumalo', $born, 'female', 'none', null, $phone, 'cash', null, $phone === null ? null : 'yes'), [], 1, $owner)->id;
        $this->lerato = $new('Lerato', '1980-04-15', '+27721538099');
        $this->naledi = $new('Naledi', '1991-09-02');
    });
    $this->as = fn (string $phone): object => at($this, $phone, $this->centre);
    $this->props = fn (TestResponse $r): array => $r->assertOk()->viewData('page')['props'];
    ($this->as)(LT_OWNER)->post('/centre/tests/setup/places', ['name' => 'Ours', 'own' => true])->assertSessionHas('message.kind', 'done');
    $lab = ($this->props)(($this->as)(LT_OWNER)->get('/centre/tests/setup'))['labs'][0]['id'];

    foreach ([['Potassium', 'gold', false], ['HIV test', 'red', true], ['Strip', 'urine', false]] as [$name, $tube, $careful]) {
        ($this->as)(LT_OWNER)->post('/centre/tests/setup/tests', ['lab' => $lab, 'name' => $name, 'tube' => $tube, 'keep' => 'room', 'careful' => $careful, 'copied' => true])->assertSessionHas('message.kind', 'done');
    }

    $this->tests = collect(($this->props)(($this->as)(LT_OWNER)->get('/centre/tests/setup'))['tests'])->pluck('id', 'name')->all();
    ($this->as)(LT_OWNER)->post('/centre/bench/machines', ['name' => 'Analyser', 'hours' => 24, 'copied' => true, 'levels' => [['name' => 'Low control', 'unit' => 'mmol/l', 'low' => '2,8', 'high' => '3.2'], ['name' => 'High control', 'unit' => 'mmol/l', 'low' => '5.8', 'high' => '6.2']]])->assertSessionHasNoErrors();
    $this->machine = ($this->in)(fn (): string => LabMachine::query()->sole()->id);
    // Invented numbers, only for this test.
    $this->number = ['name' => 'Potassium', 'unit' => 'mmol/l', 'kind' => 'number', 'least' => '1', 'most' => '12', 'ranges' => [['sex' => 'any', 'from' => 18, 'low' => '3.5', 'high' => '5.1', 'callLow' => '2.5', 'callHigh' => '6.5']]];
    $this->pick = ['name' => 'Answer', 'kind' => 'pick', 'words' => [['word' => 'Not found'], ['word' => 'Found', 'flag' => 'odd'], ['word' => 'Found, a lot', 'flag' => 'call']]];
    $this->describe = fn (string $test, array $parts, ?string $machine = null, ?int $minutes = null) => ($this->as)(LT_OWNER)->post("/centre/bench/tests/{$this->tests[$test]}", ['parts' => $parts, 'machine' => $machine, 'minutes' => $minutes, 'copied' => true]);
    ($this->describe)('Potassium', [$this->number], $this->machine, 60)->assertSessionHasNoErrors();
    ($this->describe)('HIV test', [$this->pick])->assertSessionHasNoErrors();
    $this->key = fn (string $test): string => ($this->in)(fn (): string => LabTest::query()->findOrFail($this->tests[$test])->parts[0]['key']);
    $this->measure = function (string $low = '3.0', string $high = '6.0', string $words = '', string $who = LT_TECH): TestResponse {
        $keys = ($this->in)(fn (): array => array_column(LabMachine::query()->sole()->levels, 'key'));

        return ($this->as)($who)->post("/centre/bench/machines/{$this->machine}/check", ['values' => array_combine($keys, [$low, $high]), 'words' => $words]);
    };
    /** Ordered, taken and received. */
    $this->tube = function (string $test = 'Potassium', ?string $patient = null, array $more = []): string {
        $patient ??= $this->lerato;
        ($this->as)(LT_DOCTOR)->post("/centre/tests/patients/{$patient}", ['key' => (string) str()->uuid(), 'tests' => [$this->tests[$test]], 'reason' => 'Tired', 'sure' => true, 'talked' => true, ...$more])->assertSessionHasNoErrors();
        $s = ($this->in)(fn (): string => LabSample::query()->latest('created_at')->orderByDesc('id')->firstOrFail()->id);
        $born = ($this->in)(fn (): string => Patient::query()->findOrFail($patient)->birth_date);
        ($this->as)(LT_TAKER)->post("/centre/tests/take/{$patient}", ['born' => $born, 'name' => true, 'way' => 'said', 'samples' => [$s]])->assertSessionHas('message.kind', 'done');
        ($this->as)(LT_TAKER)->post("/centre/tests/samples/{$s}/taken", ['code' => ($this->in)(fn (): string => (string) LabSample::query()->findOrFail($s)->code)])->assertSessionHas('message.kind', 'done');
        ($this->as)(LT_TECH)->post("/centre/tests/samples/{$s}/answer", ['to' => 'here'])->assertSessionHas('message.kind', 'done');

        return ($this->in)(fn (): string => LabWork::query()->where('sample_id', $s)->firstOrFail()->id);
    };
    $this->work = fn (string $id): LabWork => ($this->in)(fn (): LabWork => LabWork::query()->findOrFail($id));
    $this->type = fn (string $id, string $value, string $who = LT_TECH, array $more = [], string $test = 'Potassium') => ($this->as)($who)->post("/centre/bench/{$id}/type", ['seen' => ($this->work)($id)->version, 'values' => [($this->key)($test) => $value], ...$more]);
    $this->release = fn (string $id, string $who = LT_TECH2, array $more = []) => ($this->as)($who)->post("/centre/bench/{$id}/release", ['seen' => ($this->work)($id)->version, 'compared' => true, ...$more]);
    $this->sent = fn (string $template): int => ($this->in)(fn (): int => CentreMessage::query()->where('template', $template)->count());

    /** The laboratory writes down who signs, and if usual ones may go together. */
    $this->rule = fn (string $signer = 'any', bool $grouped = true, string $jump = '') => ($this->as)(LT_OWNER)->post("/centre/bench/tests/{$this->tests['Potassium']}", ['parts' => [['key' => ($this->key)('Potassium'), ...$this->number, 'jump' => $jump]], 'machine' => $this->machine, 'copied' => true, 'signer' => $signer, 'grouped' => $grouped]);
    $this->sheet = fn (string $who = LT_TECH2): array => ($this->props)(($this->as)($who)->get('/centre/bench/sign'))['page'];
    $this->why = fn (string $who = LT_TECH2): array => array_column(($this->sheet)($who)['rows'], 'why', 'id');
    /** @param  list<string>  $ids */
    $this->sign = fn (array $ids, string $who = LT_TECH2, array $more = []) => ($this->as)($who)->post('/centre/bench/sign', ['rows' => array_map(fn (string $id): array => ['id' => $id, 'seen' => ($this->work)($id)->version], $ids), 'compared' => true, ...$more]);
    /** Typed by the technologist. */
    $this->ready = function (string $value = '4.2', ?string $patient = null, array $more = []): string {
        $id = ($this->tube)('Potassium', $patient);
        ($this->type)($id, $value, more: $more)->assertSessionHasNoErrors();

        return $id;
    };
    ($this->measure)();

    $this->who = fn (string $phone): string => ($this->in)(fn (): string => StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->name === "P {$phone}")->id);
    $this->board = fn (string $who = LT_LEAD): array => ($this->props)(($this->as)($who)->get('/centre/lab-quality'))['board'];
    $this->out = function (string $value = '4.2', int $minutes = 30): string {
        $id = ($this->ready)($value);
        $this->travel($minutes)->minutes();
        ($this->release)($id)->assertSessionHas('message.kind', 'done');

        return $id;
    };
    $this->open = fn (string $kind, ?string $about, string $for = LT_TECH, array $more = []) => ($this->as)(LT_LEAD)->from('/centre/lab-quality')->post('/centre/lab-quality/repairs', ['key' => (string) str()->uuid(), 'kind' => $kind, 'about' => $about, 'title' => 'It has to be right', 'for' => ($this->who)($for), 'due' => '2027-09-20', ...$more]);
    $this->fix = fn (): LabFix => ($this->in)(fn (): LabFix => LabFix::query()->latest('number')->firstOrFail());
    $this->step = fn (string $what, array $data, string $who = LT_TECH) => ($this->as)($who)->from('/centre')->post('/centre/lab-quality/repairs/'.($this->fix)()->id."/{$what}", $data);
    $this->write = fn (array $more = [], string $who = LT_LEAD) => ($this->as)($who)->from('/centre/lab-quality/methods')->post('/centre/lab-quality/methods', ['id' => null, 'name' => 'Potassium', 'tests' => [$this->tests['Potassium']], 'words' => 'Compare the tube with the list.', 'changed' => '', ...$more]);
    $this->version = fn (): LabMethodVersion => ($this->in)(fn (): LabMethodVersion => LabMethodVersion::query()->latest('number')->orderByDesc('created_at')->firstOrFail());
    $this->approve = fn (string $who = LT_MANAGER, string $until = '2028-09-01', ?string $seen = null) => ($this->as)($who)->from('/centre')->post('/centre/lab-quality/versions/'.($this->version)()->id.'/approve', ['seen' => $seen ?? ($this->version)()->print(), 'until' => $until, 'looked' => true]);
    $this->read = fn (string $who, bool $yes = true) => ($this->as)($who)->from('/centre')->post('/centre/lab-quality/versions/'.($this->version)()->id.'/read', ['understood' => $yes]);

    $this->centreId = $this->centre->id;
    $this->start = fn (array $more = [], string $who = LT_LEAD) => ($this->as)($who)->post('/centre/lab-trial', ['system' => 'Old Lab', 'from' => now('Africa/Johannesburg')->toDateString(), 'tests' => [$this->tests['Potassium']], 'least' => 2, 'leads' => true, ...$more]);
    $this->board = fn (string $who = LT_LEAD): array => ($this->props)(($this->as)($who)->get('/centre/lab-trial'))['page'];
    $this->code = fn (string $work): string => ($this->in)(fn (): string => (string) LabSample::query()->findOrFail(LabWork::query()->findOrFail($work)->sample_id)->code);
    $this->pair = fn (string $work): LabTrialRow => ($this->in)(fn (): LabTrialRow => LabTrialRow::query()->where('work_id', $work)->firstOrFail());
    $this->say = fn (string $work, string $value, string $who = LT_TECH2, string $test = 'Potassium') => ($this->as)($who)->post('/centre/lab-trial/results/'.($this->pair)($work)->id.'/say', ['values' => [($this->key)($test) => $value]]);
    $this->why = fn (string $work, string $reason, array $more = [], string $who = LT_TECH2) => ($this->as)($who)->post('/centre/lab-trial/results/'.($this->pair)($work)->id.'/answer', ['reason' => $reason, 'words' => 'We looked at both', 'seen' => LabTrialDesk::seen(($this->pair)($work)), ...$more]);
    $this->sign = fn (string $who = LT_LEAD, array $more = [], string $test = 'Potassium') => ($this->as)($who)->post("/centre/lab-trial/tests/{$this->tests[$test]}/sign", ['print' => ($this->in)(fn (): string => app(TrialState::class)->print(LabTest::query()->findOrFail($this->tests[$test]), true)), 'looked' => true, ...$more]);
    $this->list = fn (string $csv, array $more = [], string $who = LT_TECH) => ($this->as)($who)->post('/centre/lab-trial/read', ['file' => UploadedFile::fake()->createWithContent('old.csv', $csv), ...$more]);
    /** Typed in ours, only to compare. */
    $this->typed = function (string $value, string $test = 'Potassium'): string {
        $work = ($this->tube)($test);
        ($this->type)($work, $value, LT_TECH, ['sure' => true], $test)->assertSessionHasNoErrors();

        return $work;
    };
});

it('compares numbers without a hidden allowance', function (string $ours, string $theirs, ?array $limit, string $says): void {
    expect(Compare::numbers($ours, $theirs, $limit))->toBe($says);
})->with([
    ['5.4', '5.4', null, 'same'], ['5.40', '5.4', null, 'same'], ['5.43', '5.4', null, 'round'], ['5.45', '5.4', null, 'round'], ['5.46', '5.4', null, 'differs'],
    ['5.4', '5.5', null, 'differs'], ['5.4', '5.5', ['kind' => 'plain', 'amount' => '0.1'], 'within'], ['5.4', '5.6', ['kind' => 'plain', 'amount' => '0.1'], 'differs'],
    ['0.3', '0.1', ['kind' => 'plain', 'amount' => '0.2'], 'within'], ['105', '100', ['kind' => 'share', 'amount' => '5'], 'within'], ['106', '100', ['kind' => 'share', 'amount' => '5'], 'differs'],
    ['<0.1', '0.1', ['kind' => 'plain', 'amount' => '1'], 'differs'], ['<0.1', '<0.1', null, 'same'], ['5.4', 'high', null, 'differs'], ['-2', '2', ['kind' => 'plain', 'amount' => '1'], 'differs'], ['5.4', '5.5', ['kind' => 'same', 'amount' => ''], 'differs'],
]);

it('holds every result back while the other system leads', function (): void {
    ($this->start)(['leads' => false])->assertSessionHasErrors('leads');
    ($this->start)([], LT_TECH)->assertForbidden();
    ($this->start)()->assertSessionHas('message.kind', 'done');
    ($this->start)()->assertSessionHas('message.kind', 'stopped');
    $work = ($this->typed)('4.4');
    expect(($this->work)($work)->state)->toBe('pilot')->and(($this->pair)($work)->state)->toBe('ours');
    ($this->release)($work)->assertSessionHas('message.kind', 'stopped');
    expect(($this->work)($work)->released_id)->toBeNull();
    ($this->as)(LT_DOCTOR)->get("/centre/tests/results/{$work}")->assertNotFound();
    expect(($this->props)(($this->as)(LT_DOCTOR)->get('/centre/tests'))['elsewhere'])->toBe(['Potassium'])
        ->and(($this->props)(($this->as)(LT_TECH)->get("/centre/bench/{$work}"))['page']['trial'])->toBe('Old Lab')
        ->and(($this->sent)('result_now'))->toBe(0);
    // Another test goes out as before.
    $hiv = ($this->tube)('HIV test');
    ($this->type)($hiv, 'Not found', LT_TECH, [], 'HIV test')->assertSessionHasNoErrors();
    ($this->release)($hiv)->assertSessionHas('message.kind', 'done');
    expect(($this->work)($hiv)->state)->toBe('out');
});

it('begins only when nothing waits, and only with a test that is described', function (): void {
    $work = ($this->typed)('4.4');
    ($this->start)()->assertSessionHas('message.kind', 'stopped');
    ($this->release)($work)->assertSessionHas('message.kind', 'done');
    ($this->start)(['tests' => [$this->tests['Strip']]])->assertSessionHas('message.kind', 'stopped');
    ($this->start)(['from' => '2027-05-09'])->assertSessionHasErrors('from');
    ($this->start)()->assertSessionHas('message.kind', 'done');
    // A correction of a result that is out still goes out: the doctor has the wrong one.
    ($this->type)($work, '4.9', LT_TECH, ['reason' => 'Typed wrong'])->assertSessionHasNoErrors();
    expect(($this->work)($work)->state)->toBe('typed');
    ($this->release)($work)->assertSessionHas('message.kind', 'done');
});

it('hides ours until the other side is typed, and then compares', function (): void {
    ($this->start)();
    $work = ($this->typed)('4.4');
    $row = ($this->board)(LT_TECH2)['rows'][0];
    expect($row['state'])->toBe('ours')->and($row['values'])->toBe([])->and($row['open'])->toBeTrue()->and(json_encode($row))->not->toContain('4.4')->and(json_encode($row))->not->toContain('Khumalo');
    ($this->say)($work, 'abc')->assertSessionHasErrors();
    ($this->say)($work, '4.4')->assertSessionHas('message.title', 'Both say the same');
    expect(($this->pair)($work)->state)->toBe('same')->and(($this->pair)($work)->open)->toBeFalse();
    // Who only looks after the laboratory sees no value.
    expect(($this->board)(LT_MANAGER)['rows'][0]['values'])->toBe([]);
    ($this->as)(LT_DESK)->get('/centre/lab-trial')->assertForbidden();
});

it('puts a difference that could change the care on top, and wants another person and words', function (): void {
    ($this->start)();
    ($this->as)(LT_LEAD)->post("/centre/lab-trial/tests/{$this->tests['Potassium']}/limits", ['limits' => [['part' => ($this->key)('Potassium'), 'kind' => 'plain', 'amount' => '0,2']], 'source' => 'Our own folder, page 4'])->assertSessionHas('message.kind', 'done');
    $fine = ($this->typed)('4.4');
    ($this->say)($fine, '4.5');
    $edge = ($this->typed)('5.2');
    ($this->say)($edge, '5.1');
    $far = ($this->typed)('4.0');
    ($this->say)($far, '4.9');
    expect(($this->pair)($fine)->only(['state', 'care', 'open']))->toBe(['state' => 'within', 'care' => false, 'open' => false])
        // Allowed by the laboratory, and still: one says high, the other does not.
        ->and(($this->pair)($edge)->only(['state', 'care', 'open']))->toBe(['state' => 'within', 'care' => true, 'open' => true])
        ->and(($this->pair)($far)->only(['state', 'care', 'open']))->toBe(['state' => 'differs', 'care' => false, 'open' => true])
        ->and(($this->board)()['rows'][0]['id'])->toBe(($this->pair)($edge)->id);
    ($this->why)($edge, 'machine', ['words' => ''])->assertSessionHasErrors('words');
    ($this->why)($edge, 'machine', [], LT_TECH)->assertSessionHas('message.kind', 'stopped');
    ($this->why)($edge, 'theirs')->assertSessionHasErrors('told');
    ($this->why)($edge, 'not_here')->assertSessionHasErrors('reason');
    ($this->why)($edge, 'theirs', ['told' => true])->assertSessionHas('message.kind', 'done');
    expect(($this->pair)($edge)->open)->toBeFalse();
    ($this->why)($far, 'open')->assertSessionHas('message.kind', 'done');
    expect(($this->pair)($far)->open)->toBeTrue();
    // Something new on one side: the reason of before does not count any more.
    ($this->type)($edge, '5.6', LT_TECH, ['reason' => 'Typed wrong'])->assertSessionHasNoErrors();
    expect(($this->pair)($edge)->only(['state', 'reason', 'open']))->toBe(['state' => 'differs', 'reason' => null, 'open' => true]);
    ($this->why)($edge, 'machine', ['seen' => 'old'])->assertSessionHas('message.kind', 'stopped');
});

it('says at once when a value that cannot wait stands only in ours', function (): void {
    ($this->start)();
    $work = ($this->tube)();
    ($this->type)($work, '7.1')->assertRedirect("/centre/bench/{$work}")->assertSessionHas('message.title', 'Typed. Now look in the other system');
    expect(($this->pair)($work)->only(['care', 'open']))->toBe(['care' => true, 'open' => true]);
    ($this->why)($work, 'not_there', ['words' => 'Written there now, the doctor was called'])->assertSessionHas('message.kind', 'done');
    expect(($this->pair)($work)->open)->toBeFalse();
});

it('reads a list, asks once for columns, names and words, and matches by the number on the tube', function (): void {
    ($this->start)(['tests' => [$this->tests['Potassium'], $this->tests['HIV test']]]);
    [$a, $b, $h] = [($this->typed)('4.4'), ($this->typed)('4.7'), ($this->typed)('Not found', 'HIV test')];
    [$ca, $cb, $ch] = array_map($this->code, [$a, $b, $h]);
    $csv = "Nr;What;Says;Naam\n{$ca};K+;4.4;Lerato Khumalo\n{$cb};K+;5.0 H;Lerato Khumalo\n{$ch};HIV;NEG;Lerato Khumalo\nZZ99999;K+;4.0;Somebody\n{$ca};Glucose;5;x\n";
    $mark = ($this->list)($csv)->assertSessionHasErrors('columns')->getSession()->get('columns')['mark'];
    ($this->list)($csv, ['mark' => $mark, 'chosen' => ['code' => 3, 'test' => 1, 'value' => 2]])->assertSessionHas('message.kind', 'stopped');
    $columns = ['mark' => $mark, 'chosen' => ['code' => 0, 'test' => 1, 'value' => 2]];
    $ask = ($this->list)($csv, $columns)->assertSessionHasErrors('names')->getSession()->get('ask');
    expect(array_column($ask, 'key'))->toBe(['test:k+', 'test:hiv', 'test:glucose']);
    $names = [['said' => 'test:k+', 'to' => $this->tests['Potassium'].':'.($this->key)('Potassium')], ['said' => 'test:hiv', 'to' => $this->tests['HIV test'].':'.($this->key)('HIV test')], ['said' => 'test:glucose', 'to' => 'skip']];
    expect(($this->list)($csv, ['names' => $names])->assertSessionHasErrors('names')->getSession()->get('ask')[0]['options'])->toBe(['Not found', 'Found', 'Found, a lot']);
    ($this->list)($csv, ['names' => [...$names, ['said' => 'word:'.($this->key)('HIV test').':neg', 'to' => 'Not found']]])->assertSessionHas('message.title', '4 results are read');
    expect(($this->pair)($a)->state)->toBe('same')->and(($this->pair)($b)->state)->toBe('differs')->and(($this->pair)($h)->state)->toBe('same')
        ->and(($this->in)(fn (): string => LabTrialRow::query()->where('code', 'ZZ99999')->sole()->state))->toBe('theirs')
        // No name of a patient was read.
        ->and(($this->in)(fn (): string => json_encode(LabTrialSay::query()->get())))->not->toContain('Khumalo');
    // One of our own numbers can have letters only. A name of a person has none of ours.
    ($this->in)(fn () => LabSample::query()->where('code', $ca)->sole()->update(['code' => 'KXWRTHPQMN', 'old_codes' => [$ca]]));
    ($this->list)("Nr;What;Says;Naam\nKXWRTHPQMN;K+;4.4;x\n")->assertSessionHas('message.kind', 'done');
    // The same for the number on an old label.
    ($this->in)(fn () => LabSample::query()->where('code', 'KXWRTHPQMN')->sole()->update(['code' => 'MNPQ7RSTWX', 'old_codes' => [$ca, 'KXWRTHPQMN']]));
    ($this->list)("Nr;What;Says;Naam\nKXWRTHPQMN;K+;4.4;x\n")->assertSessionHas('message.title', 'One result is read');
    // Everything is known now, and nothing counts twice.
    ($this->list)($csv)->assertSessionHas('message.title', 'Nothing new');
    ($this->list)("\0\1\2")->assertSessionHas('message.kind', 'stopped');
});

it('says when the unit is another one, and does not convert', function (): void {
    ($this->start)();
    $work = ($this->typed)('4.4');
    ($this->list)("Tube,Test,Result,Unit\n".($this->code)($work).",Potassium,4.4,mg/dl\n")->assertSessionHasNoErrors();
    expect(($this->pair)($work)->only(['state', 'care']))->toBe(['state' => 'differs', 'care' => true])->and(array_values(($this->pair)($work)->offs))->toBe(['unit']);
    ($this->why)($work, 'unit', ['words' => ''])->assertSessionHasErrors('words');
    ($this->list)("Tube,Test,Result,Unit\n".($this->code)($work).",Potassium,4.4,MMOL/L\n");
    expect(($this->pair)($work)->state)->toBe('same');
});

it('is signed only when the days are over, enough was compared and nothing is open', function (): void {
    ($this->start)();
    $one = ($this->typed)('4.4');
    ($this->say)($one, '4.4');
    ($this->sign)()->assertSessionHas('message.kind', 'stopped');
    $this->travelTo(new DateTimeImmutable('2027-05-23 08:00', new DateTimeZone('Africa/Johannesburg')));
    ($this->measure)();
    // The fourteenth day itself has to be over.
    expect(($this->board)()['tests'][0]['missing'])->toBe(['days', 'many']);
    $this->travelTo(new DateTimeImmutable('2027-05-24 08:00', new DateTimeZone('Africa/Johannesburg')));
    ($this->measure)();
    $two = ($this->typed)('4.6');
    expect(($this->board)()['tests'][0]['missing'])->toBe(['open', 'many']);
    ($this->sign)()->assertSessionHas('message.kind', 'stopped');
    ($this->say)($two, '4.6');
    expect(($this->board)()['tests'][0]['state'])->toBe('ready');
    ($this->sign)(LT_MANAGER)->assertForbidden();
    ($this->as)(LT_LEAD)->post('/centre/lab-trial/end', ['off' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->sign)()->assertSessionHas('message.kind', 'done');
    expect(($this->board)()['tests'][0]['state'])->toBe('signed')->and(($this->props)(($this->as)(LT_DOCTOR)->get('/centre/tests'))['elsewhere'])->toBe([]);
    // Now ours leads: a new result goes out. What was only compared never does.
    $new = ($this->typed)('4.4');
    expect(($this->work)($new)->state)->toBe('typed');
    ($this->release)($new)->assertSessionHas('message.kind', 'done');
    ($this->type)($two, '4.4', LT_TECH, ['reason' => 'Once more'])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(LT_LEAD)->post('/centre/lab-trial/end', ['off' => true])->assertSessionHas('message.kind', 'done');
    expect(($this->board)()['trial']['ended']['by'])->toBe('P '.LT_LEAD);
});

it('wants a pathologist as second person where the laboratory wants one', function (): void {
    ($this->rule)('pathologist');
    ($this->start)(['least' => 1]);
    ($this->say)(($this->typed)('4.4'), '4.4');
    $this->travel(15)->days();
    ($this->measure)();
    // A pathologist may sign for quality, and is not the second person then.
    ($this->sign)(LT_TECH2)->assertSessionHas('message.title', 'Signed for quality');
    ($this->sign)(LT_TECH2)->assertSessionHas('message.kind', 'stopped');
    ($this->sign)(LT_LEAD)->assertSessionHas('message.kind', 'stopped');
    expect(($this->board)()['tests'][0]['state'])->toBe('doctor')->and(($this->in)(fn (): bool => app(TrialState::class)->holds($this->tests['Potassium'])))->toBeTrue();
    ($this->in)(fn () => tap(app(Team::class)->invite(Phone::from('0821538011'), 'P Second', ['pathologist'], StaffMember::query()->oldest()->firstOrFail()))->update(['status' => 'active']));
    ($this->sign)('0821538011')->assertSessionHas('message.title', 'Signed. Our program leads for this test');
    expect(($this->in)(fn (): bool => app(TrialState::class)->holds($this->tests['Potassium'])))->toBeFalse();
});

it('loses the signature when the test changes, and compares anew', function (): void {
    ($this->start)(['least' => 1]);
    ($this->say)(($this->typed)('4.4'), '4.4');
    $this->travel(15)->days();
    ($this->measure)();
    ($this->sign)()->assertSessionHas('message.kind', 'done');
    $waits = ($this->typed)('4.4');
    ($this->describe)('Potassium', [['key' => ($this->key)('Potassium'), ...$this->number, 'most' => '11']], $this->machine, 60)->assertSessionHasNoErrors();
    $t = ($this->board)()['tests'][0];
    expect($t['gone'])->toBeTrue()->and($t['state'])->toBe('running')->and($t['missing'])->toBe(['many']);
    // Typed before the change: it goes back, and is only compared.
    ($this->release)($waits)->assertSessionHas('message.kind', 'stopped');
    ($this->as)(LT_TECH2)->post("/centre/bench/{$waits}/back", ['why' => 'The test was changed', 'seen' => ($this->work)($waits)->version])->assertSessionHas('message.kind', 'done');
    ($this->type)($waits, '4.4')->assertSessionHasNoErrors();
    ($this->say)($waits, '4.4');
    ($this->sign)()->assertSessionHas('message.kind', 'done');
    ($this->as)(LT_LEAD)->post('/centre/lab-trial/end', ['off' => true])->assertSessionHas('message.kind', 'done');
    // After the end the old system is off: results go on, and quality signs with words.
    ($this->describe)('Potassium', [['key' => ($this->key)('Potassium'), ...$this->number, 'most' => '10']], $this->machine, 60);
    expect(($this->board)()['tests'][0]['state'])->toBe('changed')->and(($this->in)(fn (): bool => app(TrialState::class)->holds($this->tests['Potassium'])))->toBeFalse();
    ($this->sign)()->assertSessionHasErrors('words');
    ($this->sign)(LT_LEAD, ['words' => 'Three old tubes tested again'])->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn (): bool => LabTrialSign::query()->latest('id')->firstOrFail()->again))->toBeTrue();
});

it('begins to count again after our program was repaired', function (): void {
    ($this->start)(['least' => 1]);
    ($this->say)(($this->typed)('4.4'), '4.4');
    $bad = ($this->typed)('4.4');
    ($this->say)($bad, '4.9');
    ($this->why)($bad, 'ours')->assertSessionHas('message.kind', 'done');
    expect(($this->board)()['tests'][0]['open'])->toBe(1);
    $this->travel(1)->minutes();
    ($this->why)($bad, 'fixed')->assertSessionHas('message.kind', 'done');
    expect(($this->board)()['tests'][0]['many'])->toBe(0)->and(($this->board)()['tests'][0]['open'])->toBe(0);
});

it('does not let one person widen the limit afterwards and then sign', function (): void {
    ($this->start)(['least' => 1]);
    ($this->say)(($this->typed)('4.4'), '4.5');
    $this->travel(15)->days();
    ($this->as)(LT_LEAD)->post("/centre/lab-trial/tests/{$this->tests['Potassium']}/limits", ['limits' => [['part' => ($this->key)('Potassium'), 'kind' => 'plain', 'amount' => '0.2']], 'source' => 'Our own folder']);
    expect(($this->board)()['tests'][0]['state'])->toBe('ready');
    ($this->sign)(LT_LEAD)->assertSessionHas('message.kind', 'stopped');
    ($this->sign)(LT_TECH2)->assertSessionHas('message.kind', 'done');
});

it('stays with the other system after a stop, and when the update is off', function (): void {
    ($this->start)(['tests' => [$this->tests['Potassium'], $this->tests['HIV test']]]);
    ($this->as)(LT_LEAD)->post("/centre/lab-trial/tests/{$this->tests['HIV test']}/leave")->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn (): bool => app(TrialState::class)->holds($this->tests['HIV test'])))->toBeFalse();
    ($this->as)(LT_LEAD)->post("/centre/lab-trial/tests/{$this->tests['Potassium']}/leave")->assertSessionHas('message.kind', 'stopped');
    $work = ($this->typed)('4.4');
    ($this->turn)(['laboratory', 'lab-results', 'signing']);
    ($this->as)(LT_LEAD)->get('/centre/lab-trial')->assertNotFound();
    ($this->as)(LT_OWNER)->get('/centre/switching')->assertNotFound();
    expect(($this->props)(($this->as)(LT_LEAD)->get('/centre'))['labTrial'])->toBeNull();
    $next = ($this->typed)('4.4');
    expect(($this->work)($next)->state)->toBe('pilot');
    ($this->turn)();
    ($this->as)(LT_LEAD)->post('/centre/lab-trial/stop', ['words' => 'The old system goes on'])->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn (): bool => app(TrialState::class)->holds($this->tests['Potassium'])))->toBeTrue();
    ($this->say)($work, '4.4')->assertSessionHas('message.kind', 'stopped');
    // A new one begins from nothing.
    ($this->start)()->assertSessionHas('message.kind', 'done');
    expect(($this->board)()['tests'][0]['both'])->toBe(0);
});

it('takes a refused tube out, and keeps what the other system said', function (): void {
    ($this->start)();
    [$a, $b] = [($this->typed)('4.4'), ($this->typed)('4.6')];
    ($this->say)($b, '4.6');

    foreach ([$a, $b] as $w) {
        ($this->as)(LT_TECH)->post('/centre/tests/samples/'.($this->work)($w)->sample_id.'/answer', ['to' => 'refused', 'refusal' => 'clot'])->assertSessionHas('message.kind', 'done');
    }

    expect(($this->pair)($a)->state)->toBe('off')->and(($this->pair)($a)->open)->toBeFalse()->and(($this->pair)($b)->state)->toBe('theirs')->and(($this->pair)($b)->open)->toBeTrue();
});

it('shows the owner one page without values, and a paper without names', function (): void {
    ($this->start)();
    $work = ($this->typed)('4.4');
    ($this->say)($work, '4.9');
    ($this->why)($work, 'time');
    $page = ($this->props)(($this->as)(LT_OWNER)->get('/centre/switching'))['page'];
    expect($page['lab']['tests'][0]['differs'])->toBe(1)->and($page['claims'])->toBeNull()->and(json_encode($page))->not->toContain('4.9');
    ($this->as)(LT_LEAD)->get('/centre/switching')->assertForbidden();
    $id = ($this->board)()['trial']['id'];
    $paper = ($this->props)(($this->as)(LT_LEAD)->get("/centre/lab-trial/{$id}/paper"))['page'];
    expect($paper['answers'][0]['reason'])->toBe('time')->and(json_encode($paper))->not->toContain('Khumalo');
});

it('keeps the lines for ever, and each centre alone', function (): void {
    ($this->start)();
    ($this->say)(($this->typed)('4.4'), '4.4');
    expect(fn () => ($this->in)(fn () => LabTrialSay::query()->update(['way' => 'file'])))->toThrow(QueryException::class)
        ->and(fn () => ($this->in)(fn () => LabTrialRow::query()->delete()))->toThrow(QueryException::class);
    $other = openCentre('Sunset', '0821538020', 'hospital');
    expect(($this->in)(fn (): int => LabTrialRow::query()->count(), $other))->toBe(0);
});
