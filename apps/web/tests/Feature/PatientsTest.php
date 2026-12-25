<?php

declare(strict_types=1);

use App\Access\Ability;
use App\Activity\Activity;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Tenancy\CentreContext;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

function sipho(array $change = []): array
{
    return [...['first_name' => 'Sipho', 'last_name' => 'Khumalo', 'birth_date' => '1975-03-30', 'sex' => 'male', 'id_kind' => 'za', 'id_number' => '750330 5044 08 9', 'phone' => '082 555 0101', 'payer' => 'cash', 'seconds' => 41], ...$change];
}

function insideCentre(Centre $centre, Closure $work): mixed
{
    app()->forgetScopedInstances();

    return app(CentreContext::class)->run($centre->id, $work);
}

function worker(Centre $centre, string $phone, string $role): void
{
    insideCentre($centre, fn () => app(Team::class)->invite(Phone::from($phone), 'Busisiwe Nkosi', [$role], StaffMember::query()->firstOrFail()));
}

beforeEach(function (): void {
    $this->centre = openCentre('Sunrise', '0821111111');
});

it('lets reception register a patient, and locks what was typed', function (): void {
    worker($this->centre, '0823333333', 'receptionist');
    at($this, '0823333333', $this->centre)->post('/centre/patients', sipho())->assertSessionHas('message.kind', 'done');

    $row = insideCentre($this->centre, fn () => DB::table('patients')->sole());
    expect(json_encode($row))->not->toContain('Sipho')->not->toContain('Khumalo')->not->toContain('7503305044089')->not->toContain('825550101')->not->toContain('1975-03')
        ->and($row->file_number)->toBe(1)->and($row->seconds)->toBe(41);
    at($this, '0823333333', $this->centre)->get("/centre/patients/{$row->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('patient.name', 'Sipho Khumalo')->where('patient.idNumber', '7503305044089')->where('patient.phone', '+27825550101'));
});

it('says what is wrong in words', function (array $change, string $field, string $words): void {
    at($this, '0821111111', $this->centre)->post('/centre/patients', sipho($change))->assertSessionHasErrors([$field => $words]);
})->with([
    [['id_number' => '7503305044098'], 'id_number', 'This ID number has a typing mistake. Check all 13 numbers.'],
    [['birth_date' => '1975-03-29'], 'birth_date', 'The birth date does not fit the ID number. Check both.'],
    [['birth_date' => '2199-01-01'], 'birth_date', 'Check the birth date. It must exist and cannot be in the future.'],
    [['phone' => '12'], 'phone', 'Check the number. It has 10 digits, for example 082 123 4567.'],
    [['payer' => 'medical_aid', 'member' => '1'], 'scheme', 'Type the name of the medical aid.'],
    [['id_kind' => 'passport', 'id_number' => ''], 'id_number', 'Type the number, or choose "No ID now".'],
]);

it('never makes the same ID number twice, also not when asked to', function (): void {
    at($this, '0821111111', $this->centre)->post('/centre/patients', sipho());
    $id = insideCentre($this->centre, fn () => Patient::query()->sole()->id);
    at($this, '0821111111', $this->centre)->post('/centre/patients', sipho(['first_name' => 'Somebody', 'last_name' => 'Else', 'not_same' => [$id]]))->assertSessionHas('doubles.0.sure', true);
    expect(insideCentre($this->centre, fn () => Patient::query()->count()))->toBe(1);
});

it('warns when somebody looks the same, and goes on after a clear no', function (array $change, bool $warns): void {
    at($this, '0821111111', $this->centre)->post('/centre/patients', sipho());
    $id = insideCentre($this->centre, fn () => Patient::query()->sole()->id);
    $second = sipho(['id_kind' => 'none', 'id_number' => null, ...$change]);
    $answer = at($this, '0821111111', $this->centre)->post('/centre/patients', $second);

    if (! $warns) {
        $answer->assertSessionMissing('doubles');

        return;
    }

    $answer->assertSessionHas('doubles.0.id', $id);
    expect(insideCentre($this->centre, fn () => Patient::query()->count()))->toBe(1);
    at($this, '0821111111', $this->centre)->post('/centre/patients', [...$second, 'not_same' => [$id]])->assertSessionHas('message.kind', 'done');
    expect(insideCentre($this->centre, fn () => Activity::query()->where('action', 'patient.registered')->latest('id')->firstOrFail()->details['not_same']))->toBe('1');
})->with([
    'same person without ID' => [[], true],
    'typing mistake in the name' => [['first_name' => 'Siphoo', 'last_name' => 'Kumalo', 'phone' => null], true],
    'names in the wrong box' => [['first_name' => 'Khumalo', 'last_name' => 'Sipho', 'phone' => null], true],
    'second name added' => [['first_name' => 'Sipho David', 'phone' => null], true],
    'day and month the other way round' => [['first_name' => 'Sipho', 'birth_date' => '1975-03-31', 'phone' => null], true],
    'wife on the same phone' => [['first_name' => 'Lerato', 'birth_date' => '1978-08-14'], false],
    'other person, same birthday' => [['first_name' => 'Johan', 'last_name' => 'Botha', 'phone' => null], false],
]);

it('knows that two different ID numbers are two people', function (): void {
    at($this, '0821111111', $this->centre)->post('/centre/patients', sipho());
    at($this, '0821111111', $this->centre)->post('/centre/patients', sipho(['id_number' => '7503305045086']))->assertSessionMissing('doubles')->assertSessionHas('message.kind', 'done');
});

it('finds by the beginning of a name, phone, ID and file number', function (string $typed, int $found): void {
    at($this, '0821111111', $this->centre)->post('/centre/patients', sipho());
    at($this, '0821111111', $this->centre)->post('/centre/patients/find', ['find' => $typed])->assertRedirect('/centre/patients');
    $this->get('/centre/patients')->assertInertia(fn (AssertableInertia $p) => $p->has('patients', $found));
})->with([['khu', 1], ['Sipho Khumalo', 1], ['0825550101', 1], ['7503305044089', 1], ['1', 1], ['', 1], ['Botha', 0], ['?!', 0], ['Khumalo Botha', 0]]);

it('keeps patients of two centres apart, and does not hint at the other one', function (): void {
    $other = openCentre('Hillside', '0822222222');
    at($this, '0821111111', $this->centre)->post('/centre/patients', sipho());
    $id = insideCentre($this->centre, fn () => Patient::query()->sole()->id);

    at($this, '0822222222', $other)->get("/centre/patients/{$id}")->assertNotFound();
    at($this, '0822222222', $other)->put("/centre/patients/{$id}", sipho())->assertNotFound();
    at($this, '0822222222', $other)->post('/centre/patients', sipho())->assertSessionMissing('doubles')->assertSessionHas('message.kind', 'done');
    $marks = [insideCentre($this->centre, fn () => DB::table('patients')->value('id_mark')), insideCentre($other, fn () => DB::table('patients')->value('id_mark'))];
    expect($marks[0])->not->toBe($marks[1]);
});

it('does not tell the centre that a phone number has an account', function (): void {
    at($this, '0825550101')->post('/me/people', ['first_name' => 'Sipho', 'last_name' => 'Khumalo', 'birth_date' => '1975-03-30', 'relation' => 'self']);
    $answer = at($this, '0821111111', $this->centre)->post('/centre/patients', sipho());
    $answer->assertSessionMissing('doubles')->assertSessionHas('message.text', 'File number 1.');
});

it('writes down who opened a file, once per visit, and what was corrected without the old value', function (): void {
    at($this, '0821111111', $this->centre)->post('/centre/patients', sipho());
    $id = insideCentre($this->centre, fn () => Patient::query()->sole()->id);
    at($this, '0821111111', $this->centre)->get("/centre/patients/{$id}")->assertOk();
    at($this, '0821111111', $this->centre)->get("/centre/patients/{$id}")->assertOk();
    at($this, '0821111111', $this->centre)->put("/centre/patients/{$id}", sipho(['phone' => '0825550199', 'payer' => 'medical_aid', 'scheme' => 'Bonitas', 'member' => '77']))->assertSessionHas('message.kind', 'done');
    $lines = insideCentre($this->centre, fn () => Activity::query()->where('patient_id', $id)->oldest('id')->get()->map(fn (Activity $a): array => [$a->action, $a->details['what'] ?? null])->all());
    expect($lines)->toBe([['patient.registered', null], ['patient.opened', null], ['patient.corrected', 'phone number, payment']]);
});

it('lets each role do only its part', function (string $role, bool $see, bool $register): void {
    worker($this->centre, '0823333333', $role);
    at($this, '0823333333', $this->centre)->get('/centre/patients')->assertStatus($see ? 200 : 403);
    at($this, '0823333333', $this->centre)->post('/centre/patients', sipho())->assertStatus($register ? 302 : 403);
})->with([['receptionist', true, true], ['practice-manager', true, true], ['nurse', true, false], ['call-centre-agent', false, false], ['human-resources', false, false]]);

it('uses only roles that exist', function (): void {
    foreach (Ability::cases() as $ability) {
        $keys = array_filter(array_column(json_decode((string) file_get_contents(base_path('../../packages/domain/roles.json')), true), 'key'), fn (string $k): bool => $ability->allowed([$k]));
        expect($keys)->not->toBeEmpty();
    }
    $all = array_column(json_decode((string) file_get_contents(base_path('../../packages/domain/roles.json')), true), 'key');
    $named = array_merge(...array_values(array_filter((new ReflectionClass(Ability::class))->getConstants(), is_array(...))));
    expect(array_diff($named, $all))->toBe([]);
});
