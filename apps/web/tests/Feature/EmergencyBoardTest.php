<?php

declare(strict_types=1);

use App\Centres\StaffMember;
use App\Centres\Team;
use App\EmergencyBoard\ArrivalBay;
use App\EmergencyBoard\ArrivalSort;
use App\FirstHour\Arrival;
use App\FirstHour\HourForm;
use App\Identity\Phone;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

const EB_OWNER = '0821990001';
const EB_NURSE = '0821990002';
const EB_DOCTOR = '0821990003';
const EB_SECOND = '0821990004';
const EB_LAB = '0821990005';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-20 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', EB_OWNER, 'hospital');
    $this->turn = fn (string $key) => Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    ($this->turn)('first-hour');
    ($this->turn)('emergency-board');
    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[EB_NURSE, 'Grace', 'emergency-nurse-and-doctor'], [EB_DOCTOR, 'Dr Botha', 'ward-doctor'], [EB_SECOND, 'Dr Naidoo', 'doctor-and-solo-gp'], [EB_LAB, 'Lab', 'lab-technologist']] as [$phone, $name, $role]) {
            app(Team::class)->invite(Phone::from($phone), $name, [$role], $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
    });
    $this->key = fn (): string => (string) str()->uuid();
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/emergency-board');
    $this->post2 = fn (string $path, array $data = [], string $by = EB_NURSE): TestResponse => ($this->as)($by)->post("/centre/emergency-board{$path}", $data);
    $this->lines = [['colour' => 'black', 'name' => 'Alpha', 'help' => 'first', 'minutes' => 0, 'again' => null], ['colour' => 'green', 'name' => 'Beta', 'help' => '', 'minutes' => 20, 'again' => 10], ['colour' => 'red', 'name' => 'Gamma', 'help' => '', 'minutes' => null, 'again' => null]];
    $this->signed = function (?array $lines = null): string {
        ($this->post2)('/setup', ['lines' => $lines ?? $this->lines], EB_DOCTOR)->assertSessionHasNoErrors()->assertSessionHas('message.kind', 'done');
        $id = ($this->in)(fn (): string => HourForm::query()->where('kind', 'sort')->whereNull('signed_at')->whereNull('off_at')->sole()->id);
        ($this->post2)("/setup/{$id}/sign", ['read' => true], EB_SECOND)->assertSessionHas('message.kind', 'done');

        return $id;
    };
    $this->come = function (string $name = '', string $sex = 'male'): string {
        ($this->as)(EB_NURSE)->post('/centre/first-hour', ['name' => $name, 'age' => '', 'sex' => $sex, 'what' => 'Fell in the street', 'way' => 'foot', 'ago' => 0, 'key' => ($this->key)()])->assertSessionHasNoErrors();

        return ($this->in)(fn (): string => Arrival::query()->orderByDesc('number')->firstOrFail()->id);
    };
    $this->sort = fn (string $id, string $form, string $line, string $words = '') => ($this->post2)("/{$id}/sort", ['form' => $form, 'line' => $line, 'words' => $words, 'key' => ($this->key)()]);
    $this->board = fn (string $path = '', string $by = EB_NURSE): array => ($this->as)($by)->get("/centre/emergency-board{$path}")->assertOk()->viewData('page')['props']['board'];
    $this->row = fn (string $id): array => collect(($this->board)()['rows'])->firstWhere('id', $id);
    $this->bay = function (string $name = 'Bay 1', bool $many = false): string {
        ($this->post2)('/bays', ['name' => $name, 'many' => $many], EB_DOCTOR)->assertSessionHasNoErrors();

        return ($this->in)(fn (): string => ArrivalBay::query()->where('name', $name)->whereNull('off_at')->sole()->id);
    };
});

it('is not there when it is off, and only for the emergency department', function (): void {
    ($this->as)(EB_NURSE)->get('/centre/emergency-board')->assertOk();
    ($this->as)(EB_LAB)->get('/centre/emergency-board')->assertForbidden();
    // A nurse may write the colours, and never sign them.
    ($this->post2)('/setup', ['lines' => $this->lines])->assertSessionHas('message.kind', 'done');
    $form = ($this->in)(fn (): string => HourForm::query()->sole()->id);
    ($this->post2)("/setup/{$form}/sign", ['read' => true])->assertForbidden();
    ($this->post2)('/setup', ['lines' => $this->lines], EB_LAB)->assertForbidden();
    Update::query()->where('key', 'emergency-board')->delete();
    ($this->as)(EB_NURSE)->get('/centre/emergency-board')->assertNotFound();
    // The first hour goes on without it.
    expect(($this->as)(EB_NURSE)->get('/centre/first-hour')->assertOk()->viewData('page')['props']['board']['board'])->toBeFalse();
    ($this->come)();
});

describe('the colours', function (): void {
    it('come only from the hospital, and count only after a second doctor has signed', function (): void {
        expect(($this->board)()['form'])->toBeNull();
        ($this->post2)('/setup', ['lines' => $this->lines], EB_DOCTOR);
        $id = ($this->in)(fn (): string => HourForm::query()->where('kind', 'sort')->sole()->id);
        expect(($this->board)()['form'])->toBeNull();
        ($this->post2)("/setup/{$id}/sign", ['read' => true], EB_DOCTOR)->assertSessionHas('message.kind', 'stopped');
        ($this->post2)("/setup/{$id}/sign", ['read' => false], EB_SECOND)->assertSessionHasErrors('read');
        ($this->post2)("/setup/{$id}/sign", ['read' => true], EB_SECOND);
        // The order is the one that was written, not one that we think of.
        expect(array_column(($this->board)()['form']['lines'], 'name'))->toBe(['Alpha', 'Beta', 'Gamma']);
        // They do not stand among the sets.
        expect(($this->as)(EB_DOCTOR)->get('/centre/first-hour/forms')->viewData('page')['props']['page']['forms'])->toBe([]);
    });

    it('takes each colour and each name once, and no dose', function (): void {
        ($this->post2)('/setup', ['lines' => [$this->lines[0]]], EB_DOCTOR)->assertSessionHasErrors('lines');
        ($this->post2)('/setup', ['lines' => [$this->lines[0], [...$this->lines[1], 'colour' => 'black']]], EB_DOCTOR)->assertSessionHasErrors('lines.1.colour');
        ($this->post2)('/setup', ['lines' => [$this->lines[0], [...$this->lines[1], 'name' => 'alpha']]], EB_DOCTOR)->assertSessionHasErrors('lines.1.name');
        ($this->post2)('/setup', ['lines' => [$this->lines[0], [...$this->lines[1], 'help' => 'give 5 mg at once']]], EB_DOCTOR);
        expect(($this->in)(fn (): int => HourForm::query()->count()))->toBe(0);
    });

    it('counts the first one from the door, and a new one from the moment it was given', function (): void {
        $form = ($this->signed)();
        $id = ($this->come)();
        expect(($this->row)($id)['colour'])->toBeNull();
        $this->travel(5)->minutes();
        ($this->sort)($id, $form, '2')->assertSessionHas('message.kind', 'done');
        expect(($this->row)($id)['colour'])->toMatchArray(['name' => 'Beta', 'colour' => 'green', 'place' => 1, 'see' => 15, 'again' => 10, 'by' => 'Grace']);
        $this->travel(12)->minutes();
        expect(($this->row)($id)['colour'])->toMatchArray(['see' => 3, 'again' => -2]);
        // The same colour again: only looking again begins anew. The wait for a doctor does not.
        ($this->sort)($id, $form, '2');
        expect(($this->row)($id)['colour'])->toMatchArray(['see' => 3, 'again' => 10]);
        ($this->sort)($id, $form, '1');
        expect(($this->row)($id)['colour'])->toMatchArray(['name' => 'Alpha', 'see' => 0, 'again' => null]);
    });

    it('wants words when somebody has to wait longer', function (): void {
        $form = ($this->signed)();
        $id = ($this->come)();
        ($this->sort)($id, $form, '1');
        ($this->sort)($id, $form, '2')->assertSessionHasErrors('words');
        ($this->sort)($id, $form, '2', 'Talks, no pain any more')->assertSessionHasNoErrors();
        ($this->sort)($id, $form, '9')->assertSessionHasErrors('line');
        expect(($this->row)($id)['colour']['words'])->toBe('Talks, no pain any more')->and(($this->in)(fn (): int => ArrivalSort::query()->count()))->toBe(2);
    });

    it('gives a colour once for two taps, and none by an order that has changed', function (): void {
        $form = ($this->signed)();
        $id = ($this->come)();
        $key = ($this->key)();
        foreach ([1, 2] as $_) {
            ($this->post2)("/{$id}/sort", ['form' => $form, 'line' => '2', 'words' => '', 'key' => $key]);
        }
        expect(($this->in)(fn (): int => ArrivalSort::query()->count()))->toBe(1);
        ($this->signed)(array_reverse($this->lines));
        ($this->sort)($id, $form, '1')->assertSessionHas('message.kind', 'stopped');
        // The old colour stays readable, and the board says that somebody has to look again.
        expect(($this->row)($id)['colour'])->toMatchArray(['name' => 'Beta', 'old' => true]);
    });

    it('stops waiting when a doctor is there', function (): void {
        $form = ($this->signed)();
        $id = ($this->come)();
        ($this->sort)($id, $form, '2');
        ($this->post2)("/{$id}/doctor", ['name' => '', 'key' => ($this->key)()])->assertSessionHasErrors('name');
        $this->travel(8)->minutes();
        ($this->post2)("/{$id}/doctor", ['name' => 'Dr Botha', 'key' => ($this->key)()])->assertSessionHas('message.kind', 'done');
        expect(($this->row)($id))->toMatchArray(['doctor' => ['name' => 'Dr Botha', 'at' => '2027-09-20 10:08']])->and(($this->row)($id)['colour'])->toMatchArray(['see' => null, 'again' => null]);
        ($this->as)(EB_NURSE)->post("/centre/first-hour/{$id}/off", ['why' => 'home', 'words' => '', 'sure' => true]);
        expect(($this->board)()['past'])->toMatchArray(['sorted' => 0, 'doctor' => 8])->and(($this->board)()['past']['colours'])->toBe([['name' => 'Beta', 'colour' => 'green', 'many' => 1, 'timed' => 1, 'inTime' => 1, 'middle' => 8]]);
        ($this->sort)($id, $form, '1')->assertSessionHas('message.kind', 'stopped');
    });
});

describe('the bays', function (): void {
    it('take one patient each, and a room takes several', function (): void {
        [$one, $two, $bay, $room] = [($this->come)('Anna'), ($this->come)('Ben'), ($this->bay)(), ($this->bay)('Where people wait', true)];
        ($this->post2)("/{$one}/place", ['bay' => $bay])->assertSessionHas('message.kind', 'done');
        ($this->post2)("/{$two}/place", ['bay' => $bay])->assertSessionHas('message.kind', 'stopped');
        // Also when two phones are faster than the program.
        expect(fn () => ($this->in)(fn () => DB::transaction(fn () => Arrival::query()->whereKey($two)->update(['bay_id' => $bay, 'bay_alone' => true]))))->toThrow(QueryException::class);
        ($this->post2)("/{$one}/place", ['bay' => $room]);
        ($this->post2)("/{$two}/place", ['bay' => $room]);
        expect(($this->row)($one)['bay'])->toBe($room)->and(($this->row)($two)['bay'])->toBe($room);
    });

    it('are not ready until somebody says so, also after a patient has left', function (): void {
        [$id, $bay] = [($this->come)('Anna'), ($this->bay)()];
        $state = fn (): ?int => ($this->board)()['bays'][0]['dirty'];
        ($this->post2)("/{$id}/place", ['bay' => $bay]);
        expect($state())->toBeNull();
        ($this->post2)("/bays/{$bay}/ready")->assertSessionHas('message.kind', 'stopped');
        ($this->as)(EB_NURSE)->post("/centre/first-hour/{$id}/off", ['why' => 'home', 'words' => '', 'sure' => true]);
        $this->travel(4)->minutes();
        expect($state())->toBe(4);
        // It stops nobody: an emergency does not wait for a broom.
        $next = ($this->come)('Ben');
        ($this->post2)("/{$next}/place", ['bay' => $bay])->assertSessionHas('message.kind', 'done');
        ($this->post2)("/{$next}/place", ['bay' => null]);
        $this->travel(1)->minutes();
        ($this->post2)("/bays/{$bay}/ready")->assertSessionHas('message.kind', 'done');
        expect($state())->toBeNull();
    });

    it('cannot be taken away while somebody is there, and have one name each', function (): void {
        [$id, $bay] = [($this->come)('Anna'), ($this->bay)()];
        ($this->post2)('/bays', ['name' => 'bay 1', 'many' => false], EB_DOCTOR)->assertSessionHasErrors('name');
        ($this->post2)("/{$id}/place", ['bay' => $bay]);
        ($this->post2)("/bays/{$bay}/off", [], EB_DOCTOR)->assertSessionHas('message.kind', 'stopped');
        ($this->post2)("/{$id}/place", ['bay' => null]);
        ($this->post2)("/bays/{$bay}/off", [], EB_DOCTOR)->assertSessionHas('message.kind', 'done');
        ($this->post2)("/{$id}/place", ['bay' => $bay])->assertSessionHas('message.kind', 'stopped');
    });
});

it('keeps somebody without a name apart, and says when the name was found', function (): void {
    $id = ($this->come)();
    expect(($this->row)($id))->toMatchArray(['unknown' => true, 'name' => 'Unknown man or boy', 'found' => null]);
    expect(($this->as)(EB_NURSE)->get("/centre/emergency-board/{$id}/band")->assertOk()->viewData('page')['props']['band'])->toMatchArray(['number' => 1, 'unknown' => true])->not->toHaveKey('what');
    $this->travel(20)->minutes();
    ($this->as)(EB_NURSE)->post("/centre/first-hour/{$id}/who", ['name' => 'Thabo Radebe', 'age' => '63', 'sex' => 'male']);
    expect(($this->row)($id))->toMatchArray(['unknown' => false, 'name' => 'Thabo Radebe', 'found' => '2027-09-20 10:20', 'number' => 1]);
});

it('says on the board that somebody must not get something, and takes it away with the mistake', function (): void {
    $id = ($this->come)();
    ($this->as)(EB_NURSE)->post("/centre/first-hour/{$id}/must-not", ['words' => 'Penicillin', 'from' => 'told', 'key' => $key = ($this->key)()]);
    expect(($this->row)($id)['mustNot'])->toBeTrue();
    ($this->as)(EB_NURSE)->post("/centre/first-hour/{$id}/must-not/{$key}", ['why' => 'Somebody else']);
    expect(($this->row)($id)['mustNot'])->toBeFalse();
});

it('sends no name and no reason to the screen on the wall', function (): void {
    $form = ($this->signed)();
    $id = ($this->come)('Anna Fourie');
    ($this->sort)($id, $form, '2', 'Holds her arm');
    ($this->post2)("/{$id}/doctor", ['name' => 'Dr Botha', 'key' => ($this->key)()]);
    $words = json_encode(($this->board)('/wall'));
    expect($words)->toContain('Beta')->not->toContain('Anna')->not->toContain('Fell in the street')->not->toContain('Holds her arm')->not->toContain('Botha')->not->toContain('Grace');
});

it('shows nothing of another hospital', function (): void {
    $form = ($this->signed)();
    $id = ($this->come)('Anna');
    $other = openCentre('Far away', '0821990099', 'hospital');
    app(CentreContext::class)->run($other->id, function (): void {
        app(Team::class)->invite(Phone::from('0821990098'), 'Other', ['emergency-nurse-and-doctor'], StaffMember::query()->sole());
        StaffMember::query()->update(['status' => 'active']);
    });
    $there = fn () => at($this, '0821990098', $other)->from('/centre');
    expect($there()->get('/centre/emergency-board')->assertOk()->viewData('page')['props']['board'])->toMatchArray(['rows' => [], 'form' => null, 'bays' => []]);
    $there()->get("/centre/emergency-board/{$id}/band")->assertNotFound();
    $there()->post("/centre/emergency-board/{$id}/sort", ['form' => $form, 'line' => '1', 'words' => '', 'key' => ($this->key)()])->assertNotFound();
});

it('never lets a colour that was given be changed', function (): void {
    $form = ($this->signed)();
    ($this->sort)(($this->come)(), $form, '1');
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => ArrivalSort::query()->update(['line' => '2']))))->toThrow(QueryException::class);
});
