<?php

declare(strict_types=1);

use App\Care\VitalSigns;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Phone;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Quality\QualityTask;
use App\Quality\TaskDesk;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\WardPilot\ChartCompare;
use App\WardPilot\PilotAnswer;
use App\WardPilot\PilotChart;
use App\WardPilot\PilotSign;
use App\WardPilot\WardPilot;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\Stay;
use App\Wards\Ward;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const PILOT_OWNER = '0821970001';
const PILOT_LEAD = '0821970002';
const PILOT_NURSE = '0821970003';
const PILOT_DOCTOR = '0821970004';
const PILOT_BILLS = '0821970005';
const PILOT_COLLEAGUE = '0821970006';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-10-04 07:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', PILOT_OWNER, 'hospital');

    foreach (['wards', 'ward-paper', 'quality', 'failures', 'ward-pilot'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[PILOT_LEAD, 'Lindiwe', ['ward-manager']], [PILOT_NURSE, 'Grace', ['ward-nurse']], [PILOT_DOCTOR, 'Themba', ['ward-doctor']], [PILOT_BILLS, 'Bella', ['billing-and-claims']], [PILOT_COLLEAGUE, 'Ayanda', ['ward-nurse']]] as [$phone, $name, $roles]) {
            app(Team::class)->invite(Phone::from($phone), $name, $roles, $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $this->ids = StaffMember::query()->get()->pluck('id', 'name');
        [$this->ward, $this->other] = [Ward::create(['name' => 'Ward A'])->id, Ward::create(['name' => 'Ward B'])->id];

        foreach (['Nomvula', 'Sipho', 'Elsewhere'] as $i => $first) {
            $patient = app(PatientBook::class)->register(new PatientDetails($first, 'Dube', '1983-02-25', 'female', 'none', null, null, 'cash', null), [], 40, $owner)->id;
            $stay = Stay::create(['number' => $i + 1, 'patient_id' => $patient, 'why' => 'A secret reason', 'state' => 'in', 'asked_by' => $owner->id, 'asked_at' => now()->subDay(), 'in_at' => now()->subDay(), 'key' => (string) str()->uuid()])->id;
            BedTime::create(['stay_id' => $stay, 'patient_id' => $patient, 'bed_id' => Bed::create(['ward_id' => $i === 2 ? $this->other : $this->ward, 'name' => (string) $i])->id, 'from_at' => now()->subDay(), 'given_by' => $owner->id]);
            $this->{$first} = $stay;
            $this->{"file{$first}"} = $patient;
        }
    });
    $this->key = fn (): string => (string) str()->uuid();
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/pilot');
    $this->plan = fn (array $more = [], string $by = PILOT_LEAD) => ($this->as)($by)->post('/centre/pilot', ['ward' => $this->ward, 'system' => 'OldCare', 'from' => '2027-10-04', 'least' => 1, 'minutes' => 15, 'ready' => ['Everybody has practised', 'Two tablets are charged'], 'words' => 'Clinical lead', 'doctor' => $this->ids['Themba'], 'nurse' => $this->ids['Lindiwe'], 'key' => ($this->key)(), ...$more]);
    $this->do = fn (string $what, array $said = [], string $by = PILOT_LEAD) => ($this->as)($by)->post("/centre/pilot/{$this->pilot}/{$what}", $said);
    $this->board = fn (string $by = PILOT_LEAD): array => ($this->as)($by)->get('/centre/pilot')->assertOk()->viewData('page')['props']['board'];
    $this->go = function (): void {
        ($this->plan)()->assertSessionHasNoErrors();
        $this->pilot = ($this->in)(fn () => WardPilot::query()->sole()->id);

        foreach (array_column(($this->in)(fn () => WardPilot::query()->sole()->ready), 'key') as $key) {
            ($this->do)('ready', ['ready' => $key, 'done' => true]);
        }

        ($this->do)('begin')->assertSessionHas('message.kind', 'done');
    };
    $this->measure = fn (array $values, string $at, string $first = 'Nomvula', ?string $corrects = null): string => ($this->in)(fn () => VitalSigns::create(['patient_id' => $this->{"file{$first}"}, 'values' => $values, 'taken_at' => (new DateTimeImmutable("2027-10-04 {$at}", new DateTimeZone('Africa/Johannesburg'))), 'taken_by' => $this->ids['Grace'], 'key' => ($this->key)(), 'corrects_id' => $corrects, 'why' => $corrects === null ? null : 'Typed wrong'])->id);
    $this->line = fn (string $kind, string $value, ?string $at, string $words = ''): array => ['kind' => $kind, 'words' => $words, 'value' => $value, 'at' => $at];
    $this->type = fn (array $lines, array $more = [], string $by = PILOT_NURSE, ?string $stay = null) => ($this->as)($by)->post("/centre/pilot/{$this->pilot}/people/".($stay ?? $this->Nomvula), ['day' => '2027-10-04', 'lines' => $lines, 'all' => true, 'key' => ($this->key)(), ...$more]);
    $this->file = fn (string $by = PILOT_DOCTOR): array => ($this->as)($by)->get('/centre/pilot/charts/'.($this->in)(fn () => PilotChart::query()->latest()->firstOrFail()->id))->assertOk()->viewData('page')['props']['file']['chart'];
    $this->say = fn (int $line, string $reason, bool $care = false, ?string $words = null, string $by = PILOT_DOCTOR) => ($this->as)($by)->post('/centre/pilot/charts/'.($this->in)(fn () => PilotChart::query()->latest()->firstOrFail()->id), ['line' => $line, 'reason' => $reason, 'care' => $care, 'words' => $words, 'key' => ($this->key)()]);
    $this->talk = fn (array $more = [], string $by = PILOT_NURSE) => ($this->do)('talk', ['people' => [$this->ids['Grace']], 'points' => [], 'go' => 'on', 'seconds' => 200, 'key' => ($this->key)(), ...$more], $by);
});

it('compares by the nearest hour, and never takes 5 for 50', function (): void {
    $i = fn (string $kind, string $value, ?int $minute, string $words = ''): array => ['kind' => $kind, 'words' => $words, 'value' => $value, 'at' => $minute === null ? null : $minute * 60];
    $states = fn (array $ours, array $theirs): array => array_column(ChartCompare::of($ours, $theirs, 15, 240), 'state');
    expect($states([$i('pulse', '80', 480), $i('pulse', '90', 720)], [$i('pulse', '90', 725), $i('pulse', '80,0', 480)]))->toBe(['same', 'same'])
        ->and($states([$i('pulse', '80', 480)], [$i('pulse', '80', 496)]))->toBe(['time'])
        ->and($states([$i('pulse', '80', 480)], [$i('pulse', '80', 495)]))->toBe(['same'])
        ->and($states([$i('pulse', '80', 480)], [$i('pulse', '80', 800)]))->toBe(['ours', 'theirs'])
        ->and($states([$i('given', 'Given', 480, 'Trialin 5 mg')], [$i('given', 'Given', 480, 'TRIALIN 5mg')]))->toBe(['same'])
        ->and($states([$i('given', 'Given', 480, 'Trialin 5 mg')], [$i('given', 'Given', 480, 'Trialin 50 mg')]))->toBe(['ours', 'theirs'])
        ->and($states([$i('given', 'Given', 480, 'Trialin 5 mg')], [$i('given', 'Refused', 480, 'Trialin 5 mg')]))->toBe(['value'])
        ->and($states([$i('allergy', '', null, 'Mockicillin')], []))->toBe(['ours'])
        ->and($states([$i('pulse', '80', 480)], [$i('breaths', '80', 480)]))->toBe(['theirs', 'ours']);
    // Two at the same minute: the one that says the same belongs to it.
    expect($states([$i('pulse', '80', 480), $i('pulse', '95', 480)], [$i('pulse', '95', 480), $i('pulse', '80', 480)]))->toBe(['same', 'same']);
});

it('is gone when it is off, and closed for whoever has nothing to do with it', function (): void {
    ($this->as)(PILOT_BILLS)->get('/centre/pilot')->assertForbidden();
    ($this->plan)([], PILOT_NURSE)->assertForbidden();
    ($this->go)();
    ($this->do)('stop', ['words' => 'No'], PILOT_NURSE)->assertForbidden();
    Update::query()->where('key', 'ward-pilot')->update(['state' => 'stopped', 'percent' => 0]);
    app()->forgetScopedInstances();
    ($this->as)(PILOT_LEAD)->get('/centre/pilot')->assertNotFound();
});

it('begins only when everything on the list of the hospital is ticked, with two different leads', function (): void {
    ($this->plan)(['doctor' => $this->ids['Lindiwe']])->assertSessionHasErrors('nurse');
    ($this->plan)(['doctor' => $this->ids['Grace']])->assertSessionHasErrors('doctor');
    ($this->plan)(['least' => '', 'minutes' => '', 'ready' => []])->assertSessionHasErrors(['least', 'minutes', 'ready']);
    ($this->plan)()->assertSessionHasNoErrors();
    ($this->plan)()->assertSessionHas('message.kind', 'stopped');
    $this->pilot = ($this->in)(fn () => WardPilot::query()->sole()->id);
    ($this->do)('begin')->assertSessionHas('message.kind', 'stopped');
    ($this->type)([($this->line)('pulse', '80', '06:00')])->assertSessionHas('message.kind', 'stopped');
    [$a, $b] = array_column(($this->board)()['ready'], 'key');
    ($this->do)('ready', ['ready' => $a, 'done' => true]);
    ($this->do)('ready', ['ready' => $b, 'done' => true]);
    ($this->do)('ready', ['ready' => $b, 'done' => false]);
    ($this->do)('begin')->assertSessionHas('message.kind', 'stopped');
    ($this->do)('ready', ['ready' => $b, 'done' => true]);
    expect(array_column(($this->board)()['facts'], 'ok'))->each->toBeFalse();
    ($this->do)('begin')->assertSessionHas('message.kind', 'done');
    expect(($this->board)()['pilot'])->toMatchArray(['day' => 1, 'days' => 14, 'paused' => false]);
});

it('hides our chart until the old one is typed, and keeps both as they were', function (): void {
    ($this->go)();
    $first = ($this->measure)(['pulse' => 87, 'temperature' => 36.8], '06:00');
    $sheet = ($this->as)(PILOT_NURSE)->get("/centre/pilot/{$this->pilot}/people/{$this->Nomvula}")->assertOk()->viewData('page')['props']['sheet'];
    // The identity numbers are random, and can hold an 87 by themselves.
    expect(preg_replace('/[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}/', '', (string) json_encode($sheet)))->not->toContain('87')->not->toContain('36.8')->not->toContain('secret');
    ($this->type)([($this->line)('pulse', '900', '06:00')])->assertSessionHasErrors('lines.0.value');
    ($this->type)([($this->line)('pulse', '87', null), ($this->line)('given', 'given', '06:00')])->assertSessionHasErrors(['lines.0.at', 'lines.1.words']);
    ($this->type)([($this->line)('pulse', '87', '06:00')], ['all' => false])->assertSessionHasErrors('all');
    ($this->type)([($this->line)('pulse', '87', '06:00')], ['day' => '2027-10-03'])->assertSessionHasErrors('day');
    ($this->type)([($this->line)('pulse', '87', '06:00')], [], PILOT_NURSE, $this->Elsewhere)->assertNotFound();
    ($this->type)([($this->line)('pulse', '87', '06:05'), ($this->line)('temperature', '38,6', '06:05'), ($this->line)('allergy', '', null, 'Mockicillin')])->assertSessionHasNoErrors();
    expect(array_column(($this->file)()['rows'], 'state', 'kind'))->toBe(['allergy' => 'theirs', 'pulse' => 'same', 'temperature' => 'value']);
    // A correction afterwards does not change what was compared.
    ($this->measure)(['pulse' => 87, 'temperature' => 38.6], '06:00', 'Nomvula', $first);
    expect(($this->file)())->toMatchArray(['same' => 1, 'all' => 3, 'open' => 2]);
    $this->travel(5)->minutes();
    ($this->type)([($this->line)('pulse', '87', '06:05'), ($this->line)('temperature', '38.6', '06:05')]);
    expect(($this->file)())->toMatchArray(['same' => 2, 'all' => 2, 'open' => 0]);
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => PilotChart::query()->update(['picked' => true]))))->toThrow(QueryException::class);
});

it('lets the program choose whose chart is next', function (): void {
    ($this->go)();
    $next = ($this->board)(PILOT_NURSE)['next']['stay'];
    $rest = $next === $this->Nomvula ? $this->Sipho : $this->Nomvula;
    ($this->type)([($this->line)('pulse', '80', '06:00')], [], PILOT_NURSE, $rest);
    expect(($this->file)()['picked'])->toBeTrue()->and(($this->board)(PILOT_NURSE)['next']['stay'])->toBe($next);
    ($this->type)([($this->line)('pulse', '80', '06:00')], [], PILOT_NURSE, $next);
    expect(($this->board)(PILOT_NURSE)['charts'])->toHaveCount(2)->and(array_column(($this->board)()['people'], 'stay'))->not->toContain($this->Elsewhere);
});

it('needs a second person for the reason, and a lead for what could have harmed', function (): void {
    ($this->go)();
    ($this->measure)(['pulse' => 87], '06:00');
    ($this->type)([($this->line)('pulse', '78', '06:00')], [], PILOT_NURSE);
    ($this->say)(0, 'theirs', false, 'Typed wrong', PILOT_NURSE)->assertSessionHas('message.kind', 'stopped');
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => PilotAnswer::create(['chart_id' => PilotChart::query()->sole()->id, 'line' => 0, 'reason' => 'theirs', 'care' => false, 'key' => ($this->key)(), 'made_by' => $this->ids['Grace']]))))->toThrow(QueryException::class);
    ($this->say)(0, 'theirs')->assertSessionHasErrors('words');
    ($this->say)(9, 'late')->assertNotFound();
    // A colleague finds it dangerous. It stays open until a lead has looked, whatever the reason is.
    ($this->say)(0, 'late', true, null, PILOT_COLLEAGUE)->assertSessionHasErrors('words');
    ($this->say)(0, 'late', true, 'The doctor saw the wrong number', PILOT_COLLEAGUE)->assertSessionHas('message.kind', 'done');
    expect(($this->board)()['counts'])->toMatchArray(['open' => 1, 'care' => 1])->and(($this->board)()['missing'])->toContain('care')->not->toContain('open');
    ($this->say)(0, 'late', false, null, PILOT_COLLEAGUE)->assertSessionHas('message.kind', 'stopped');
    ($this->say)(0, 'ours', true, 'Ours has to say who changed it')->assertSessionHas('message.kind', 'done');
    expect(($this->board)()['counts'])->toMatchArray(['open' => 1, 'care' => 0]);
    ($this->say)(0, 'fixed', false, 'Repaired, and nothing had happened');
    expect(($this->board)()['counts'])->toMatchArray(['open' => 0, 'care' => 0])->and(($this->file)()['rows'][0]['answer'])->toMatchArray(['reason' => 'fixed', 'lead' => true, 'by' => 'Themba']);
});

it('talks each day without names, and a pause stops the comparing', function (): void {
    ($this->go)();
    expect(($this->board)()['talk'])->toBeNull();
    ($this->talk)(['go' => 'pause'])->assertSessionHasErrors('words');
    ($this->talk)(['people' => []])->assertSessionHasErrors('people');
    ($this->talk)(['go' => 'pause', 'words' => 'Two are ill, and nobody has time', 'points' => [['kind' => 'near', 'words' => 'Two patients with the same name']]])->assertSessionHas('message.kind', 'done');
    expect(($this->board)()['pilot']['paused'])->toBeTrue()->and(($this->board)()['talk']['points'][0])->toMatchArray(['kind' => 'near', 'task' => null]);
    ($this->type)([($this->line)('pulse', '80', '06:00')])->assertSessionHas('message.kind', 'stopped');
    $this->travel(1)->minutes();
    ($this->talk)();
    expect(($this->board)()['pilot']['paused'])->toBeFalse()->and(($this->board)()['days']['talks'])->toBe([true]);
    $this->travel(1)->minutes();
    ($this->type)([($this->line)('pulse', '80', '06:00')])->assertSessionHasNoErrors();
    // The next day sees what is still open.
    $this->travel(1)->days();
    $page = ($this->as)(PILOT_NURSE)->get("/centre/pilot/{$this->pilot}/talk")->assertOk()->viewData('page')['props']['talk'];
    expect($page)->toMatchArray(['newCharts' => 1, 'open' => 1, 'care' => 0])->and(($this->board)()['talk'])->toBeNull()->and(($this->board)()['days']['talks'])->toBe([true, false]);
});

it('makes a task of what was found, and only somebody else says that it is better', function (): void {
    ($this->go)();
    ($this->talk)(['points' => [['kind' => 'near', 'words' => 'Two patients with the same name']]]);
    $line = ($this->board)()['talk']['points'][0]['key'];
    $give = fn (array $more = [], string $by = PILOT_LEAD) => ($this->do)('tasks', ['step' => $line, 'title' => 'A sign at both beds', 'who' => $this->ids['Grace'], 'due' => '2027-10-06', 'key' => ($this->key)(), ...$more], $by);
    $give(['step' => 'a999'])->assertNotFound();
    $give([], PILOT_NURSE)->assertForbidden();
    $give()->assertSessionHas('message.kind', 'done');
    $give()->assertSessionHas('message.kind', 'stopped');
    expect(($this->board)()['missing'])->toContain('tasks');
    ($this->in)(fn () => app(TaskDesk::class)->done(QualityTask::query()->sole()->id, 'Both have a sign', false, $this->centre, StaffMember::query()->findOrFail($this->ids['Grace'])));
    expect(($this->board)()['talk']['points'][0]['task'])->toMatchArray(['state' => 'look', 'mayLook' => true])->and(($this->board)()['missing'])->toContain('tasks');
    ($this->do)('looks', ['step' => $line, 'fine' => true])->assertSessionHas('message.kind', 'done');
    expect(($this->board)()['missing'])->not->toContain('tasks');
});

it('lets only the two named leads sign, not too early, and a new chart makes a signature old', function (): void {
    ($this->go)();
    ($this->measure)(['pulse' => 87], '06:00');
    ($this->type)([($this->line)('pulse', '87', '06:00')]);
    $sign = fn (string $by, ?string $print = null) => ($this->do)('sign', ['print' => $print ?? ($this->board)()['print'], 'words' => 'I read every line, and it may go on'], $by);
    $sign(PILOT_DOCTOR)->assertSessionHas('message.kind', 'stopped');
    $this->travelTo(new DateTimeImmutable('2027-10-17 08:00', new DateTimeZone('Africa/Johannesburg')));
    expect(($this->board)()['missing'])->toBe([]);
    $sign(PILOT_NURSE)->assertSessionHas('message.kind', 'stopped');
    $sign(PILOT_DOCTOR, str_repeat('a', 64))->assertSessionHas('message.kind', 'stopped');
    ($this->do)('sign', ['print' => ($this->board)()['print'], 'words' => 'ok'], PILOT_DOCTOR)->assertSessionHasErrors('words');
    $sign(PILOT_DOCTOR)->assertSessionHas('message.kind', 'done');
    $sign(PILOT_DOCTOR)->assertSessionHas('message.kind', 'stopped');
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => PilotSign::create(['pilot_id' => $this->pilot, 'kind' => 'nurse', 'print' => 'x', 'charts' => 1, 'words' => 'For her', 'name' => 'Themba', 'made_by' => $this->ids['Themba']]))))->toThrow(QueryException::class);
    $sign(PILOT_LEAD)->assertSessionHas('message.kind', 'done');
    expect(array_column(($this->board)()['signs'], 'old', 'kind'))->toBe(['doctor' => false, 'nurse' => false]);
    ($this->type)([($this->line)('pulse', '60', '06:00')], ['day' => '2027-10-17'], PILOT_NURSE, $this->Sipho)->assertSessionHasNoErrors();
    expect(array_column(($this->board)()['signs'], 'old', 'kind'))->toBe(['doctor' => true, 'nurse' => true])->and(($this->board)()['missing'])->toBe(['open']);
    // Longer, but not for ever. And a stop ends it.
    ($this->do)('longer')->assertSessionHas('message.kind', 'done');
    expect(($this->board)()['pilot'])->toMatchArray(['to' => '2027-10-31', 'days' => 28]);
    ($this->do)('longer');
    ($this->do)('longer')->assertSessionHas('message.kind', 'done');
    ($this->do)('longer')->assertSessionHas('message.kind', 'stopped');
    ($this->do)('stop', ['words' => 'We wait for the new tablets'])->assertSessionHas('message.kind', 'done');
    ($this->talk)()->assertSessionHas('message.kind', 'stopped');
    ($this->plan)(['from' => '2027-10-18'])->assertSessionHasNoErrors();
});

it('prints a report without any patient, and another hospital finds nothing', function (): void {
    ($this->go)();
    ($this->talk)(['points' => [['kind' => 'good', 'words' => 'The next bed is one tap away']]]);
    ($this->type)([($this->line)('pulse', '87', '06:00')]);
    $paper = ($this->as)(PILOT_LEAD)->get("/centre/pilot/{$this->pilot}/paper")->assertOk()->viewData('page')['props']['paper'];
    expect(json_encode($paper))->not->toContain('Nomvula')->not->toContain('Dube')->toContain('The next bed is one tap away')->and($paper['counts'])->toMatchArray(['charts' => 1, 'lines' => 1, 'open' => 1]);
    $other = openCentre('Other', '0821970009', 'hospital');
    $them = fn () => at($this, '0821970009', $other);
    $chart = ($this->in)(fn () => PilotChart::query()->sole()->id);
    $them()->get("/centre/pilot/{$this->pilot}")->assertNotFound();
    $them()->get("/centre/pilot/charts/{$chart}")->assertNotFound();
    $them()->get("/centre/pilot/{$this->pilot}/paper")->assertNotFound();
});
