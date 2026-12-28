<?php

declare(strict_types=1);

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Phone;
use App\Lab\LabMachine;
use App\Lab\LabMachineCheck;
use App\Lab\LabResult;
use App\Lab\LabResultLine;
use App\Lab\LabSample;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\LabMachines\MachineMessage;
use App\LabMachines\MachineSay;
use App\LabMachines\MachineTalk;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

const T_OWNER = '0821722001';
const T_TECH = '0821722002';
const T_SECOND = '0821722003';
const T_DESK = '0821722004';
const T_DOCTOR = '0821722005';
const T_TAKER = '0821722006';

/** @param  list<array{string, string, string, 3?: string}>  $values */
function astm(string $sample, array $values, string $kind = 'N', string $at = '20270906081500'): string
{
    return implode("\r", ["H|\\^&|||Testalyser|||||||P|1|{$at}", 'P|1', "O|1|{$sample}||^^^ALL|R||||||{$kind}", ...array_map(fn (int $i): string => 'R|'.($i + 1)."|^^^{$values[$i][0]}|{$values[$i][1]}|{$values[$i][2]}||".($values[$i][3] ?? '').'||F', array_keys($values)), 'L|1|N'])."\r";
}

beforeEach(function (): void {
    // A Monday.
    $this->travelTo(new DateTimeImmutable('2027-09-06 08:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Sunrise', T_OWNER, 'hospital');
    $this->turn = function (array $keys = ['laboratory', 'lab-results', 'lab-machines']): void {
        Update::query()->delete();
        array_map(fn (string $k) => Update::query()->create(['key' => $k, 'state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]), $keys);
        app()->forgetScopedInstances();
    };
    ($this->turn)();
    $this->in = function (Closure $work, ?Centre $c = null): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run(($c ?? $this->centre)->id, $work);
    };
    $this->patient = ($this->in)(function (): string {
        $owner = StaffMember::query()->oldest()->firstOrFail();

        foreach ([[T_TECH, 'lab-technologist'], [T_SECOND, 'pathologist'], [T_DESK, 'receptionist'], [T_DOCTOR, 'doctor-and-solo-gp'], [T_TAKER, 'sample-collector']] as [$phone, $role]) {
            app(Team::class)->invite(Phone::from($phone), "P {$phone}", [$role], $owner);
        }

        StaffMember::query()->where('status', 'invited')->update(['status' => 'active']);

        return app(PatientBook::class)->register(new PatientDetails('Lerato', 'Khumalo', '1980-04-15', 'female', 'none', null, null, 'cash', null), [], 1, $owner)->id;
    });
    $this->as = fn (string $phone): object => at($this, $phone, $this->centre);
    $this->props = fn (TestResponse $r): array => $r->assertOk()->viewData('page')['props'];
    ($this->as)(T_OWNER)->post('/centre/tests/setup/places', ['name' => 'Ours', 'own' => true]);
    $lab = ($this->props)(($this->as)(T_OWNER)->get('/centre/tests/setup'))['labs'][0]['id'];

    foreach (['Salts', 'Sugar'] as $name) {
        ($this->as)(T_OWNER)->post('/centre/tests/setup/tests', ['lab' => $lab, 'name' => $name, 'tube' => 'gold', 'keep' => 'room', 'careful' => false, 'copied' => true])->assertSessionHas('message.kind', 'done');
    }

    $this->tests = collect(($this->props)(($this->as)(T_OWNER)->get('/centre/tests/setup'))['tests'])->pluck('id', 'name')->all();
    // Invented numbers, only for this test.
    ($this->as)(T_OWNER)->post('/centre/bench/machines', ['name' => 'Analyser', 'hours' => 24, 'copied' => true, 'levels' => [['name' => 'Low control', 'unit' => 'mmol/l', 'low' => '2.8', 'high' => '3.2'], ['name' => 'High control', 'unit' => 'mmol/l', 'low' => '5.8', 'high' => '6.2']]])->assertSessionHasNoErrors();
    $this->machine = ($this->in)(fn (): string => LabMachine::query()->sole()->id);
    $this->number = fn (string $name): array => ['name' => $name, 'unit' => 'mmol/l', 'kind' => 'number', 'least' => '1', 'most' => '200', 'ranges' => [['sex' => 'any', 'from' => 18, 'low' => '3.5', 'high' => '150', 'callLow' => '2.5', 'callHigh' => '']]];
    $this->describe = fn (string $test, array $parts, ?string $machine) => ($this->as)(T_OWNER)->post("/centre/bench/tests/{$this->tests[$test]}", ['parts' => $parts, 'machine' => $machine, 'copied' => true])->assertSessionHasNoErrors();
    ($this->describe)('Salts', [($this->number)('Potassium'), ($this->number)('Sodium')], $this->machine);
    ($this->describe)('Sugar', [($this->number)('Sugar')], $this->machine);
    $this->part = fn (string $test, int $i = 0): string => ($this->in)(fn (): string => LabTest::query()->findOrFail($this->tests[$test])->parts[$i]['key']);
    $this->levels = ($this->in)(fn (): array => array_column(LabMachine::query()->sole()->levels, 'key'));
    $this->way = fn (array $more = []) => ($this->as)(T_OWNER)->post("/centre/bench/machines/{$this->machine}/link/way", ['way' => 'astm', 'plain' => 'N, H', ...$more]);
    $this->lines = fn (): array => [['code' => 'K', 'test' => $this->tests['Salts'], 'part' => ($this->part)('Salts'), 'unit' => 'mmol/L'], ['code' => 'NA', 'test' => $this->tests['Salts'], 'part' => ($this->part)('Salts', 1), 'unit' => 'mmol/L'], ['code' => 'GLU', 'test' => $this->tests['Sugar'], 'part' => ($this->part)('Sugar'), 'unit' => 'mmol/L'], ['code' => 'LIP', 'test' => '', 'part' => '', 'unit' => '']];
    $this->controls = [['sample' => 'QC1', 'code' => 'K', 'level' => $this->levels[0], 'unit' => 'mmol/L'], ['sample' => 'QC2', 'code' => 'K', 'level' => $this->levels[1], 'unit' => 'mmol/L']];
    $this->codes = fn (?array $codes = null, ?array $controls = null) => ($this->as)(T_OWNER)->post("/centre/bench/machines/{$this->machine}/link/codes", ['codes' => $codes ?? ($this->lines)(), 'controls' => $controls ?? $this->controls, 'compared' => true]);
    ($this->way)()->assertSessionHas('message.kind', 'done');
    ($this->codes)()->assertSessionHasNoErrors()->assertSessionHas('message.kind', 'done');
    $this->newKey = function (): string {
        ($this->as)(T_OWNER)->post("/centre/bench/machines/{$this->machine}/link/key")->assertSessionHas('message.kind', 'done');

        return (string) session('machine_key');
    };
    $this->key = ($this->newKey)();
    $this->say = fn (string $text, bool $cut = false, ?string $key = null, ?string $place = null): TestResponse => $this->withToken($key ?? $this->key)->postJson('/api/machines/'.($place ?? $this->centre->id).'/say', ['said' => base64_encode($text), 'cut' => $cut]);
    $this->good = fn () => ($this->as)(T_TECH)->post("/centre/bench/machines/{$this->machine}/check", ['values' => array_combine($this->levels, ['3.0', '6.0'])])->assertSessionHas('message.kind', 'done');
    /** Ordered, taken, and received or not. @return array{string, string} work and code */
    $this->tube = function (array $tests = ['Sugar'], bool $here = true): array {
        ($this->as)(T_DOCTOR)->post("/centre/tests/patients/{$this->patient}", ['key' => (string) str()->uuid(), 'tests' => array_map(fn (string $t): string => $this->tests[$t], $tests), 'reason' => 'Tired', 'sure' => true, 'talked' => true])->assertSessionHasNoErrors();
        $s = ($this->in)(fn (): string => LabSample::query()->latest('created_at')->orderByDesc('id')->firstOrFail()->id);
        ($this->as)(T_TAKER)->post("/centre/tests/take/{$this->patient}", ['born' => '1980-04-15', 'name' => true, 'way' => 'said', 'samples' => [$s]])->assertSessionHas('message.kind', 'done');
        $code = ($this->in)(fn (): string => (string) LabSample::query()->findOrFail($s)->code);
        ($this->as)(T_TAKER)->post("/centre/tests/samples/{$s}/taken", ['code' => $code])->assertSessionHas('message.kind', 'done');
        $here && ($this->as)(T_TECH)->post("/centre/tests/samples/{$s}/answer", ['to' => 'here'])->assertSessionHas('message.kind', 'done');

        return [$here ? ($this->in)(fn (): string => LabWork::query()->where(['sample_id' => $s, 'test_id' => $this->tests[$tests[0]]])->firstOrFail()->id) : '', $code, $s];
    };
    $this->work = fn (string $id): LabWork => ($this->in)(fn (): LabWork => LabWork::query()->findOrFail($id));
    $this->page = fn (): array => ($this->props)(($this->as)(T_TECH)->get('/centre/bench/talk'))['page'];
    $this->why = fn (int $i = 0): array => array_column(($this->page)()['rows'][$i]['reasons'], 'key');
    $this->do = fn (string $say, string $what, array $more = [], string $who = T_TECH) => ($this->as)($who)->post("/centre/bench/talk/{$say}/{$what}", $more);
});

/* ---------- Reading ---------- */

it('reads ASTM records with the signs that the header names, and the value that is not final gets a sign', function (): void {
    expect(MachineTalk::read(astm('ABC', [['K', '4.1', 'mmol/L'], ['NA', '140', 'mmol/L', 'H']]), 'OBR-3', []))->toBe([['sample' => 'ABC', 'control' => false, 'values' => [
        ['code' => 'K', 'value' => '4.1', 'unit' => 'mmol/L', 'flag' => '', 'words' => ''], ['code' => 'NA', 'value' => '140', 'unit' => 'mmol/L', 'flag' => 'H', 'words' => '']]]]);
    // Other dividing signs, an escape, a comment, a status, and a second order for the same tube.
    $odd = "H*~!%***X\rO*1*T1!2\rR*1*!!!A!1*5*g%S%l***P\rC*1*I*a%F%b\rO*2*T1\rR*1*B*7*\rO*3*Q1**x*******Q\rR*1*!!!A*9\rL*1\r";
    expect(MachineTalk::read($odd, 'OBR-3', []))->toBe([['sample' => 'T1', 'control' => false, 'values' => [['code' => 'A', 'value' => '5', 'unit' => 'g!l', 'flag' => '', 'words' => 'a*b'], ['code' => 'B', 'value' => '7', 'unit' => '', 'flag' => '', 'words' => '']]], ['sample' => 'Q1', 'control' => true, 'values' => [['code' => 'A', 'value' => '9', 'unit' => '', 'flag' => '', 'words' => '']]]]);
    expect(MachineTalk::read("H|\\^&\rO|1|T\rR|1|^^^A|5|||A||P\rC|1|I|Not mixed|G\rL|1\r", 'OBR-3', [])[0]['values'][0])->toMatchArray(['flag' => 'A status P', 'words' => 'Not mixed']);
});

it('reads HL7 results from the place that a person chose, and nothing else', function (): void {
    $text = "MSH|^~\\&|Counter|L|||20270906||ORU^R01|7|P|2.5\rPID|1||9||Name\rOBR|1|FILL2|FILL3^x|ALL\rOBX|1|NM|WBC^White||6.1|10*9/L||N|||F\rNTE|1||A \\T\\ b\rOBX|2|ED|PIC||xxx\rOBX|3|SN|CRP||<^0.5|mg/L\rSPM|1|SPM2&a||BLD\r";
    $read = fn (string $at): array => MachineTalk::read($text, $at, []);
    expect(array_column($read('OBR-3'), 'sample'))->toBe(['FILL3'])->and(array_column($read('OBR-2'), 'sample'))->toBe(['FILL2'])->and(array_column($read('SPM-2'), 'sample'))->toBe(['SPM2']);
    expect($read('OBR-3')[0]['values'])->toBe([['code' => 'WBC', 'value' => '6.1', 'unit' => '10*9/L', 'flag' => 'N', 'words' => 'A & b'], ['code' => 'CRP', 'value' => '<0.5', 'unit' => 'mg/L', 'flag' => '', 'words' => '']]);
    // The tube before its order, and one that is a control.
    expect(MachineTalk::read("MSH|^~\\&|C||||1||OUL^R22|7\rSPM|1|QC1|||||||||Q\rOBR|1\rOBX|1|NM|K||3\rSPM|2|T2\rOBR|1\rOBX|1|NM|K||4\r", 'SPM-2', []))->sequence(fn ($t) => $t->toMatchArray(['sample' => 'QC1', 'control' => true]), fn ($t) => $t->toMatchArray(['sample' => 'T2', 'control' => false]));
    expect(MachineTalk::read("MSH|^~\\&|C||||1||QRY^R02|7\rOBR|1|A|A\rOBX|1|NM|K||4\r", 'OBR-3', []))->toBe([]);
});

it('reads a file by its headings, and does not guess when one is missing or stands twice', function (): void {
    $columns = ['sample' => 'Tube', 'code' => 'Test', 'value' => 'Result', 'unit' => 'Unit', 'flag' => ''];
    expect(MachineTalk::read("\u{FEFF}Tube;Test;Result;Unit\r\nT1;K;\"4;1\";x\r\nT2;K;5;x\r\n", 'OBR-3', $columns))->toHaveCount(2)
        ->and(MachineTalk::read("Tube\tTest\tResult\nT1\tK\t4.1\n", 'OBR-3', $columns)[0]['values'][0])->toMatchArray(['value' => '4.1', 'unit' => ''])
        ->and(MachineTalk::read("Tube;Result\nT1;4\n", 'OBR-3', $columns))->toBe([])->and(MachineTalk::read("Tube;Test;Result;Result\nT1;K;4;5\n", 'OBR-3', $columns))->toBe([]);
    // Rubbish never breaks it.
    foreach (['', "\0\0", 'H', 'H|', 'H|\\^', 'MSH', 'MSH|^~\\&', "H|\\^&\rR|1", "H|\\^&\rR|1|^^^A|5\r", "\xff\xfe\x80", "O|1\rR|1", str_repeat('|', 5000), "MSH|||||||||\rOBX|1|NM"] as $bad) {
        expect(MachineTalk::read($bad, 'SPM-2', $columns))->toBeArray();
    }
});

/* ---------- From the machine to a person ---------- */

it('makes a proposal that counts for nothing until one person confirms it and another one releases it', function (): void {
    ($this->good)();
    [$work, $code] = ($this->tube)();
    ($this->say)(astm($code, [['GLU', '5.40', 'mmol/L']]))->assertOk()->assertExactJson(['got' => true]);
    expect(($this->work)($work)->state)->toBe('todo');
    $row = ($this->page)()['rows'][0];
    expect($row)->toMatchArray(['work' => $work, 'hard' => false, 'reasons' => [], 'right' => true, 'patient' => 'Lerato Khumalo', 'test' => 'Sugar'])->and($row['rows'][0])->toMatchArray(['name' => 'Sugar', 'value' => '5.40', 'unit' => 'mmol/L']);
    ($this->do)($row['id'], 'take', who: T_DESK)->assertForbidden();
    $this->travel(12)->minutes();
    ($this->do)($row['id'], 'take')->assertSessionHas('message.kind', 'done');
    $now = ($this->work)($work);
    expect($now->state)->toBe('typed')->and($now->released_id)->toBeNull();
    ($this->do)($row['id'], 'take')->assertSessionHas('message.kind', 'stopped');
    // Whoever confirmed it cannot release it.
    ($this->as)(T_TECH)->post("/centre/bench/{$work}/release", ['seen' => 1, 'compared' => true])->assertSessionHas('message.kind', 'stopped');
    $side = ($this->props)(($this->as)(T_SECOND)->get("/centre/bench/{$work}"))['page']['talk'];
    expect($side['from'][$now->result_id])->toMatchArray(['machine' => 'Analyser', 'changed' => false])->and(array_values($side['from'][$now->result_id]['values']))->toBe(['5.40']);
    ($this->as)(T_SECOND)->post("/centre/bench/{$work}/release", ['seen' => 1, 'compared' => true])->assertSessionHas('message.kind', 'done');
    expect(($this->work)($work)->state)->toBe('out');
    $page = ($this->page)();
    expect($page['numbers'])->toMatchArray(['share' => 100, 'waits' => 0, 'minutes' => 12, 'silent' => 0])->and(array_sum($page['days']['machine']))->toBe(1);
    expect(($this->in)(fn (): bool => LabResultLine::query()->where('work_id', $work)->get()->contains(fn (LabResultLine $l): bool => str_contains($l->words, 'The person confirmed them as they came'))))->toBeTrue();
    // Nobody reads a tube or a value in the database without the key of the centre.
    expect(json_encode(($this->in)(fn (): array => [DB::table('lab_messages')->get()->all(), DB::table('lab_says')->get()->all()])))->not->toContain('5.40')->not->toContain($code)->not->toContain(base64_encode('GLU'));
});

it('lets a person change a value, and the second person sees both', function (): void {
    ($this->good)();
    [$work, $code] = ($this->tube)();
    ($this->say)(astm($code, [['GLU', '5.4', 'mmol/L']]));
    $say = ($this->page)()['rows'][0]['id'];
    ($this->as)(T_TECH)->post("/centre/bench/{$work}/type", ['seen' => 0, 'say' => $say, 'values' => [($this->part)('Sugar') => '5.6']])->assertSessionHas('message.title', 'Confirmed');
    $page = ($this->props)(($this->as)(T_SECOND)->get("/centre/bench/{$work}"))['page'];
    expect($page['talk']['from'][$page['versions'][0]['id']])->toMatchArray(['changed' => true, 'values' => [($this->part)('Sugar') => '5.4']]);
    expect(($this->page)()['numbers']['share'])->toBe(0);
});

it('gives everything that does not fit to a person, with the reason, and never offers to confirm it', function (): void {
    ($this->good)();
    [$work, $code, $sample] = ($this->tube)();
    $try = function (string $text) use ($work): array {
        ($this->say)($text)->assertOk();
        $row = ($this->page)()['rows'][0];
        $keys = array_column($row['reasons'], 'key');
        expect($row['hard'])->toBeTrue();
        ($this->do)($row['id'], 'take', ['looked' => true])->assertSessionHas('message.kind', 'stopped');
        ($this->do)($row['id'], 'away', ['why' => ''])->assertSessionHasErrors('why');
        ($this->do)($row['id'], 'away', ['why' => 'Looked at it'])->assertSessionHas('message.kind', 'done');
        expect(($this->work)($work)->state)->toBe('todo');

        return $keys;
    };
    expect($try('nonsense'))->toBe(['unread'])
        ->and($try(astm('ZZZZ999999', [['GLU', '5', 'mmol/L']])))->toBe(['sample'])
        ->and($try(astm('', [['GLU', '5', 'mmol/L']])))->toBe(['sample'])
        ->and($try(astm($code, [['NEW', '5', 'mmol/L']])))->toBe(['code'])
        ->and($try(astm($code, [['K', '4', 'mmol/L']])))->toBe(['test'])
        ->and($try(astm($code, [['GLU', '97', 'mg/dL']])))->toBe(['unit'])
        ->and($try(astm($code, [['GLU', '5,4', 'mmol/L']])))->toBe(['value'])
        ->and($try(astm($code, [['GLU', '++++', 'mmol/L']])))->toBe(['value'])
        ->and($try(astm($code, [['GLU', '5.4', 'mmol/L'], ['GLU', '9.4', 'mmol/L']])))->toBe(['two']);
    // Not used here, so nobody has to look.
    ($this->say)(astm($code, [['LIP', '3', '']]))->assertOk();
    expect(($this->page)()['rows'])->toBe([])->and(($this->page)()['numbers']['away'])->toBe(9);
    // Its test moved to another machine, or its unit was changed after somebody compared it.
    ($this->describe)('Sugar', [['key' => ($this->part)('Sugar'), ...($this->number)('Sugar'), 'unit' => 'mg/dl']], null);
    expect($try(astm($code, [['GLU', '5.5', 'mmol/L']])))->toBe(['unit', 'other']);
    // Another label since then.
    ($this->in)(fn () => LabSample::query()->findOrFail($sample)->update(['code' => 'NEWCODE234', 'old_codes' => [$code]]));
    expect($try(astm($code, [['GLU', '5.6', 'mmol/L']])))->toBe(['old']);
});

it('waits for a tube that nobody has received yet, and reads the message again afterwards', function (): void {
    ($this->good)();
    [, $code, $sample] = ($this->tube)(here: false);
    ($this->say)(astm($code, [['GLU', '5.4', 'mmol/L']]));
    expect(($this->why)())->toBe(['here']);
    ($this->as)(T_TECH)->post("/centre/tests/samples/{$sample}/answer", ['to' => 'here']);
    ($this->do)(($this->page)()['rows'][0]['id'], 'again')->assertSessionHas('message.kind', 'done');
    expect(($this->why)())->toBe([])->and(($this->page)()['rows'])->toHaveCount(1);
});

it('wants a look at signs of the machine, a tube sent twice, missing values and a message that broke off', function (): void {
    ($this->good)();
    [$work, $code] = ($this->tube)(['Salts']);
    ($this->say)(astm($code, [['K', '4.1', 'mmol/L', '!'], ['NA', '140', 'mmol/L', 'H']]));
    $first = ($this->page)()['rows'][0];
    expect(array_column($first['reasons'], 'key'))->toBe(['flag'])->and($first['hard'])->toBeFalse();
    ($this->do)($first['id'], 'take')->assertSessionHasErrors('looked');
    // Sent again by the machine, with another value. The first message again, letter by letter, is the same one.
    ($this->say)(astm($code, [['K', '4.1', 'mmol/L', '!'], ['NA', '140', 'mmol/L', 'H']]));
    $this->travel(1)->minutes();
    ($this->say)(astm($code, [['K', '4.3', 'mmol/L']], at: '20270906090000'), true);
    $rows = ($this->page)()['rows'];
    expect($rows)->toHaveCount(2)->and(array_column($rows[1]['reasons'], 'key'))->toBe(['part', 'cut', 'twice'])->and($rows[1]['open'])->toBeTrue();
    ($this->do)($rows[1]['id'], 'take', ['looked' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(T_TECH)->post("/centre/bench/{$work}/type", ['seen' => 0, 'say' => $rows[1]['id'], 'looked' => true, 'values' => [($this->part)('Salts') => '4.3', ($this->part)('Salts', 1) => '139']])->assertSessionHas('message.title', 'Confirmed');
    // What was not chosen is put away by itself.
    expect(($this->page)()['rows'])->toBe([])->and(($this->in)(fn (): array => MachineSay::query()->orderBy('created_at')->pluck('state')->all()))->toBe(['old', 'taken']);
});

it('never writes over what a person typed before', function (): void {
    ($this->good)();
    [$work, $code] = ($this->tube)();
    ($this->as)(T_TECH)->post("/centre/bench/{$work}/type", ['seen' => 0, 'values' => [($this->part)('Sugar') => '5.1']])->assertSessionHas('message.kind', 'done');
    ($this->say)(astm($code, [['GLU', '9.9', 'mmol/L']]));
    // The one who typed it may be alone and type it again, so the page does not show the first time.
    expect(($this->why)())->toBe(['late'])->and(($this->page)()['rows'][0]['typed'])->toBe([]);
    $row = ($this->props)(($this->as)(T_SECOND)->get("/centre/bench/{$work}"))['page']['talk']['says'][0];
    expect(array_values($row['typed']))->toBe(['5.1']);
    ($this->do)($row['id'], 'take', ['looked' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(T_TECH)->post("/centre/bench/{$work}/type", ['seen' => 1, 'say' => $row['id'], 'looked' => true, 'values' => [($this->part)('Sugar') => '9.9']])->assertSessionHas('message.kind', 'stopped');
    expect(($this->in)(fn (): int => LabResult::query()->count()))->toBe(1);
});

/* ---------- Controls ---------- */

it('takes the control from the machine, but a person makes the check of it', function (): void {
    [, $code] = ($this->tube)();
    ($this->say)(astm($code, [['GLU', '5.4', 'mmol/L']]));
    ($this->do)(($this->page)()['rows'][0]['id'], 'take')->assertSessionHas('message.kind', 'stopped');
    ($this->say)(astm('QC1', [['K', '3.0', 'mmol/L'], ['GLU', '1', 'mmol/L']], 'Q'));
    $control = fn (array $more = []) => ($this->as)(T_TECH)->post("/centre/bench/machines/{$this->machine}/link/control", $more);
    expect(($this->page)()['controls'][0]['missing'])->toBe(['High control']);
    $control()->assertSessionHas('message.kind', 'stopped');
    ($this->say)(astm('QC2', [['K', '6.1', 'mmol/L']], 'Q'));
    expect(($this->in)(fn (): int => LabMachineCheck::query()->count()))->toBe(0);
    $control()->assertSessionHas('message.title', 'The machine is right');
    ($this->do)(($this->page)()['rows'][0]['id'], 'take')->assertSessionHas('message.kind', 'done');
    expect(($this->page)()['controls'])->toBe([]);
});

it('stops at once when a control is outside, and a newer good one does not hide it', function (): void {
    ($this->good)();
    [$work, $code] = ($this->tube)();
    ($this->say)(astm($code, [['GLU', '5.4', 'mmol/L']]));
    ($this->say)(astm('QC1', [['K', '3.9', 'mmol/L']], 'Q'));
    ($this->say)(astm('QC2', [['K', '6.0', 'mmol/L']], 'Q'));
    ($this->say)(astm('QC1', [['K', '3.0', 'mmol/L']], 'Q', '20270906093000'));
    $page = ($this->page)();
    expect($page['rows'][0]['right'])->toBeFalse()->and($page['controls'][0])->toMatchArray(['outside' => true, 'missing' => []])->and(array_column($page['controls'][0]['values'], 'value'))->toBe(['3.9', '6.0']);
    // Neither from the machine nor by hand.
    ($this->do)($page['rows'][0]['id'], 'take')->assertSessionHas('message.kind', 'stopped');
    ($this->as)(T_TECH)->post("/centre/bench/{$work}/type", ['seen' => 0, 'values' => [($this->part)('Sugar') => '5.4']])->assertSessionHas('message.kind', 'stopped');
    $control = fn (array $more = []) => ($this->as)(T_TECH)->post("/centre/bench/machines/{$this->machine}/link/control", $more);
    $control()->assertSessionHasErrors('words');
    $control(['words' => 'New control opened'])->assertSessionHas('message.title', 'The machine is closed');
    // The newer one still waits, and the other level has to be measured again too.
    expect(($this->page)()['controls'][0])->toMatchArray(['outside' => false, 'missing' => ['High control']]);
    ($this->say)(astm('QC2', [['K', '6.0', 'mmol/L']], 'Q', '20270906093500'));
    $control()->assertSessionHas('message.title', 'The machine is right');
    ($this->do)(($this->page)()['rows'][0]['id'], 'take')->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn (): array => LabMachineCheck::query()->orderBy('id')->pluck('ok')->all()))->toBe([true, false, true]);
});

it('asks when it does not know a control, and a control can be put away only with a reason', function (): void {
    ($this->good)();
    ($this->say)(astm('QC9', [['K', '3.0', 'mmol/L']], 'Q'));
    expect(($this->page)()['controls'][0]['hard']['key'])->toBe('level');
    ($this->codes)(controls: [...$this->controls])->assertSessionHas('message.text', 'One message that waited was read again.');
    ($this->say)(astm('QC1', [['K', '9', 'mmol/L']], 'Q'));
    ($this->do)(($this->page)()['controls'][0]['say'], 'away', ['why' => 'Wrong tube in the place of the control'])->assertSessionHas('message.kind', 'done');
    expect(($this->page)()['controls'])->toBe([])->and(($this->page)()['machines'][0]['right'])->toBeTrue();
    $this->travel(1)->minutes();
    expect(json_encode(($this->props)(($this->as)(T_OWNER)->get('/centre/activity'))))->toContain('lab.link.away');
});

/* ---------- Setting up ---------- */

it('takes a list of codes only when a person has compared it, and nothing stands there twice', function (): void {
    $lines = ($this->lines)();
    ($this->as)(T_OWNER)->post("/centre/bench/machines/{$this->machine}/link/codes", ['codes' => $lines, 'controls' => []])->assertSessionHasErrors('compared');
    ($this->codes)([$lines[0], [...$lines[1], 'part' => $lines[0]['part']]])->assertSessionHasErrors('codes.1');
    ($this->codes)([[...$lines[0], 'part' => 'nope']])->assertSessionHasErrors('codes.0');
    ($this->codes)([$lines[3], [...$lines[0], 'code' => 'LIP']])->assertSessionHasErrors('codes.1');
    ($this->codes)(controls: [$this->controls[0], [...$this->controls[1], 'level' => $this->levels[0]]])->assertSessionHasErrors('controls.1');
    ($this->way)(['way' => 'file', 'columns' => ['sample' => 'A', 'code' => 'A', 'value' => 'B']])->assertSessionHasErrors('columns');
    ($this->way)(['way' => 'hl7'])->assertSessionHasErrors('sample_at');
    ($this->way)(['way' => 'fax'])->assertSessionHasErrors('way');
    ($this->as)(T_DESK)->post("/centre/bench/machines/{$this->machine}/link/way", ['way' => 'astm'])->assertForbidden();
    ($this->as)(T_DESK)->get('/centre/bench/talk')->assertForbidden();
});

it('shows codes that came in, and reads what waits again when they are explained', function (): void {
    ($this->good)();
    [, $code] = ($this->tube)();
    ($this->say)(astm($code, [['GLUX', '5.4', 'mmol/L']]));
    $page = ($this->props)(($this->as)(T_TECH)->get("/centre/bench/machines/{$this->machine}/link"))['page'];
    expect($page['seenCodes'])->toBe([['code' => 'GLUX', 'unit' => 'mmol/L']])->and($page['messages'][0]['text'])->toContain($code)->and($page)->not->toHaveKey('key_print');
    ($this->codes)([...($this->lines)(), [...($this->lines)()[2], 'code' => 'GLUX']])->assertSessionHasErrors();
    ($this->codes)([...array_slice(($this->lines)(), 0, 2), [...($this->lines)()[2], 'code' => 'GLUX']])->assertSessionHasNoErrors();
    expect(($this->why)())->toBe([])->and(($this->page)()['rows'])->toHaveCount(1);
});

/* ---------- The door ---------- */

it('opens the door only with the key of this machine, and an ended key ends at once', function (): void {
    $text = astm('X', [['K', '4', 'mmol/L']]);
    ($this->say)($text, key: 'wrong')->assertUnauthorized();
    ($this->say)($text, key: '')->assertUnauthorized();
    $other = openCentre('Other', '0821722099', 'hospital');
    ($this->say)($text, place: $other->id)->assertUnauthorized();
    ($this->say)($text, place: (string) str()->uuid())->assertUnauthorized();
    $new = ($this->newKey)();
    ($this->say)($text)->assertUnauthorized();
    ($this->say)($text, key: $new)->assertOk();
    ($this->as)(T_OWNER)->post("/centre/bench/machines/{$this->machine}/link/stop")->assertSessionHas('message.kind', 'done');
    ($this->say)($text, key: $new)->assertUnauthorized();
    expect(($this->in)(fn (): int => MachineMessage::query()->count()))->toBe(1)->and(($this->in)(fn (): int => MachineMessage::query()->count(), $other))->toBe(0);
    // The key is nowhere in the database.
    expect(json_encode(($this->in)(fn (): array => DB::table('lab_links')->get()->all())))->not->toContain($new);
});

it('refuses what is broken or too big, and says nothing back but yes', function (): void {
    $send = fn (mixed $said): TestResponse => $this->withToken($this->key)->postJson("/api/machines/{$this->centre->id}/say", ['said' => $said]);
    $send('***')->assertStatus(422);
    $send('')->assertStatus(422);
    $send(['a'])->assertStatus(422);
    $send(base64_encode(str_repeat('x', 1_000_001)))->assertStatus(422);
    // Not clean text, but it is kept as it came.
    $send(base64_encode("H|\\^&\r\xe9\x00\r"))->assertOk()->assertExactJson(['got' => true]);
    expect(($this->in)(fn (): string => MachineMessage::query()->sole()->text()))->toBe("H|\\^&\r\xe9\x00\r");
});

it('lets nobody change or delete a message', function (string $sql): void {
    ($this->say)(astm('X', [['K', '4', 'mmol/L']]));
    expect(fn () => ($this->in)(fn () => DB::statement($sql)))->toThrow(QueryException::class, 'permission denied');
})->with(['update lab_messages set cut = true', 'delete from lab_messages', 'delete from lab_says', 'delete from lab_links']);

it('says since when a machine is silent', function (): void {
    $state = fn (): array => ($this->page)()['machines'][0];
    expect($state()['state'])->toBe('never');
    $beat = fn (array $more = []): TestResponse => $this->withToken($this->key)->postJson("/api/machines/{$this->centre->id}/beat", ['queue' => 0, 'trouble' => '', ...$more])->assertOk();
    $beat();
    expect($state()['state'])->toBe('on');
    $beat(['trouble' => 'machine', 'queue' => 3]);
    expect($state())->toMatchArray(['state' => 'trouble', 'trouble' => 'The machine does not answer', 'queue' => 3]);
    $beat(['trouble' => '<script>']);
    expect($state()['trouble'])->toBe('');
    $this->travel(16)->minutes();
    expect($state())->toMatchArray(['state' => 'silent', 'beat' => '2027-09-06 08:00'])->and(($this->page)()['numbers']['silent'])->toBe(1);
    expect(($this->props)(($this->as)(T_TECH)->get('/centre/bench'))['board']['talk']['silent'][0])->toBe(['name' => 'Analyser', 'since' => '2027-09-06 08:00']);
    // The program lives, but nothing has come for longer than this laboratory finds usual.
    ($this->way)(['quiet_hours' => 2]);
    $this->travel(2)->hours();
    $beat();
    expect($state()['state'])->toBe('quiet');
});

it('does nothing while the switch is off, and results are typed as before', function (): void {
    ($this->good)();
    [$work, $code] = ($this->tube)();
    ($this->say)(astm('QC1', [['K', '9', 'mmol/L']], 'Q'));
    ($this->turn)(['laboratory', 'lab-results']);
    ($this->say)(astm($code, [['GLU', '5.4', 'mmol/L']]))->assertUnauthorized();
    ($this->as)(T_TECH)->get('/centre/bench/talk')->assertNotFound();
    ($this->as)(T_OWNER)->get("/centre/bench/machines/{$this->machine}/link")->assertNotFound();
    expect(($this->props)(($this->as)(T_TECH)->get('/centre/bench'))['board']['talk'])->toBeNull();
    // Not even a control outside holds the work, because nobody could look at it.
    ($this->as)(T_TECH)->post("/centre/bench/{$work}/type", ['seen' => 0, 'values' => [($this->part)('Sugar') => '5.4']])->assertSessionHas('message.kind', 'done');
});
