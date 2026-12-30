<?php

declare(strict_types=1);

use App\Booking\CareLink;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Account;
use App\Identity\Phone;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Sleep\SleepLine;
use App\Sleep\SleepRule;
use App\Tenancy\CentreContext;
use App\Theatre\TheatreCase;
use App\Updates\Update;
use App\Wards\Stay;
use App\Wards\Ward;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const SLP_OWNER = '0821990001';
const SLP_SURGEON = '0821990002';
const SLP_SLEEP = '0821990003';
const SLP_NURSE = '0821990004';
const SLP_WARD = '0821990005';
const SLP_DESK = '0821990006';
const SLP_PATIENT = '0821990007';

beforeEach(function (): void {
    // Thursday at ten.
    $this->travelTo(new DateTimeImmutable('2027-09-09 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', SLP_OWNER, 'hospital');

    foreach (['wards', 'stay-ahead', 'theatre', 'monitors', 'sleep'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    $this->key = fn (): string => (string) str()->uuid();
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[SLP_SURGEON, 'Dr Moloi', 'surgeon'], [SLP_SLEEP, 'Dr Pillay', 'anaesthetist'], [SLP_NURSE, 'Zodwa', 'theatre-nurse'], [SLP_WARD, 'Lindiwe', 'ward-nurse'], [SLP_DESK, 'Sam', 'receptionist']] as [$phone, $name, $role]) {
            app(Team::class)->invite(Phone::from($phone), $name, [$role], $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        $ward = Ward::create(['name' => 'Ward A'])->id;
        $this->patient = app(PatientBook::class)->register(new PatientDetails('Nomvula', 'Sibiya', '1983-02-25', 'female', 'none', null, (string) Phone::from(SLP_PATIENT), 'cash', null, 'yes'), [], 40, $owner)->id;
        $this->stay = Stay::create(['number' => 7, 'patient_id' => $this->patient, 'why' => 'x', 'state' => 'in', 'ward_id' => $ward, 'asked_by' => $owner->id, 'asked_at' => now()->subDay(), 'in_at' => now()->subDay(), 'key' => ($this->key)()])->id;
    });
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/sleep');
    $surgeon = ($this->in)(fn (): string => StaffMember::query()->get()->firstOrFail('name', 'Dr Moloi')->id);
    $this->plan = ['what' => 'Knee', 'side' => 'left', 'at' => '2027-09-09 09:00', 'surgeon' => $surgeon];
    ($this->as)(SLP_SURGEON)->post('/centre/theatre', ['from' => 'stay', 'who' => $this->stay, 'waits' => true, ...$this->plan, 'key' => ($this->key)()])->assertSessionHasNoErrors();
    $this->case = ($this->in)(fn (): string => TheatreCase::query()->sole()->id);
    $this->do = fn (string $step, array $said = [], string $by = SLP_SLEEP) => ($this->as)($by)->post("/centre/sleep/{$this->case}/{$step}", ['key' => ($this->key)(), ...$said]);
    $this->file = fn (string $by = SLP_SLEEP): array => ($this->as)($by)->get("/centre/sleep/{$this->case}")->assertOk()->viewData('page')['props']['file'];
    $this->board = fn (string $by = SLP_SLEEP): array => ($this->as)($by)->get('/centre/sleep')->assertOk()->viewData('page')['props']['board'];
    $this->wake = ['kind' => 'wake', 'name' => 'Ours', 'source' => 'Our own', 'enough' => 4, 'times' => 1, 'again' => 15, 'parts' => [['words' => 'Awake', 'least' => 1, 'options' => [['words' => 'No', 'points' => 0], ['words' => 'Yes', 'points' => 3]]], ['words' => 'Pain', 'least' => null, 'options' => [['words' => 'Much', 'points' => 1], ['words' => 'Little', 'points' => 4]]]]];
    $this->rule = function (array $body): string {
        ($this->as)(SLP_SLEEP)->post('/centre/sleep/rules', $body)->assertSessionHasNoErrors();
        $id = ($this->in)(fn (): string => SleepRule::query()->whereNull('signed_at')->whereNull('off_at')->sole()->id);
        ($this->as)(SLP_SURGEON)->post("/centre/sleep/rules/{$id}/sign", ['read' => true])->assertSessionHas('message.kind', 'done');

        return $id;
    };
    $this->rules = function (): void {
        $this->ask = ($this->rule)(['kind' => 'look', 'questions' => [['words' => 'Problems before?', 'look' => 'yes'], ['words' => 'Climbs stairs?', 'look' => 'no']]]);
        $this->score = ($this->rule)($this->wake);
    };
    $this->look = fn (array $more = [], string $by = SLP_SLEEP) => ($this->do)('look', ['version' => 1, 'rule' => $this->ask ?? null, 'answers' => ['q1' => 'no', 'q2' => 'yes'], 'notes' => [], 'found' => '', 'plan' => 'Sleep', 'told' => 'What happens', 'go' => true, ...$more], $by);
    $this->take = fn (int $awake, int $pain, string $by = SLP_NURSE) => ($this->do)('score', ['rule' => $this->score, 'picked' => ['p1' => $awake, 'p2' => $pain], 'words' => ''], $by);
    $this->sleeps = function (): void {
        ($this->rules)();
        ($this->look)()->assertSessionHas('message.kind', 'done');
        ($this->do)('begin', ['how' => 'Full sleep', 'at' => '2027-09-09 08:00'])->assertSessionHas('message.kind', 'done');
    };
    $this->recovers = function (): void {
        ($this->sleeps)();
        ($this->do)('end', ['at' => '2027-09-09 09:30'])->assertSessionHas('message.kind', 'done');
        ($this->do)('came', ['words' => 'Calm', 'taker' => 'Zodwa', 'at' => '2027-09-09 09:40'])->assertSessionHas('message.kind', 'done');
    };
    $this->leave = fn (array $more = []) => ($this->do)('left', ['to' => 'ward', 'taker' => 'Lindiwe', 'words' => 'Look each hour', ...$more], SLP_NURSE);
    $this->without = fn (array $more = []) => ($this->do)('without', ['to' => 'close', 'taker' => 'Dr X', 'why' => 'Bleeds again, back to the surgeon', 'second' => 'Dr Moloi', ...$more], SLP_NURSE);
});

it('is gone when it is off, and each role does its own part', function (): void {
    foreach ([SLP_NURSE, SLP_WARD, SLP_SURGEON] as $phone) {
        ($this->file)($phone);
    }

    ($this->as)(SLP_DESK)->get('/centre/sleep')->assertForbidden();
    ($this->look)([], SLP_NURSE)->assertForbidden();
    ($this->do)('begin', ['how' => 'x'], SLP_SURGEON)->assertForbidden();
    ($this->do)('given', ['what' => 'x'], SLP_WARD)->assertForbidden();
    ($this->do)('sign', [], SLP_NURSE)->assertForbidden();
    ($this->as)(SLP_WARD)->post('/centre/sleep/rules', $this->wake)->assertForbidden();

    foreach (['sleep', 'theatre'] as $key) {
        Update::query()->whereKey($key)->delete();
        app()->forgetScopedInstances();
        ($this->as)(SLP_SLEEP)->get('/centre/sleep')->assertNotFound();
        ($this->as)(SLP_SLEEP)->get("/centre/sleep/{$this->case}")->assertNotFound();
        Update::query()->create(['key' => $key, 'state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }
});

describe('the rules of the hospital', function (): void {
    it('count only when another doctor has signed them', function (): void {
        $f = ($this->file)();
        expect($f['questions'])->toBeNull()->and($f['score'])->toBeNull();
        ($this->as)(SLP_SLEEP)->post('/centre/sleep/rules', $this->wake);
        $id = ($this->in)(fn (): string => SleepRule::query()->sole()->id);
        ($this->as)(SLP_SLEEP)->post("/centre/sleep/rules/{$id}/sign", ['read' => true])->assertSessionHas('message.kind', 'stopped');
        ($this->as)(SLP_SURGEON)->post("/centre/sleep/rules/{$id}/sign", ['read' => false])->assertSessionHasErrors('read');
        expect(($this->file)()['score'])->toBeNull();
        ($this->as)(SLP_SURGEON)->post("/centre/sleep/rules/{$id}/sign", ['read' => true])->assertSessionHas('message.kind', 'done');
        expect(($this->file)()['score'])->toMatchArray(['name' => 'Ours', 'enough' => 4])->and(fn () => ($this->in)(fn () => DB::table('sleep_rules')->update(['body' => '{}'])))->toThrow(QueryException::class);
    });

    it('cannot keep everybody in recovery for ever', function (): void {
        ($this->as)(SLP_SLEEP)->post('/centre/sleep/rules', [...$this->wake, 'enough' => 8])->assertSessionHasErrors('enough');
        $bad = $this->wake;
        $bad['parts'][0]['least'] = 4;
        ($this->as)(SLP_SLEEP)->post('/centre/sleep/rules', $bad)->assertSessionHasErrors('parts.0.least');
        ($this->as)(SLP_SLEEP)->post('/centre/sleep/rules', [...$this->wake, 'parts' => [['words' => 'A', 'options' => [['words' => 'x', 'points' => 1]]]]])->assertSessionHasErrors('parts.0.options');
    });
});

describe('the look before', function (): void {
    it('wants an answer to each question, and words where the hospital wants them', function (): void {
        ($this->rules)();
        ($this->look)(['answers' => ['q1' => 'yes']])->assertSessionHasErrors(['answers.q2', 'notes.q1']);
        ($this->look)(['answers' => [], 'plan' => ''])->assertSessionHasErrors(['plan', 'answers.q1', 'answers.q2']);
        ($this->look)(['answers' => ['q1' => 'unknown', 'q2' => 'yes']])->assertSessionHasErrors('notes.q1');
        ($this->look)(['go' => false, 'why' => ''])->assertSessionHasErrors('why');
        ($this->look)(['answers' => ['q1' => 'yes', 'q2' => 'yes'], 'notes' => ['q1' => 'Was sick for a day']])->assertSessionHas('message.kind', 'done');
        $f = ($this->file)();
        expect($f['look'])->toBe('go')->and($f['last']['answers'][0])->toBe(['words' => 'Problems before?', 'answer' => 'yes', 'note' => 'Was sick for a day', 'look' => true])->and($f['last']['staff'])->toBe('Dr Pillay');
    });

    it('stops a beginning without it, and an emergency goes on with a reason', function (): void {
        ($this->do)('begin', ['how' => 'Full sleep'])->assertSessionHas('message.kind', 'stopped');
        ($this->look)(['go' => false, 'why' => 'Blood first']);
        ($this->do)('begin', ['how' => 'Full sleep'])->assertSessionHas('message.kind', 'stopped');
        ($this->do)('unseen', ['why' => ''])->assertSessionHasErrors('why');
        ($this->do)('unseen', ['why' => 'Bleeds'])->assertSessionHas('message.kind', 'done');
        ($this->do)('begin', ['how' => 'Full sleep'])->assertSessionHas('message.kind', 'done');
        expect(($this->file)()['phase'])->toBe('asleep');
    });

    it('does not count for another operation', function (): void {
        ($this->look)()->assertSessionHas('message.kind', 'done');
        ($this->as)(SLP_SURGEON)->post("/centre/theatre/{$this->case}", [...$this->plan, 'side' => 'right', 'key' => ($this->key)()])->assertSessionHas('message.kind', 'done');
        expect(($this->file)()['look'])->toBe('old');
        ($this->do)('begin', ['how' => 'Full sleep'])->assertSessionHas('message.kind', 'stopped');
        ($this->look)()->assertSessionHas('message.kind', 'stopped');
        ($this->look)(['version' => 2])->assertSessionHas('message.kind', 'done');
        ($this->do)('begin', ['how' => 'Full sleep'])->assertSessionHas('message.kind', 'done');
    });
});

describe('the record', function (): void {
    it('stands in the order in which it happened, and nothing is lost', function (): void {
        ($this->sleeps)();
        ($this->do)('given', ['what' => 'Something', 'amount' => '1 unit', 'way' => 'vein', 'at' => '2027-09-09 08:30']);
        ($this->do)('note', ['words' => 'Turned', 'at' => '2027-09-09 08:10'], SLP_NURSE);
        ($this->do)('given', ['what' => 'Something', 'amount' => '', 'way' => 'eye'])->assertSessionHasErrors(['amount', 'way']);
        ($this->do)('note', ['words' => 'Later', 'at' => '2027-09-09 11:00'])->assertSessionHasErrors('at');
        ($this->do)('note', ['words' => 'Long ago', 'at' => '2027-09-01 11:00'])->assertSessionHasErrors('at');
        $steps = ($this->file)()['steps'];
        expect(array_column($steps, 'kind'))->toBe(['begin', 'note', 'given', 'look'])->and($steps[2])->toMatchArray(['words' => 'Something, 1 unit, into a vein', 'at' => '2027-09-09 08:30', 'written' => '2027-09-09 10:00']);
        ($this->do)('undo', ['line' => $steps[2]['id'], 'why' => 'Wrong person']);
        ($this->do)('undo', ['line' => $steps[2]['id'], 'why' => 'Again'])->assertSessionHas('message.kind', 'stopped');
        ($this->do)('undo', ['line' => $steps[0]['id'], 'why' => 'Not this'])->assertNotFound();
        expect(($this->file)()['steps'][2]['undone'])->toBe(['why' => 'Wrong person', 'by' => 'Dr Pillay'])
            ->and((string) ($this->in)(fn () => DB::table('sleep_lines')->where('kind', 'given')->value('body')))->not->toContain('Something')
            ->and(fn () => ($this->in)(fn () => DB::table('sleep_lines')->update(['kind' => 'note'])))->toThrow(QueryException::class)->and(fn () => ($this->in)(fn () => DB::table('sleep_lines')->delete()))->toThrow(QueryException::class);
    });

    it('counts once when tapped twice', function (): void {
        ($this->sleeps)();
        $key = ($this->key)();
        ($this->do)('note', ['words' => 'Turned', 'key' => $key]);
        ($this->do)('note', ['words' => 'Turned', 'key' => $key])->assertSessionHas('message.kind', 'done');
        expect(($this->in)(fn (): int => SleepLine::query()->where('kind', 'note')->count()))->toBe(1);
    });

    it('is signed after recovery, and only added to after that', function (): void {
        ($this->recovers)();
        ($this->do)('sign', ['read' => true])->assertSessionHas('message.kind', 'stopped');
        ($this->take)(1, 1);
        ($this->leave)();
        ($this->do)('sign', ['read' => false])->assertSessionHasErrors('read');
        ($this->do)('sign', ['read' => true])->assertSessionHas('message.kind', 'done');
        ($this->do)('note', ['words' => 'Too late'])->assertSessionHas('message.kind', 'stopped');
        ($this->do)('add', ['words' => 'Was sick once'])->assertSessionHas('message.kind', 'done');
        expect(($this->board)()['rows'])->toBe([])->and(array_sum(($this->board)()['chart']['with']))->toBe(1);
    });
});

describe('recovery', function (): void {
    it('lets nobody leave without the score', function (): void {
        ($this->recovers)();
        expect(($this->file)())->toMatchArray(['phase' => 'recovery', 'due' => '2027-09-09 09:40', 'late' => true])->and(($this->board)()['rows'][0]['late'])->toBeTrue();
        ($this->leave)()->assertSessionHas('message.kind', 'stopped');
        ($this->do)('score', ['rule' => $this->score, 'picked' => ['p1' => 1]], SLP_NURSE)->assertSessionHasErrors('picked.p2');
        // Enough points together, and too few in one line.
        ($this->take)(0, 1);
        expect(($this->file)()['scores'][0])->toMatchArray(['total' => 4, 'enough' => false, 'low' => ['Awake']]);
        ($this->leave)()->assertSessionHas('message.kind', 'stopped');
        ($this->take)(1, 0);
        expect(($this->file)())->toMatchArray(['stops' => null, 'due' => '2027-09-09 10:15', 'late' => false]);
        // Sixteen minutes later nobody knows any more.
        $this->travel(16)->minutes();
        ($this->leave)()->assertSessionHas('message.kind', 'stopped');
        ($this->take)(1, 1);
        ($this->leave)()->assertSessionHas('message.kind', 'done');
        expect(($this->file)())->toMatchArray(['phase' => 'left'])->and(($this->file)()['left'])->toMatchArray(['kind' => 'left', 'to' => 'ward', 'taker' => 'Lindiwe']);
    });

    it('wants as many in a row as the hospital says', function (): void {
        $this->wake['times'] = 2;
        ($this->recovers)();
        ($this->take)(1, 1);
        ($this->take)(0, 0);
        ($this->take)(1, 1);
        ($this->leave)()->assertSessionHas('message.kind', 'stopped');
        ($this->take)(1, 1);
        ($this->leave)()->assertSessionHas('message.kind', 'done');
    });

    it('locks nobody in, and somebody else looks at it', function (): void {
        ($this->sleeps)();
        ($this->without)(['why' => 'short', 'second' => ''])->assertSessionHasErrors(['why', 'second']);
        ($this->without)()->assertSessionHas('message.kind', 'done');
        expect(($this->board)()['rows'][0])->toMatchArray(['phase' => 'left', 'unlooked' => true])->and(($this->file)()['can']['seen'])->toBeTrue();
        ($this->do)('seen', ['words' => 'Right'], SLP_NURSE)->assertForbidden();
        ($this->do)('seen', ['words' => 'Right to go'])->assertSessionHas('message.kind', 'done');
        ($this->do)('seen', ['words' => 'Again'])->assertSessionHas('message.kind', 'stopped');
        expect(($this->board)()['rows'][0]['unlooked'])->toBeFalse()->and(array_sum(($this->board)()['chart']['without']))->toBe(1);
    });

    it('does not let the writer look at the own reason', function (): void {
        ($this->sleeps)();
        ($this->do)('without', ['to' => 'close', 'taker' => 'Dr X', 'why' => 'Bleeds again, back at once', 'second' => 'Dr Moloi']);
        ($this->do)('seen', ['words' => 'Fine'])->assertSessionHas('message.kind', 'stopped');
    });

    it('works without a signed score only with a reason', function (): void {
        ($this->look)(['rule' => null]);
        ($this->do)('begin', ['how' => 'Full sleep']);
        ($this->do)('came', ['words' => 'Calm', 'taker' => 'Zodwa']);
        expect(($this->file)()['stops'])->toContain('not signed a recovery score');
        ($this->leave)()->assertSessionHas('message.kind', 'stopped');
        ($this->without)(['why' => 'The score stands on our paper'])->assertSessionHas('message.kind', 'done');
    });

    it('holds the end of a stay until somebody has written it, and never after a death', function (): void {
        ($this->recovers)();
        $end = fn (string $way) => ($this->as)(SLP_WARD)->post("/centre/stays/{$this->stay}/end", ['way' => $way, 'words' => 'It is so']);
        $state = fn (): string => ($this->in)(fn (): string => Stay::query()->whereKey($this->stay)->value('state'));
        $end('home')->assertSessionHas('message.kind', 'stopped');
        expect($state())->toBe('in');
        $end('died');
        expect($state())->toBe('gone');
    });
});

it('gives the patient a copy of every step', function (): void {
    ($this->sleeps)();
    ($this->in)(function (): void {
        $person = Account::forPhone(Phone::from(SLP_PATIENT))->people()->firstOrCreate(['relation' => 'self'], ['first_name' => 'Nomvula', 'last_name' => 'Sibiya', 'birth_date' => '1983-02-25']);
        CareLink::create(['person_id' => $person->id, 'for_centre_id' => $this->centre->id, 'patient_id' => $this->patient, 'checked_at' => now(), 'sees_all' => true]);
    });
    at($this, SLP_PATIENT)->withSession(['signed_in_at' => now()->getTimestamp()])->get('/me/privacy/my-data.json')->assertOk()->assertSee('Full sleep');
});
