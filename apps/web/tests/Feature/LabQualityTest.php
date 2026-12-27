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
use App\LabQuality\LabFix;
use App\LabQuality\LabMethodRead;
use App\LabQuality\LabMethodVersion;
use App\LabQuality\LabQualityReport;
use App\Messages\CentreMessage;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

const LQ_OWNER = '0821537001';
const LQ_DOCTOR = '0821537002';
const LQ_TECH = '0821537003';
const LQ_TECH2 = '0821537004';
const LQ_TAKER = '0821537005';
const LQ_NURSE = '0821537006';
const LQ_DESK = '0821537007';
const LQ_LEAD = '0821537009';
const LQ_MANAGER = '0821537010';
const LQ_ME = '0721537008';

beforeEach(function (): void {
    // A Monday.
    $this->travelTo(new DateTimeImmutable('2027-09-06 08:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Sunrise', LQ_OWNER, 'hospital');
    $this->turn = function (array $keys = ['laboratory', 'lab-results', 'signing', 'lab-quality']): void {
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

        foreach ([[LQ_DOCTOR, 'doctor-and-solo-gp'], [LQ_TECH, 'lab-technologist'], [LQ_TECH2, 'pathologist'], [LQ_TAKER, 'sample-collector'], [LQ_NURSE, 'nurse'], [LQ_DESK, 'receptionist'], [LQ_LEAD, 'laboratory-quality-lead'], [LQ_MANAGER, 'lab-or-imaging-manager']] as [$phone, $role]) {
            app(Team::class)->invite(Phone::from($phone), "P {$phone}", [$role], $owner);
        }

        StaffMember::query()->where('status', 'invited')->update(['status' => 'active']);
        $new = fn (string $first, string $born, ?string $phone = null): string => app(PatientBook::class)->register(new PatientDetails($first, 'Khumalo', $born, 'female', 'none', null, $phone, 'cash', null, $phone === null ? null : 'yes'), [], 1, $owner)->id;
        $this->lerato = $new('Lerato', '1980-04-15', '+27721537099');
        $this->naledi = $new('Naledi', '1991-09-02');
    });
    $this->as = fn (string $phone): object => at($this, $phone, $this->centre);
    $this->props = fn (TestResponse $r): array => $r->assertOk()->viewData('page')['props'];
    ($this->as)(LQ_OWNER)->post('/centre/tests/setup/places', ['name' => 'Ours', 'own' => true])->assertSessionHas('message.kind', 'done');
    $lab = ($this->props)(($this->as)(LQ_OWNER)->get('/centre/tests/setup'))['labs'][0]['id'];

    foreach ([['Potassium', 'gold', false], ['HIV test', 'red', true], ['Strip', 'urine', false]] as [$name, $tube, $careful]) {
        ($this->as)(LQ_OWNER)->post('/centre/tests/setup/tests', ['lab' => $lab, 'name' => $name, 'tube' => $tube, 'keep' => 'room', 'careful' => $careful, 'copied' => true])->assertSessionHas('message.kind', 'done');
    }

    $this->tests = collect(($this->props)(($this->as)(LQ_OWNER)->get('/centre/tests/setup'))['tests'])->pluck('id', 'name')->all();
    ($this->as)(LQ_OWNER)->post('/centre/bench/machines', ['name' => 'Analyser', 'hours' => 24, 'copied' => true, 'levels' => [['name' => 'Low control', 'unit' => 'mmol/l', 'low' => '2,8', 'high' => '3.2'], ['name' => 'High control', 'unit' => 'mmol/l', 'low' => '5.8', 'high' => '6.2']]])->assertSessionHasNoErrors();
    $this->machine = ($this->in)(fn (): string => LabMachine::query()->sole()->id);
    // Invented numbers, only for this test.
    $this->number = ['name' => 'Potassium', 'unit' => 'mmol/l', 'kind' => 'number', 'least' => '1', 'most' => '12', 'ranges' => [['sex' => 'any', 'from' => 18, 'low' => '3.5', 'high' => '5.1', 'callLow' => '2.5', 'callHigh' => '6.5']]];
    $this->pick = ['name' => 'Answer', 'kind' => 'pick', 'words' => [['word' => 'Not found'], ['word' => 'Found', 'flag' => 'odd'], ['word' => 'Found, a lot', 'flag' => 'call']]];
    $this->describe = fn (string $test, array $parts, ?string $machine = null, ?int $minutes = null) => ($this->as)(LQ_OWNER)->post("/centre/bench/tests/{$this->tests[$test]}", ['parts' => $parts, 'machine' => $machine, 'minutes' => $minutes, 'copied' => true]);
    ($this->describe)('Potassium', [$this->number], $this->machine, 60)->assertSessionHasNoErrors();
    ($this->describe)('HIV test', [$this->pick])->assertSessionHasNoErrors();
    $this->key = fn (string $test): string => ($this->in)(fn (): string => LabTest::query()->findOrFail($this->tests[$test])->parts[0]['key']);
    $this->measure = function (string $low = '3.0', string $high = '6.0', string $words = '', string $who = LQ_TECH): TestResponse {
        $keys = ($this->in)(fn (): array => array_column(LabMachine::query()->sole()->levels, 'key'));

        return ($this->as)($who)->post("/centre/bench/machines/{$this->machine}/check", ['values' => array_combine($keys, [$low, $high]), 'words' => $words]);
    };
    /** Ordered, taken and received. */
    $this->tube = function (string $test = 'Potassium', ?string $patient = null, array $more = []): string {
        $patient ??= $this->lerato;
        ($this->as)(LQ_DOCTOR)->post("/centre/tests/patients/{$patient}", ['key' => (string) str()->uuid(), 'tests' => [$this->tests[$test]], 'reason' => 'Tired', 'sure' => true, 'talked' => true, ...$more])->assertSessionHasNoErrors();
        $s = ($this->in)(fn (): string => LabSample::query()->latest('created_at')->orderByDesc('id')->firstOrFail()->id);
        $born = ($this->in)(fn (): string => Patient::query()->findOrFail($patient)->birth_date);
        ($this->as)(LQ_TAKER)->post("/centre/tests/take/{$patient}", ['born' => $born, 'name' => true, 'way' => 'said', 'samples' => [$s]])->assertSessionHas('message.kind', 'done');
        ($this->as)(LQ_TAKER)->post("/centre/tests/samples/{$s}/taken", ['code' => ($this->in)(fn (): string => (string) LabSample::query()->findOrFail($s)->code)])->assertSessionHas('message.kind', 'done');
        ($this->as)(LQ_TECH)->post("/centre/tests/samples/{$s}/answer", ['to' => 'here'])->assertSessionHas('message.kind', 'done');

        return ($this->in)(fn (): string => LabWork::query()->where('sample_id', $s)->firstOrFail()->id);
    };
    $this->work = fn (string $id): LabWork => ($this->in)(fn (): LabWork => LabWork::query()->findOrFail($id));
    $this->type = fn (string $id, string $value, string $who = LQ_TECH, array $more = [], string $test = 'Potassium') => ($this->as)($who)->post("/centre/bench/{$id}/type", ['seen' => ($this->work)($id)->version, 'values' => [($this->key)($test) => $value], ...$more]);
    $this->release = fn (string $id, string $who = LQ_TECH2, array $more = []) => ($this->as)($who)->post("/centre/bench/{$id}/release", ['seen' => ($this->work)($id)->version, 'compared' => true, ...$more]);
    $this->sent = fn (string $template): int => ($this->in)(fn (): int => CentreMessage::query()->where('template', $template)->count());

    /** The laboratory writes down who signs, and if usual ones may go together. */
    $this->rule = fn (string $signer = 'any', bool $grouped = true, string $jump = '') => ($this->as)(LQ_OWNER)->post("/centre/bench/tests/{$this->tests['Potassium']}", ['parts' => [['key' => ($this->key)('Potassium'), ...$this->number, 'jump' => $jump]], 'machine' => $this->machine, 'copied' => true, 'signer' => $signer, 'grouped' => $grouped]);
    $this->sheet = fn (string $who = LQ_TECH2): array => ($this->props)(($this->as)($who)->get('/centre/bench/sign'))['page'];
    $this->why = fn (string $who = LQ_TECH2): array => array_column(($this->sheet)($who)['rows'], 'why', 'id');
    /** @param  list<string>  $ids */
    $this->sign = fn (array $ids, string $who = LQ_TECH2, array $more = []) => ($this->as)($who)->post('/centre/bench/sign', ['rows' => array_map(fn (string $id): array => ['id' => $id, 'seen' => ($this->work)($id)->version], $ids), 'compared' => true, ...$more]);
    /** Typed by the technologist. */
    $this->ready = function (string $value = '4.2', ?string $patient = null, array $more = []): string {
        $id = ($this->tube)('Potassium', $patient);
        ($this->type)($id, $value, more: $more)->assertSessionHasNoErrors();

        return $id;
    };
    ($this->measure)();

    $this->who = fn (string $phone): string => ($this->in)(fn (): string => StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->name === "P {$phone}")->id);
    $this->board = fn (string $who = LQ_LEAD): array => ($this->props)(($this->as)($who)->get('/centre/lab-quality'))['board'];
    $this->out = function (string $value = '4.2', int $minutes = 30): string {
        $id = ($this->ready)($value);
        $this->travel($minutes)->minutes();
        ($this->release)($id)->assertSessionHas('message.kind', 'done');

        return $id;
    };
    $this->open = fn (string $kind, ?string $about, string $for = LQ_TECH, array $more = []) => ($this->as)(LQ_LEAD)->from('/centre/lab-quality')->post('/centre/lab-quality/repairs', ['key' => (string) str()->uuid(), 'kind' => $kind, 'about' => $about, 'title' => 'It has to be right', 'for' => ($this->who)($for), 'due' => '2027-09-20', ...$more]);
    $this->fix = fn (): LabFix => ($this->in)(fn (): LabFix => LabFix::query()->latest('number')->firstOrFail());
    $this->step = fn (string $what, array $data, string $who = LQ_TECH) => ($this->as)($who)->from('/centre')->post('/centre/lab-quality/repairs/'.($this->fix)()->id."/{$what}", $data);
    $this->write = fn (array $more = [], string $who = LQ_LEAD) => ($this->as)($who)->from('/centre/lab-quality/methods')->post('/centre/lab-quality/methods', ['id' => null, 'name' => 'Potassium', 'tests' => [$this->tests['Potassium']], 'words' => 'Compare the tube with the list.', 'changed' => '', ...$more]);
    $this->version = fn (): LabMethodVersion => ($this->in)(fn (): LabMethodVersion => LabMethodVersion::query()->latest('number')->orderByDesc('created_at')->firstOrFail());
    $this->approve = fn (string $who = LQ_MANAGER, string $until = '2028-09-01', ?string $seen = null) => ($this->as)($who)->from('/centre')->post('/centre/lab-quality/versions/'.($this->version)()->id.'/approve', ['seen' => $seen ?? ($this->version)()->print(), 'until' => $until, 'looked' => true]);
    $this->read = fn (string $who, bool $yes = true) => ($this->as)($who)->from('/centre')->post('/centre/lab-quality/versions/'.($this->version)()->id.'/read', ['understood' => $yes]);
});

it('counts what is in time against the own time of the laboratory, and never says 100 when one was late', function (): void {
    ($this->out)('4.2', 30);
    ($this->out)('4.3', 60);
    expect(($this->board)()['numbers'])->toMatchArray(['percent' => 100, 'many' => 2]);
    ($this->out)('4.4', 61);
    $b = ($this->board)();
    expect($b['numbers']['percent'])->toBe(67)->and($b['tests'][0])->toMatchArray(['name' => 'Potassium', 'target' => 60, 'many' => 3, 'percent' => 67, 'middle' => 60, 'slow' => 61])->and($b['hours'][0]['at'])->toBe(8)->and($b['weekdays'][0]['at'])->toBe(1)->and($b['noTarget'])->toContain('HIV test');
    // Of 300 one late is 99, not 100.
    $r = new ReflectionMethod(LabQualityReport::class, 'percent');
    expect([$r->invoke(app(LabQualityReport::class), 299, 300), $r->invoke(app(LabQualityReport::class), 0, 0)])->toBe([99, null]);
});

it('shows what is late now with who has it, and never the name of a patient', function (): void {
    $todo = ($this->tube)();
    $typed = ($this->ready)();
    $this->travel(75)->minutes();
    $b = ($this->board)();
    expect(array_column($b['late'], 'state', 'id'))->toBe([$todo => 'todo', $typed => 'typed'])->and(array_column($b['late'], 'by', 'id')[$typed])->toBe('P '.LQ_TECH)->and($b['late'][0]['minutes'])->toBe(15)
        ->and(json_encode($b))->not->toContain('Khumalo')->not->toContain('Lerato');
    expect(($this->props)(($this->as)(LQ_LEAD)->get('/centre'))['labQuality'])->toBe(2);
});

it('lists a corrected result with its reason, and says when nobody has read the new one', function (): void {
    $id = ($this->out)();
    ($this->as)(LQ_DOCTOR)->post("/centre/tests/results/{$id}/seen", ['seen' => 1, 'words' => ''])->assertRedirect();
    ($this->type)($id, '4.9', more: ['reason' => 'Typed in the wrong line'])->assertSessionHasNoErrors();
    // Typed, not out: nobody outside has got it yet.
    expect(($this->board)()['corrections'])->toBe([]);
    ($this->release)($id);
    expect(($this->board)()['corrections'][0])->toMatchArray(['test' => 'Potassium', 'reason' => 'Typed in the wrong line', 'version' => 2, 'last' => true, 'read' => null, 'fix' => null]);
    ($this->as)(LQ_DOCTOR)->post("/centre/tests/results/{$id}/seen", ['seen' => 2, 'words' => ''])->assertRedirect();
    expect(($this->board)()['corrections'][0]['read'])->toContain('P '.LQ_DOCTOR);
});

it('goes from a cause to proof, and never lets the same person close it', function (): void {
    ($this->measure)('3.9', '6.0', 'New liquid')->assertRedirect();
    $check = ($this->board)()['machines'][0];
    expect($check['values'])->toContain('Low control 3.9 mmol/l instead of 2.8 to 3.2');
    ($this->open)('machine', $check['id'])->assertSessionHas('message.kind', 'done');
    ($this->open)('machine', $check['id'])->assertSessionHas('message.kind', 'stopped');
    expect(($this->sent)('task_given'))->toBe(1);
    // No proof before a cause.
    ($this->step)('proof', ['proof' => 'It is fine now'])->assertSessionHas('message.kind', 'stopped');
    ($this->step)('plan', ['cause' => 'tool', 'why' => 'Old liquid', 'what' => 'A day on each bottle'])->assertSessionHas('message.kind', 'done');
    ($this->step)('proof', ['proof' => 'Ten good checks'], LQ_LEAD)->assertSessionHas('message.kind', 'done');
    ($this->step)('judge', ['worked' => true], LQ_LEAD)->assertSessionHas('message.kind', 'stopped');
    ($this->step)('judge', ['worked' => true])->assertForbidden();
    ($this->step)('judge', ['worked' => false, 'words' => ''], LQ_MANAGER)->assertSessionHasErrors('words');
    ($this->step)('judge', ['worked' => false, 'words' => 'Only one day'], LQ_MANAGER)->assertSessionHas('message.kind', 'done');
    expect([($this->fix)()->step, ($this->fix)()->proof])->toBe(['doing', null]);
    ($this->step)('proof', ['proof' => 'Twenty good checks'])->assertSessionHas('message.kind', 'done');
    ($this->step)('judge', ['worked' => true, 'words' => ''], LQ_MANAGER)->assertSessionHas('message.kind', 'done');
    expect(($this->fix)()->step)->toBe('closed')->and(($this->board)()['machines'][0]['fix']['step'])->toBe('closed');
    // Closed: it may be opened again as a new one.
    ($this->open)('machine', $check['id'])->assertSessionHas('message.kind', 'done');
    expect(($this->fix)()->number)->toBe(2);
});

it('refuses two people that are one in the database too', function (): void {
    ($this->open)('other', null)->assertSessionHas('message.kind', 'done');
    ($this->in)(fn () => DB::table('lab_fixes')->update(['done_by' => $this->lerato, 'closed_by' => $this->lerato]));
})->throws(QueryException::class, 'lab_fixes_two_people');

it('counts before and after for the same test', function (): void {
    ($this->out)('4.2', 90);
    ($this->out)('4.3', 90);
    ($this->open)('late', $this->tests['Potassium'])->assertSessionHas('message.kind', 'done');
    ($this->step)('plan', ['cause' => 'rush', 'why' => 'Too many at once', 'what' => 'Two people']);
    ($this->step)('proof', ['proof' => 'It is quicker now']);
    $this->travel(1)->minutes();
    ($this->out)('4.4', 20);
    $page = ($this->props)(($this->as)(LQ_MANAGER)->get('/centre/lab-quality/repairs/'.($this->fix)()->id))['fix'];
    expect($page['numbers'])->toMatchArray(['what' => 'late', 'before' => ['value' => 2, 'of' => 2]])->and($page['numbers']['after'])->toMatchArray(['value' => 0, 'of' => 1])->and($page['may'])->toMatchArray(['judge' => true, 'plan' => false]);
});

it('gives a repair only to somebody of the laboratory, for a day that comes', function (): void {
    ($this->open)('other', null, LQ_DESK)->assertSessionHas('message.kind', 'stopped');
    ($this->open)('other', null, LQ_TECH, ['due' => '2027-09-05'])->assertSessionHas('message.kind', 'stopped');
    ($this->open)('late', null)->assertSessionHas('message.kind', 'stopped');
    ($this->open)('other', null)->assertSessionHas('message.kind', 'done');
    ($this->step)('hand', ['for' => ($this->who)(LQ_LEAD), 'due' => '2027-10-01'], LQ_MANAGER)->assertSessionHas('message.kind', 'done');
    ($this->step)('plan', ['cause' => 'other', 'why' => 'Not mine', 'what' => 'Not mine'])->assertSessionHas('message.kind', 'stopped');
    expect(($this->fix)()->for_id)->toBe(($this->who)(LQ_LEAD));
});

it('needs a second person for a method, and asks everybody again after a new version', function (): void {
    ($this->write)()->assertSessionHas('message.kind', 'done');
    // Nobody reads a draft.
    ($this->read)(LQ_TECH)->assertSessionHas('message.kind', 'stopped');
    ($this->approve)(LQ_LEAD)->assertSessionHas('message.kind', 'stopped');
    ($this->approve)(LQ_MANAGER, '2027-09-06')->assertSessionHas('message.kind', 'stopped');
    // Changed after the other one opened it.
    $seen = ($this->version)()->print();
    ($this->write)(['id' => ($this->version)()->method_id, 'words' => 'Compare the tube.'])->assertSessionHas('message.kind', 'done');
    ($this->approve)(seen: $seen)->assertSessionHas('message.kind', 'stopped');
    ($this->approve)()->assertSessionHas('message.kind', 'done');
    $first = ($this->version)();
    ($this->read)(LQ_TECH, false)->assertSessionHasErrors('understood');
    expect(($this->props)(($this->as)(LQ_TECH)->get('/centre/bench'))['board']['methods'])->toBe(1);
    ($this->read)(LQ_TECH)->assertSessionHas('message.kind', 'done');
    ($this->read)(LQ_TECH)->assertSessionHas('message.kind', 'done');
    $tech = ($this->who)(LQ_TECH);
    expect(($this->in)(fn (): int => LabMethodRead::query()->where('staff_member_id', $tech)->count()))->toBe(1)->and(($this->props)(($this->as)(LQ_TECH)->get('/centre/bench'))['board']['methods'])->toBe(0);
    ($this->write)(['id' => $first->method_id, 'words' => 'Compare, then read aloud.', 'changed' => 'Read aloud'])->assertSessionHas('message.kind', 'done');
    // The old one counts until the new one is approved.
    expect(($this->props)(($this->as)(LQ_TECH)->get('/centre/bench'))['board']['methods'])->toBe(0);
    ($this->approve)()->assertSessionHas('message.kind', 'done');
    expect(($this->props)(($this->as)(LQ_TECH)->get('/centre/bench'))['board']['methods'])->toBe(1)->and(($this->in)(fn (): array => LabMethodVersion::query()->orderBy('number')->pluck('state', 'number')->all()))->toBe([1 => 'old', 2 => 'current']);
    ($this->as)(LQ_MANAGER)->get("/centre/lab-quality/methods/{$first->method_id}")->assertInertia(fn (AssertableInertia $p) => $p->where('method.current.number', 2)->has('method.before', 1)->where('method.people', fn ($people): bool => collect($people)->whereNull('at')->count() === 3));
});

it('shows the method beside the test, and stops nobody', function (): void {
    ($this->write)();
    ($this->approve)();
    $id = ($this->tube)();
    $page = fn (): array => ($this->props)(($this->as)(LQ_TECH)->get("/centre/bench/{$id}"))['page']['methods'][0];
    expect($page())->toMatchArray(['number' => 1, 'read' => false, 'over' => false]);
    ($this->type)($id, '4.2')->assertSessionHasNoErrors();
    ($this->in)(fn () => LabMethodVersion::query()->update(['valid_until' => '2027-09-01']));
    expect($page()['over'])->toBeTrue();
    // A nurse who typed this test has to read it too. One who did not, has not.
    expect(($this->props)(($this->as)(LQ_NURSE)->get('/centre/bench'))['board']['methods'])->toBe(0);
    ($this->type)(($this->tube)(), '4.3', LQ_NURSE)->assertSessionHasNoErrors();
    expect(($this->props)(($this->as)(LQ_NURSE)->get('/centre/bench'))['board']['methods'])->toBe(1);
});

it('keeps a PDF locked, gives it only as a file, and takes nothing else', function (): void {
    Storage::fake(config()->string('platform.papers_disk'));
    ($this->write)(['words' => '', 'pdf' => UploadedFile::fake()->createWithContent('a.pdf', '<script>alert(1)</script>')])->assertSessionHas('message.kind', 'stopped');
    ($this->write)(['words' => ''])->assertSessionHas('message.kind', 'stopped');
    ($this->write)(['words' => '', 'pdf' => UploadedFile::fake()->createWithContent('a.pdf', "%PDF-1.4\nSECRET-METHOD\n%%EOF")])->assertSessionHas('message.kind', 'done');
    $v = ($this->version)();
    $disk = Storage::disk(config()->string('platform.papers_disk'));
    expect($disk->allFiles())->toHaveCount(1)->and((string) $disk->get($disk->allFiles()[0]))->not->toContain('SECRET-METHOD');
    // A draft is only for who looks after the laboratory.
    ($this->as)(LQ_TECH)->get("/centre/lab-quality/versions/{$v->id}/file")->assertForbidden();
    ($this->approve)();
    $file = ($this->as)(LQ_TECH)->get("/centre/lab-quality/versions/{$v->id}/file")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($file->headers->get('Content-Disposition'))->toStartWith('attachment')->and($file->getContent())->toContain('SECRET-METHOD');
    // The next version can keep it.
    ($this->write)(['id' => $v->method_id, 'words' => 'And read it aloud', 'keep_pdf' => true])->assertSessionHas('message.kind', 'done');
    expect(($this->version)()->pdf_print)->toBe($v->pdf_print);
});

it('prints for an inspector, without a patient and without a claim', function (): void {
    ($this->out)();
    ($this->write)();
    ($this->approve)();
    $r = ($this->as)(LQ_MANAGER)->get('/centre/lab-quality/paper?from=2020-01-01&to=2030-01-01')->assertOk();
    $page = ($this->props)($r)['page'];
    expect([$page['from'], $page['to'], $page['checks']])->toBe(['2026-09-06', '2027-09-06', 1])->and($page['methods'][0])->toMatchArray(['number' => 1, 'by' => 'P '.LQ_MANAGER])->and((string) $r->getContent())->not->toContain('Khumalo');
});

it('is closed for others and without the switch, and nobody changes what stands there', function (): void {
    foreach ([LQ_DESK, LQ_TAKER] as $who) {
        ($this->as)($who)->get('/centre/lab-quality')->assertForbidden();
        ($this->as)($who)->get('/centre/lab-quality/methods')->assertForbidden();
    }

    ($this->as)(LQ_TECH)->get('/centre/lab-quality')->assertForbidden();
    ($this->as)(LQ_TECH)->get('/centre/lab-quality/methods')->assertOk();
    ($this->open)('other', null);
    ($this->turn)(['laboratory', 'lab-results', 'signing']);
    ($this->as)(LQ_LEAD)->get('/centre/lab-quality')->assertNotFound();
    expect(($this->props)(($this->as)(LQ_LEAD)->get('/centre'))['labQuality'])->toBeNull()->and(($this->props)(($this->as)(LQ_TECH)->get('/centre/bench'))['board']['methods'])->toBeNull();
    ($this->in)(fn () => DB::table('lab_fix_lines')->delete());
})->throws(QueryException::class, 'permission denied');

it('makes the demo on every day of the week', function (): void {
    config(['platform.demo' => true]);

    // On a Monday and a Tuesday days with a story fell on a weekend, and the demo broke.
    foreach (['2027-09-13', '2027-09-14', '2027-09-15'] as $n => $day) {
        $this->travelTo(new DateTimeImmutable("{$day} 10:00", new DateTimeZone('Africa/Johannesburg')));
        $this->artisan('demo:centre', ['phone' => "08216770{$n}1", 'name' => "Demo {$n}", '--lab-quality' => ''])->assertSuccessful();
    }
});
