<?php

declare(strict_types=1);

use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Account;
use App\Identity\Phone;
use App\Lab\LabBag;
use App\Lab\LabLine;
use App\Lab\LabSample;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

const LAB_OWNER = '0821301001';
const LAB_DOCTOR = '0821301002';
const LAB_TAKER = '0821301003';
const LAB_DESK = '0821301004';
const LAB_OTHER = '0821301005';
const LAB_TECH = '0821301006';
const LAB_ME = '0721301007';

beforeEach(function (): void {
    // A Monday.
    $this->travelTo(new DateTimeImmutable('2027-06-07 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Sunrise', LAB_OWNER, 'hospital');
    $this->turn = function (string $state = 'done'): void {
        Update::query()->updateOrCreate(['key' => 'laboratory'], ['state' => $state, 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        app()->forgetScopedInstances();
    };
    ($this->turn)();
    $this->in = function (Closure $work, ?Centre $c = null): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run(($c ?? $this->centre)->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->oldest()->firstOrFail();

        foreach ([[LAB_DOCTOR, 'doctor-and-solo-gp'], [LAB_TAKER, 'sample-collector'], [LAB_DESK, 'receptionist'], [LAB_TECH, 'lab-technologist']] as [$phone, $role]) {
            app(Team::class)->invite(Phone::from($phone), 'Person '.$role, [$role], $owner);
        }

        StaffMember::query()->where('status', 'invited')->update(['status' => 'active']);
        $new = fn (string $first, string $last, string $born): string => app(PatientBook::class)->register(new PatientDetails($first, $last, $born, 'female', 'none', null, null, 'cash', null), [], 1, $owner)->id;
        $this->lerato = $new('Lerato', 'Khumalo', '1980-04-15');
        $this->naledi = $new('Naledi', 'Zwane', '1991-09-02');
    });
    $this->as = fn (string $phone): object => at($this, $phone, $this->centre);
    $this->props = fn ($r): array => $r->assertOk()->viewData('page')['props'];
    $this->add = function (string $lab, bool $own, array $tests): array {
        ($this->as)(LAB_OWNER)->post('/centre/tests/setup/places', ['name' => $lab, 'own' => $own, 'phone' => '016 555 0140'])->assertSessionHas('message.kind', 'done');
        $props = ($this->props)(($this->as)(LAB_OWNER)->get('/centre/tests/setup'));
        $id = collect($props['labs'])->firstWhere('name', $lab)['id'];

        foreach ($tests as [$name, $tube, $keep, $hours]) {
            ($this->as)(LAB_OWNER)->post('/centre/tests/setup/tests', ['lab' => $id, 'name' => $name, 'tube' => $tube, 'keep' => $keep, 'hours' => $hours, 'prepare' => '', 'alone' => false, 'copied' => true])->assertSessionHas('message.kind', 'done');
        }

        return collect(($this->props)(($this->as)(LAB_OWNER)->get('/centre/tests/setup'))['tests'])->pluck('id', 'name')->all();
    };
    $this->tests = ($this->add)('Vaal Laboratory', false, [['Blood count', 'purple', 'room', 24], ['Clotting', 'blue', 'room', 4], ['Kidneys', 'gold', 'cold', 48], ['Fats', 'gold', 'cold', 72]]);
    $this->order = function (string $patient, array $names, array $more = []): object {
        return ($this->as)(LAB_DOCTOR)->post("/centre/tests/patients/{$patient}", ['key' => (string) Str::uuid(), 'tests' => array_map(fn (string $n): string => $this->tests[$n], $names), 'reason' => 'Tired', 'by' => 'patient', ...$more]);
    };
    // Locked words can be read inside the centre only.
    $this->plain = fn (LabSample $s): object => (object) [...$s->only(['id', 'state', 'tube', 'tests', 'hours', 'code', 'sticker', 'old_codes', 'taken_at', 'due_at', 'problem', 'replaces_id'])];
    $this->tubes = fn (string $patient): array => ($this->in)(fn (): array => LabSample::query()->where('patient_id', $patient)->orderBy('created_at')->orderBy('id')->get()->map($this->plain)->all());
    $this->check = fn (string $patient, string $born, ?array $ids = null, string $who = LAB_TAKER) => ($this->as)($who)->post("/centre/tests/take/{$patient}", ['born' => $born, 'name' => true, 'way' => 'said', 'samples' => $ids ?? array_map(fn (object $s): string => $s->id, ($this->tubes)($patient))]);
    /** Orders and takes one tube. */
    $this->taken = function (string $patient, string $born, string $test): object {
        ($this->order)($patient, [$test], ['sure' => true])->assertSessionHas('message.kind', 'done');
        $s = collect(($this->tubes)($patient))->firstWhere('state', 'wait');
        ($this->check)($patient, $born, [$s->id])->assertSessionHas('message.kind', 'done');
        ($this->as)(LAB_TAKER)->post("/centre/tests/samples/{$s->id}/taken", ['code' => ($this->fresh)($s)->code])->assertSessionHas('message.kind', 'done');

        return ($this->fresh)($s);
    };
    $this->fresh = fn (object $s): object => ($this->in)(fn (): object => ($this->plain)(LabSample::query()->findOrFail($s->id)));
    $this->pack = fn (array $ids, array $more = []) => ($this->as)(LAB_TAKER)->post('/centre/tests/bags', ['key' => (string) Str::uuid(), 'samples' => $ids, 'carrier' => 'Sipho', ...($more === [] || ! isset($more['hours']) ? ['expected' => '2027-06-07 12:00'] : []), ...$more]);
    $this->bag = fn (): object => ($this->in)(fn (): object => (object) LabBag::query()->latest('sent_at')->latest('id')->firstOrFail()->only(['id', 'code', 'here_at']));
});

it('is closed while the update is off, but a laboratory can still answer for a bag on the way', function (): void {
    $s = ($this->taken)($this->lerato, '1980-04-15', 'Blood count');
    ($this->pack)([$s->id]);
    $code = ($this->bag)()->code;
    Update::query()->where('key', 'laboratory')->delete();
    app()->forgetScopedInstances();
    ($this->as)(LAB_DOCTOR)->get('/centre/tests')->assertNotFound();
    ($this->order)($this->lerato, ['Kidneys'])->assertNotFound();
    $this->flushSession();
    $this->post('/lab/open', ['code' => $code])->assertRedirect('/lab');
    $this->post('/lab/answer', ['tube' => $s->id, 'to' => 'here', 'who' => 'Nomsa Dube'])->assertSessionHas('message.kind', 'done');
    expect(($this->fresh)($s)->state)->toBe('here');
});

it('puts tests that fit together into one tube, with the shortest time', function (): void {
    ($this->order)($this->lerato, ['Kidneys', 'Fats', 'Blood count'])->assertSessionHas('message.kind', 'done');
    $tubes = collect(($this->tubes)($this->lerato))->keyBy('tube');
    expect($tubes)->toHaveCount(2)->and($tubes['gold']->tests)->toBe(['Fats', 'Kidneys'])->and($tubes['gold']->hours)->toBe(48)->and($tubes['purple']->hours)->toBe(24)
        ->and($tubes['gold']->code)->toBeNull();
});

it('asks for a yes before a name goes to another company, and twice before the same test', function (): void {
    ($this->order)($this->lerato, ['Blood count'], ['by' => null])->assertSessionHasErrors('by');
    ($this->order)($this->lerato, ['Blood count'], ['by' => 'parent'])->assertSessionHasErrors('who');
    ($this->order)($this->lerato, ['Blood count'], ['key' => $key = (string) Str::uuid()])->assertSessionHas('message.kind', 'done');
    // The same tap again.
    ($this->order)($this->lerato, ['Blood count'], ['key' => $key]);
    expect(($this->tubes)($this->lerato))->toHaveCount(1);
    ($this->order)($this->lerato, ['Blood count', 'Kidneys'])->assertSessionHas('message.kind', 'stopped')->assertSessionHas('doubts', ['Blood count was ordered on 7 Jun already.']);
    expect(($this->tubes)($this->lerato))->toHaveCount(1);
    ($this->order)($this->lerato, ['Blood count'], ['sure' => true])->assertSessionHas('message.kind', 'done');
    $own = ($this->add)('Our own', true, [['Strip', 'urine', 'room', 2]]);
    ($this->as)(LAB_DOCTOR)->post("/centre/tests/patients/{$this->naledi}", ['key' => (string) Str::uuid(), 'tests' => [$own['Strip']], 'reason' => 'Pain'])->assertSessionHas('message.kind', 'done');
});

it('makes no label before the birth date fits, and never shows it before', function (): void {
    ($this->order)($this->lerato, ['Blood count']);
    $page = ($this->as)(LAB_TAKER)->get("/centre/tests/take/{$this->lerato}")->assertOk()->assertDontSee('1980-04-15');
    expect($page->viewData('page')['props']['page'])->toMatchArray(['open' => [], 'born' => null]);
    ($this->as)(LAB_TAKER)->get("/centre/tests/take/{$this->lerato}/labels")->assertRedirect("/centre/tests/take/{$this->lerato}");
    ($this->check)($this->lerato, '1980-04-16')->assertSessionHas('message.kind', 'stopped');
    [$s] = ($this->tubes)($this->lerato);
    expect($s->state)->toBe('wait')->and($s->code)->toBeNull();
    // The wrong try stays in the list.
    expect(($this->in)(fn (): array => LabLine::query()->where('sample_id', $s->id)->pluck('words')->all()))->toContain('The birth date did not fit. No label was made');
    ($this->as)(LAB_TAKER)->post("/centre/tests/take/{$this->lerato}", ['born' => '1980-04-15', 'samples' => [$s->id]])->assertSessionHasErrors('name');
    ($this->check)($this->lerato, '1980-04-15')->assertSessionHas('message.kind', 'done');
    expect(($this->fresh)($s)->code)->toMatch('/^[2-9A-Z]{10}$/');
    $label = ($this->props)(($this->as)(LAB_TAKER)->get("/centre/tests/take/{$this->lerato}/labels"))['page'];
    expect($label['open'])->toHaveCount(1)->and($label['born'])->toBe('1980-04-15');
});

it('lets nobody hold the labels of two patients', function (): void {
    ($this->order)($this->lerato, ['Blood count']);
    ($this->order)($this->naledi, ['Blood count']);
    ($this->check)($this->lerato, '1980-04-15');
    ($this->check)($this->naledi, '1991-09-02')->assertSessionHas('message.kind', 'stopped');
    expect(($this->tubes)($this->naledi)[0]->state)->toBe('wait');
    // A colleague cannot take over in the middle either.
    ($this->check)($this->lerato, '1980-04-15', null, LAB_DOCTOR)->assertSessionHas('message.kind', 'stopped');
    [$s] = ($this->tubes)($this->lerato);
    ($this->as)(LAB_DOCTOR)->post("/centre/tests/samples/{$s->id}/taken", ['code' => $s->code])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(LAB_TAKER)->post("/centre/tests/take/{$this->lerato}/back")->assertSessionHas('message.kind', 'done');
    expect(($this->fresh)($s)->old_codes)->toBe([$s->code])->and(($this->fresh)($s)->code)->toBeNull();
    ($this->check)($this->naledi, '1991-09-02')->assertSessionHas('message.kind', 'done');
});

it('believes a label for half an hour only', function (): void {
    ($this->order)($this->lerato, ['Blood count']);
    ($this->check)($this->lerato, '1980-04-15');
    [$s] = ($this->tubes)($this->lerato);
    $this->travel(31)->minutes();
    ($this->as)(LAB_TAKER)->post("/centre/tests/samples/{$s->id}/taken", ['code' => $s->code])->assertSessionHas('message.kind', 'stopped');
    expect(($this->fresh)($s)->state)->toBe('label');
    ($this->check)($this->lerato, '1980-04-15', null, LAB_DOCTOR)->assertSessionHas('message.kind', 'done');
    expect(($this->fresh)($s)->code)->not->toBe($s->code);
});

it('reads the label on the tube, and says what is wrong with another one', function (): void {
    ($this->order)($this->lerato, ['Blood count', 'Kidneys']);
    ($this->check)($this->lerato, '1980-04-15');
    [$a, $b] = ($this->tubes)($this->lerato);
    $say = fn (object $s, string $code, array $more = []) => ($this->as)(LAB_TAKER)->post("/centre/tests/samples/{$s->id}/taken", ['code' => $code, ...$more]);
    $say($a, $b->code)->assertSessionHasErrors(['code' => 'This label belongs to another tube of this patient. Look at the colour.']);
    $say($a, 'ZZZZ')->assertSessionHasErrors('code');
    ($this->as)(LAB_TAKER)->post("/centre/tests/samples/{$a->id}/label")->assertRedirect();
    $say($a, $a->code)->assertSessionHasErrors(['code' => 'This is an old label. Take it off, and stick the new one on.']);
    $new = ($this->fresh)($a)->code;
    // The last four signs are enough, and twice is once.
    $say($a, strtolower(substr($new, -4)))->assertSessionHas('message.kind', 'done');
    $say($a, $new)->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn (): int => LabLine::query()->where('sample_id', $a->id)->get()->filter(fn (LabLine $l): bool => str_starts_with($l->words, 'Taken'))->count()))->toBe(1);
    expect(($this->fresh)($a)->due_at->diffInHours(($this->fresh)($a)->taken_at, true))->toEqual(24);
    // The sticker of the laboratory in place of our label. No number is on two tubes.
    $say($b, $new, ['sticker' => true])->assertSessionHasErrors('code');
    $say($b, 'gp-0011 2233', ['sticker' => true])->assertSessionHas('message.kind', 'done');
    expect(($this->fresh)($b))->code->toBe('GP00112233')->sticker->toBeTrue();
    ($this->as)(LAB_TAKER)->post('/centre/tests/find', ['code' => 'GP00112233'])->assertRedirect("/centre/tests/samples/{$b->id}");
    ($this->as)(LAB_TAKER)->post('/centre/tests/find', ['code' => $a->code])->assertSessionHasErrors(['code' => 'This is an old label. It does not count any more.']);
});

it('stops at the label of another patient', function (): void {
    $s = ($this->taken)($this->naledi, '1991-09-02', 'Blood count');
    ($this->order)($this->lerato, ['Blood count']);
    ($this->check)($this->lerato, '1980-04-15');
    [$mine] = ($this->tubes)($this->lerato);
    ($this->as)(LAB_TAKER)->post("/centre/tests/samples/{$mine->id}/taken", ['code' => $s->code])->assertSessionHasErrors(['code' => 'Stop. This label belongs to another patient. Take it off.']);
});

it('packs one bag for one laboratory, kept in one way, and in time', function (): void {
    $a = ($this->taken)($this->lerato, '1980-04-15', 'Blood count');
    $cold = ($this->taken)($this->lerato, '1980-04-15', 'Kidneys');
    $short = ($this->taken)($this->naledi, '1991-09-02', 'Clotting');
    ($this->pack)([$a->id, $cold->id])->assertSessionHas('message.kind', 'stopped');
    ($this->pack)([$a->id, $short->id], ['expected' => '2027-06-07 15:00'])->assertSessionHasErrors('expected');
    ($this->pack)([$a->id], ['expected' => '2027-06-07 09:00'])->assertSessionHasErrors('expected');
    $key = (string) Str::uuid();
    ($this->pack)([$a->id, $short->id], ['key' => $key])->assertSessionHas('message.kind', 'done');
    ($this->pack)([$a->id, $short->id], ['key' => $key])->assertSessionHas('message.kind', 'done');
    ($this->pack)([$a->id])->assertSessionHas('message.kind', 'stopped');
    expect(($this->in)(fn (): int => LabBag::query()->count()))->toBe(1);
    $this->travel(3)->hours();
    $board = ($this->props)(($this->as)(LAB_DOCTOR)->get('/centre/tests'))['board'];
    expect($board['numbers'])->toMatchArray(['wait' => 0, 'moving' => 3, 'late' => 2, 'problems' => 0])->and($board['bags'][0])->toMatchArray(['tubes' => 2, 'left' => 2, 'late' => true]);
    // The paper carries what the laboratory needs, the picture opens the door.
    $paper = ($this->props)(($this->as)(LAB_TAKER)->get('/centre/tests/bags/'.($this->bag)()->id.'/paper'));
    expect($paper['paper']['samples'][0])->toHaveKeys(['reason', 'born', 'tests'])->and($paper['picture'])->toContain('<svg');
    $this->travel(3)->hours();
    // The cold one has time. The bag it never got into is no reason to be late.
    ($this->pack)([$cold->id], ['expected' => '2027-06-07 18:00'])->assertSessionHas('message.kind', 'done');
});

it('counts the hours of a phone itself, whatever its clock says', function (): void {
    $s = ($this->taken)($this->lerato, '1980-04-15', 'Blood count');
    ($this->pack)([$s->id], ['hours' => 2])->assertSessionHas('message.kind', 'done');
    expect(($this->in)(fn (): string => LabBag::query()->sole()->expected_at->utc()->format('H:i')))->toBe('10:00');
});

it('lets an outside laboratory answer with the code, and shows it no more than the tubes', function (): void {
    $a = ($this->taken)($this->lerato, '1980-04-15', 'Blood count');
    $b = ($this->taken)($this->naledi, '1991-09-02', 'Blood count');
    ($this->pack)([$a->id, $b->id]);
    $bag = ($this->bag)();
    $other = ($this->taken)($this->naledi, '1991-09-02', 'Kidneys');
    $this->flushSession();
    $this->post('/lab/open', ['code' => 'AAAAAAAAAA'])->assertSessionHas('message.kind', 'stopped');
    $this->get("/lab/{$bag->code}")->assertRedirect('/lab');
    $this->get('/lab')->assertInertia(fn ($p) => $p->component('Lab')->where('open', null)->where('code', $bag->code));
    $this->post('/lab/open', ['code' => strtolower($bag->code)])->assertRedirect('/lab');
    $page = $this->get('/lab')->assertOk()->assertHeader('X-Robots-Tag', 'noindex')->assertDontSee('Tired')->assertDontSee('Blood count');
    expect($page->viewData('page')['props']['open']['bag']['tubes'])->toHaveCount(2);
    $this->post('/lab/all', ['counted' => 3, 'who' => 'Nomsa Dube'])->assertSessionHasErrors('counted');
    $this->post('/lab/answer', ['tube' => $a->id, 'to' => 'refused', 'who' => 'Nomsa Dube'])->assertSessionHasErrors('refusal');
    $this->post('/lab/answer', ['tube' => $a->id, 'to' => 'refused', 'refusal' => 'clot', 'who' => ''])->assertSessionHasErrors('who');
    $this->post('/lab/answer', ['tube' => $other->id, 'to' => 'here', 'who' => 'Nomsa Dube'])->assertNotFound();
    $this->post('/lab/answer', ['tube' => $a->id, 'to' => 'refused', 'refusal' => 'clot', 'who' => 'Nomsa Dube'])->assertSessionHas('message.kind', 'done');
    $this->post('/lab/all', ['counted' => 1, 'who' => 'Nomsa Dube'])->assertSessionHas('message.kind', 'done');
    expect(($this->fresh)($b)->state)->toBe('here')->and(($this->bag)()->here_at)->not->toBeNull()
        ->and(($this->in)(fn (): string => LabLine::query()->where('sample_id', $a->id)->latest('id')->firstOrFail()->actor))->toBe('Vaal Laboratory: Nomsa Dube');
    $this->travel(31)->minutes();
    $this->get('/lab')->assertInertia(fn ($p) => $p->where('open', null));
    $this->travel(15)->days();
    $this->post('/lab/open', ['code' => $bag->code])->assertSessionHas('message.kind', 'stopped');
});

it('takes a refused sample again once, and keeps both', function (): void {
    $s = ($this->taken)($this->lerato, '1980-04-15', 'Blood count');
    ($this->pack)([$s->id]);
    // They called. Without a name nobody can ask back.
    ($this->as)(LAB_TAKER)->post("/centre/tests/samples/{$s->id}/answer", ['to' => 'refused', 'refusal' => 'little'])->assertSessionHasErrors('words');
    ($this->as)(LAB_TAKER)->post("/centre/tests/samples/{$s->id}/answer", ['to' => 'refused', 'refusal' => 'little', 'words' => 'Told by Nomsa'])->assertSessionHas('message.kind', 'done');
    expect(($this->props)(($this->as)(LAB_DOCTOR)->get('/centre'))['lab'])->toBe(1);
    ($this->as)(LAB_TAKER)->post("/centre/tests/samples/{$s->id}/again")->assertSessionHas('message.kind', 'done');
    ($this->as)(LAB_TAKER)->post("/centre/tests/samples/{$s->id}/again")->assertSessionHas('message.kind', 'stopped');
    $all = ($this->tubes)($this->lerato);
    expect($all)->toHaveCount(2)->and($all[1])->state->toBe('wait')->replaces_id->toBe($s->id)->tests->toBe(['Blood count'])
        ->and(($this->props)(($this->as)(LAB_DOCTOR)->get('/centre'))['lab'])->toBe(0);
    // Four days later nobody has taken it.
    $this->travel(4)->days();
    expect(($this->props)(($this->as)(LAB_DOCTOR)->get('/centre'))['lab'])->toBe(1);
    ($this->as)(LAB_DOCTOR)->post("/centre/tests/samples/{$all[1]->id}/off", ['why' => 'She feels well'])->assertSessionHas('message.kind', 'done');
    expect(($this->props)(($this->as)(LAB_DOCTOR)->get('/centre'))['lab'])->toBe(0);
});

it('finds a lost tube again, but not after a new one was taken', function (): void {
    $s = ($this->taken)($this->lerato, '1980-04-15', 'Blood count');
    ($this->pack)([$s->id]);
    $say = fn (string $to) => ($this->as)(LAB_TAKER)->post("/centre/tests/samples/{$s->id}/answer", ['to' => $to, 'words' => 'Told by Nomsa']);
    $say('lost')->assertSessionHas('message.kind', 'done');
    $say('here')->assertSessionHas('message.kind', 'done');
    expect(($this->fresh)($s))->state->toBe('here')->problem->toBeNull();
    $t = ($this->taken)($this->naledi, '1991-09-02', 'Blood count');
    ($this->pack)([$t->id]);
    ($this->as)(LAB_TAKER)->post("/centre/tests/samples/{$t->id}/answer", ['to' => 'lost', 'words' => 'Told by Nomsa']);
    ($this->as)(LAB_TAKER)->post("/centre/tests/samples/{$t->id}/again");
    ($this->as)(LAB_TAKER)->post("/centre/tests/samples/{$t->id}/answer", ['to' => 'here', 'words' => 'Told by Nomsa'])->assertSessionHas('message.kind', 'stopped');
});

it('gives each role only what it needs', function (): void {
    $own = ($this->add)('Our own', true, [['Strip', 'urine', 'room', 2]]);
    ($this->as)(LAB_DOCTOR)->post("/centre/tests/patients/{$this->lerato}", ['key' => (string) Str::uuid(), 'tests' => [$own['Strip']], 'reason' => 'Pain']);
    [$s] = ($this->tubes)($this->lerato);
    // Reception sees nothing of it. The owner without a care role keeps the list and sees no patient.
    ($this->as)(LAB_DESK)->get('/centre/tests')->assertForbidden();
    ($this->as)(LAB_DESK)->get("/centre/tests/samples/{$s->id}")->assertForbidden();
    expect(($this->props)(($this->as)(LAB_DESK)->get('/centre'))['lab'])->toBeNull();
    ($this->as)(LAB_OWNER)->get('/centre/tests')->assertRedirect('/centre/tests/setup');
    ($this->as)(LAB_OWNER)->get("/centre/tests/patients/{$this->lerato}")->assertForbidden();
    // A collector takes, but orders nothing and opens no file.
    ($this->as)(LAB_TAKER)->get('/centre/tests')->assertOk();
    ($this->as)(LAB_TAKER)->get("/centre/tests/patients/{$this->lerato}")->assertForbidden();
    ($this->as)(LAB_TAKER)->get("/centre/patients/{$this->lerato}")->assertForbidden();
    ($this->as)(LAB_TAKER)->post("/centre/tests/patients/{$this->lerato}", ['key' => (string) Str::uuid(), 'tests' => [$own['Strip']], 'reason' => 'Pain'])->assertForbidden();
    ($this->as)(LAB_TAKER)->post('/centre/tests/setup/places', ['name' => 'X', 'own' => true])->assertForbidden();
    ($this->check)($this->lerato, '1980-04-15');
    ($this->as)(LAB_TAKER)->post("/centre/tests/samples/{$s->id}/taken", ['code' => ($this->fresh)($s)->code]);
    // The own laboratory needs no bag.
    ($this->as)(LAB_TECH)->post("/centre/tests/samples/{$s->id}/answer", ['to' => 'here'])->assertSessionHas('message.kind', 'done');
    // Another centre does not even know that it exists.
    $far = openCentre('Far away', LAB_OTHER);
    ($this->in)(fn () => StaffMember::query()->update(['roles' => ['centre-owner', 'doctor-and-solo-gp']]), $far);
    at($this, LAB_OTHER, $far)->get("/centre/tests/samples/{$s->id}")->assertNotFound();
});

it('locks the tests, and lets nobody change a line', function (): void {
    ($this->order)($this->lerato, ['Blood count']);
    [$s] = ($this->tubes)($this->lerato);
    expect(($this->in)(fn (): string => (string) DB::table('lab_samples')->where('id', $s->id)->value('tests')))->not->toContain('Blood');
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => DB::table('lab_lines')->where('sample_id', $s->id)->update(['words' => 'x']))))->toThrow(QueryException::class);
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => DB::table('lab_samples')->where('id', $s->id)->delete())))->toThrow(QueryException::class);
});

it('shows the patient the way, only when the care team put it into the app', function (): void {
    $account = Account::forPhone(Phone::from(LAB_ME));
    $person = $account->people()->create(['first_name' => 'Lerato', 'last_name' => 'Khumalo', 'birth_date' => '1980-04-15', 'relation' => 'self']);
    ($this->in)(fn () => CareLink::create(['person_id' => $person->id, 'for_centre_id' => $this->centre->id, 'patient_id' => $this->lerato, 'checked_at' => now(), 'sees_all' => true]));
    ($this->order)($this->lerato, ['Blood count'], ['in_app' => true]);
    ($this->order)($this->lerato, ['Kidneys']);
    $mine = ($this->props)(at($this, LAB_ME)->get('/me/treatment'))['mine']['tests'];
    expect($mine)->toHaveCount(1)->and($mine[0]['tests'])->toBe([['names' => ['Blood count'], 'state' => 'wait', 'lab' => 'Vaal Laboratory']]);
});

it('makes a filled centre to try', function (): void {
    config(['platform.demo' => true]);
    $this->artisan('demo:centre', ['phone' => '0821301099', 'name' => 'Lab demo', '--tests' => ''])->assertSuccessful();
    $centre = Centre::query()->where('name', 'Lab demo')->sole();
    app()->forgetScopedInstances();
    $board = ($this->props)(at($this, '0821301099', $centre)->get('/centre/tests'))['board'];
    expect($board['numbers'])->toMatchArray(['wait' => 3, 'late' => 1, 'problems' => 1])->and(array_sum($board['months']['b']))->toBeGreaterThan(3);
});
