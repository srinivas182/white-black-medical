<?php

declare(strict_types=1);

use App\Activity\Activity;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Connections\Catalogue;
use App\Connections\CentreConnection;
use App\Connections\OutsideAddress;
use App\Connections\SendFailed;
use App\Connections\Services\CdsHooks;
use App\Connections\Services\CloudSignatures;
use App\Connections\Services\TestSignatures;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Patients\Patient;
use App\Refusal;
use App\Safety\WorkPaper;
use App\Scripts\Prescription;
use App\Scripts\ScriptRules;
use App\Scripts\Seal;
use App\Tenancy\CentreContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

const PRESCRIBER = '0821111121';
const TAKER = '0834444421';
const SCRIPT_NURSE = '0823333321';
const PILL = ['name' => 'Exampril', 'strength' => '10 mg', 'form' => 'tablet', 'quantity' => '28', 'how' => '1 in the morning', 'schedule' => '3', 'repeats' => '2'];
const SHOP = ['pharmacy' => 'Corner Pharmacy, Soweto', 'pharmacist' => 'Palesa Mokoena', 'registration' => 'P 12345'];

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-01-05 12:00', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('demo:centre', ['phone' => PRESCRIBER, 'name' => 'Sun Practice', '--call' => TAKER]);
    $this->centre = Centre::query()->sole();
    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    $this->patient = ($this->in)(fn (): Patient => Patient::query()->orderByDesc('file_number')->firstOrFail());
    $this->doctor = fn (string $phone = PRESCRIBER) => at($this, $phone, $this->centre);
    $this->base = "/centre/patients/{$this->patient->id}/scripts";
    ($this->in)(fn () => DB::table('bill_settings')->updateOrInsert(['centre_id' => $this->centre->id], ['address' => '12 Vilakazi Street, Soweto', 'created_at' => now(), 'updated_at' => now()]));
    $this->register = fn (array $change = []) => ($this->doctor)()->putJson('/centre/scripts/me', ['qualification' => 'MBChB', 'registration' => 'MP 0123456', 'practice' => '0123456', 'credential' => 'doctor-1', ...$change]);
    $this->connect = fn (string $kind, string $word = 'yes') => ($this->in)(fn () => CentreConnection::create(['kind' => $kind, 'service' => 'test', 'keys' => ['word' => $word], 'test_ok' => true, 'tested_at' => now()]));
    $this->sign = fn (array $change = []) => ($this->doctor)()->postJson($this->base, ['items' => [PILL], 'allergies' => 'Asked, none known', 'takes' => '', 'address' => '7 Mandela Road, Soweto', 'way' => 'paper', 'reasons' => [], 'key' => (string) str()->uuid(), ...$change]);
    $this->script = fn (): Prescription => ($this->in)(fn (): Prescription => Prescription::query()->with('given')->latest('number')->firstOrFail());
    $this->code = fn (): string => ($this->in)(fn (): string => Prescription::query()->latest('number')->firstOrFail()->code);
    // A pharmacist has an own browser and is nobody here.
    $this->pharmacy = function (?string $code = null, string $born = '1991-04-17') {
        app('auth')->forgetGuards();
        app()->forgetScopedInstances();
        $this->flushSession();

        return $this->from('/rx')->post('/rx/open', ['code' => $code ?? ($this->code)(), 'born' => $born]);
    };
    $this->give = fn (array $change = []) => $this->from('/rx')->post('/rx/give', [...SHOP, 'item' => 0, 'amount' => 28, 'note' => '', 'key' => (string) str()->uuid(), 'real' => true, ...$change]);
    $this->open = fn (): ?array => $this->get('/rx')->viewData('page')['props']['open'];
});

it('needs the registration of the doctor first, and one that has not ended', function (): void {
    ($this->sign)()->assertStatus(409)->assertJsonPath('message.text', 'First fill in your registration number.');
    ($this->register)(['registration' => 'none'])->assertJsonValidationErrors('registration');
    ($this->register)()->assertOk();
    ($this->in)(fn () => WorkPaper::create(['staff_member_id' => StaffMember::query()->get()->firstWhere('name', 'Dr Naledi Mokoena')->id, 'kind' => 'hpcsa', 'number' => 'MP 0123456', 'ends_on' => '2027-01-04']));
    ($this->sign)()->assertStatus(409)->assertJsonPath('message.text', fn (string $t): bool => str_contains($t, 'ended on 4 January 2027'));
    ($this->in)(fn () => WorkPaper::query()->update(['ends_on' => '2028-03-31']));
    ($this->sign)()->assertOk()->assertJsonPath('message.title', 'Ready to print');
});

it('puts everything on it that the law asks for, and locks it', function (): void {
    ($this->register)();
    ($this->sign)(['items' => [PILL, [...PILL, 'name' => 'Demozol', 'schedule' => '6', 'quantity' => '21', 'repeats' => '0']]])->assertOk();
    $script = ($this->script)();
    $file = ($this->doctor)()->get("/centre/scripts/{$script->id}")->assertOk()->viewData('page')['props']['file'];
    expect($file['prescriber'])->toMatchArray(['name' => 'Dr Naledi Mokoena', 'qualification' => 'MBChB', 'registration' => 'MP 0123456', 'practice' => '0123456', 'address' => '12 Vilakazi Street, Soweto'])
        ->and($file['patient'])->toMatchArray(['name' => 'Zanele Dube', 'age' => '35 years', 'sex' => 'female', 'address' => '7 Mandela Road, Soweto'])
        ->and($file['day'])->toBe('2027-01-05')->and($file['present'])->toBe('2027-02-04')->and($file['items'][0])->toMatchArray(['form' => 'Tablet', 'quantity' => 28, 'unit' => 'tablets', 'times' => 3, 'left' => 84, 'words' => null, 'until' => '2027-07-07'])
        ->and($file['items'][1])->toMatchArray(['words' => 'twenty-one', 'times' => 1, 'until' => '2027-02-04']);
    $code = ($this->code)();
    $row = json_encode(($this->in)(fn () => DB::table('prescriptions')->first())).json_encode(DB::table('script_codes')->get());
    expect($row)->not->toContain('Exampril')->not->toContain($code)->not->toContain('Zanele');
    // The log tells that, not what.
    expect(json_encode(($this->in)(fn () => Activity::query()->where('action', 'like', 'script.%')->get()->toArray())))->toContain('script.signed')->not->toContain('Exampril')->not->toContain($code);
});

it('refuses what the law does not allow, and what is not complete', function (array $change, string $field): void {
    ($this->register)();
    ($this->sign)(isset($change['item']) ? ['items' => [[...PILL, ...$change['item']]]] : $change)->assertJsonValidationErrors($field);
})->with([
    'no repeat of Schedule 6' => [['item' => ['schedule' => '6', 'repeats' => '1']], 'items.0.repeats'], 'too many repeats' => [['item' => ['repeats' => '6']], 'items.0.repeats'],
    'no strength' => [['item' => ['strength' => '']], 'items.0.strength'], 'no schedule' => [['item' => ['schedule' => '']], 'items.0.schedule'], 'no quantity' => [['item' => ['quantity' => '0']], 'items.0.quantity'],
    'no word about allergies' => [['allergies' => ''], 'allergies'], 'no address' => [['address' => ''], 'address'], 'no medicine' => [['items' => []], 'items'], 'no PIN' => [['way' => 'service'], 'pin'],
]);

it('never changes a signed one, also not in the database, and counts two taps once', function (): void {
    ($this->register)();
    $key = (string) str()->uuid();
    ($this->sign)(['key' => $key])->assertOk();
    ($this->sign)(['key' => $key])->assertOk();
    expect(($this->in)(fn (): int => Prescription::query()->count()))->toBe(1);
    ($this->in)(fn () => DB::table('prescriptions')->update(['document' => 'x']));
})->throws(QueryException::class);

it('warns by comparing words, and wants a reason of the doctor', function (): void {
    ($this->register)();
    $asked = ['items' => [['name' => 'Exampril']], 'allergies' => 'Exampril, nuts', 'takes' => 'exampril 5 mg in the morning'];
    $found = ($this->doctor)()->postJson("{$this->base}/check", $asked)->assertOk()->assertJsonPath('checker', null)->json('warnings');
    expect(array_column($found, 'kind'))->toBe(['allergy', 'double'])->and($found[0]['words'])->toContain('exampril');
    $left = ($this->sign)([...$asked, 'items' => [PILL]])->assertOk()->assertJsonPath('signed', null)->assertJsonPath('message.kind', 'stopped')->json('warnings');
    ($this->sign)([...$asked, 'items' => [PILL], 'reasons' => [$left[0]['id'] => 'Only a stomach ache in 2010']])->assertJsonPath('signed', null);
    expect(($this->in)(fn (): int => Prescription::query()->count()))->toBe(0);
    ($this->sign)([...$asked, 'items' => [PILL], 'reasons' => [$left[0]['id'] => 'Only a stomach ache in 2010', $left[1]['id'] => 'Stops the old one']])->assertJsonPath('signed', fn (?string $id): bool => $id !== null);
    // The pharmacist reads why.
    ($this->pharmacy)();
    expect(($this->open)()['file']['reasons'][0]['because'])->toBe('Only a stomach ache in 2010');
    // Words that stand on every box say nothing.
    ($this->doctor)()->postJson("{$this->base}/check", ['items' => [['name' => 'Demozol tablets']], 'allergies' => 'None known, tablets are fine', 'takes' => ''])->assertJsonPath('warnings', []);
});

it('asks the connected service, and says it loud when there is no answer', function (): void {
    ($this->register)();
    ($this->connect)('medicines');
    $clash = ['items' => [['name' => 'Exampril'], ['name' => 'Samplofen']], 'allergies' => 'None', 'takes' => ''];
    ($this->doctor)()->postJson("{$this->base}/check", $clash)->assertJsonPath('warnings.0.kind', 'clash')->assertJsonPath('warnings.0.from', 'Test service')->assertJsonPath('checker', 'Test service');
    ($this->in)(fn () => CentreConnection::query()->where('kind', 'medicines')->update(['test_ok' => false]));
    ($this->doctor)()->postJson("{$this->base}/check", $clash)->assertJsonPath('warnings', [])->assertJsonPath('checker', null);
    $this->mock(OutsideAddress::class)->shouldReceive('check')->andThrow(new SendFailed('The service did not answer.'));
    ($this->in)(function (): void {
        $c = CentreConnection::query()->where('kind', 'medicines')->sole();
        $c->update(['service' => 'cds', 'keys' => ['url' => 'https://cds.example.org', 'service' => 'x', 'token' => 't'], 'test_ok' => true]);
    });
    ($this->doctor)()->postJson("{$this->base}/check", $clash)->assertJsonPath('warnings.0.kind', 'silent')->assertJsonPath('warnings.0.stops', true);
});

it('signs with the PIN of the doctor, checks the signature itself and tells the patient', function (): void {
    ($this->register)();
    ($this->sign)(['way' => 'service', 'pin' => '1234'])->assertStatus(409);
    ($this->connect)('sign');
    ($this->sign)(['way' => 'service', 'pin' => '0000'])->assertStatus(409)->assertJsonPath('message.text', fn (string $t): bool => str_contains($t, 'Nothing is signed'));
    expect(($this->in)(fn (): int => Prescription::query()->count()))->toBe(0);
    ($this->sign)(['way' => 'service', 'pin' => '1234'])->assertOk()->assertJsonPath('message.title', 'Signed');
    ($this->in)(function (): void {
        $script = Prescription::query()->sole();
        expect($script->signed)->toBe('practice')->and(Seal::look($script->document, $script->seal))->toMatchArray(['by' => 'Practice signature', 'fits' => true])
            // One other number is enough to see it.
            ->and(Seal::look(str_replace('"quantity":28', '"quantity":280', $script->document), $script->seal)['fits'])->toBeFalse()
            ->and(CentreMessage::query()->where('template', 'script_ready')->count())->toBe(1);
        expect(json_encode(DB::table('prescriptions')->get()).json_encode(Activity::query()->get()))->not->toContain('1234"');
    });
});

it('opens for a pharmacy only with code and birth date, and shows no more than needed', function (): void {
    ($this->register)();
    ($this->sign)();
    $code = ($this->code)();
    $this->get("/rx/{$code}")->assertRedirect('/rx');
    ($this->pharmacy)('AAAAA-BBBBB')->assertSessionHas('message.kind', 'stopped');
    ($this->pharmacy)($code, '1991-04-18')->assertSessionHas('message.kind', 'stopped');
    expect(($this->open)())->toBeNull();
    ($this->pharmacy)(strtolower(substr($code, 0, 5).'-'.substr($code, 5)))->assertSessionMissing('message');
    $page = ($this->open)();
    expect($page['file'])->toMatchArray(['state' => 'open', 'signed' => 'paper'])->not->toHaveKeys(['id', 'number'])->and(json_encode($page))->not->toContain($this->patient->id);
    // Closed again after half an hour.
    $this->travel(31)->minutes();
    expect(($this->open)())->toBeNull();
    ($this->give)()->assertSessionHas('message.kind', 'stopped');
});

it('closes a code after five wrong birth dates', function (): void {
    ($this->register)();
    ($this->sign)();
    foreach (range(1, 5) as $day) {
        ($this->pharmacy)(null, "1990-01-0{$day}")->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, 'do not fit'));
    }
    ($this->pharmacy)()->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, 'Too many tries'));
    $this->travel(61)->minutes();
    ($this->pharmacy)()->assertSessionMissing('message');
});

it('counts what is given at one place, so nobody gets it twice', function (): void {
    ($this->register)();
    ($this->sign)();
    ($this->pharmacy)();
    ($this->give)(['real' => false])->assertSessionHasErrors('real');
    ($this->give)(['registration' => ''])->assertSessionHasErrors('registration');
    ($this->give)(['amount' => 29])->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, '28 tablets'));
    $key = (string) str()->uuid();
    ($this->give)(['key' => $key])->assertSessionHas('message.kind', 'done');
    ($this->give)(['key' => $key]);
    expect(($this->open)()['file'])->toMatchArray(['state' => 'part'])->and(($this->open)()['file']['items'][0]['left'])->toBe(56);
    // Another pharmacy, for the repeats.
    ($this->pharmacy)();
    ($this->give)(['pharmacy' => 'Other Pharmacy, Durban', 'amount' => 14]);
    ($this->give)(['amount' => 14]);
    ($this->give)();
    expect(($this->open)()['file']['state'])->toBe('given');
    ($this->give)()->assertSessionHas('message.text', 'All of this medicine has been given already.');
    ($this->in)(fn () => expect(CentreMessage::query()->where('template', 'script_given')->count())->toBe(4)->and(Activity::query()->where('action', 'script.given')->pluck('actor')->all())->toContain('Pharmacy: Corner Pharmacy, Soweto', 'Pharmacy: Other Pharmacy, Durban'));
    ($this->in)(fn () => DB::table('dispensings')->delete());
})->throws(QueryException::class);

it('keeps the days of the law', function (): void {
    ($this->register)();
    ($this->sign)();
    $code = ($this->code)();
    $this->travelTo(new DateTimeImmutable('2027-02-05 12:00', new DateTimeZone('Africa/Johannesburg')));
    ($this->pharmacy)($code);
    expect(($this->open)()['file']['state'])->toBe('ended');
    ($this->give)()->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, '30 days'));
    // Used in time: the repeats go on for six months.
    // The invitation of the owner has not been used yet, and would end by now.
    ($this->in)(fn () => StaffMember::query()->update(['status' => 'active']));
    ($this->sign)()->assertOk();
    $code = ($this->code)();
    ($this->pharmacy)($code);
    ($this->give)()->assertSessionHas('message.title', 'Written down');
    $this->travelTo(new DateTimeImmutable('2027-08-07 12:00', new DateTimeZone('Africa/Johannesburg')));
    ($this->pharmacy)($code);
    ($this->give)()->assertSessionHas('message.kind', 'done');
    $this->travelTo(new DateTimeImmutable('2027-08-08 12:00', new DateTimeZone('Africa/Johannesburg')));
    ($this->pharmacy)($code);
    ($this->give)()->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, 'may not be given any more'));
});

it('can be stopped, also while a pharmacy looks at it', function (): void {
    ($this->register)();
    ($this->sign)();
    $script = ($this->script)();
    ($this->pharmacy)();
    $open = session('rx');
    ($this->doctor)()->postJson("/centre/scripts/{$script->id}/stop", ['because' => 'x'])->assertJsonValidationErrors('because');
    ($this->doctor)()->postJson("/centre/scripts/{$script->id}/stop", ['because' => 'change'])->assertOk();
    ($this->doctor)()->postJson("/centre/scripts/{$script->id}/stop", ['because' => 'change'])->assertStatus(409);
    $this->withSession(['rx' => $open]);
    ($this->give)()->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, 'Give nothing'));
});

it('lets the pharmacist ask and the doctor answer', function (): void {
    ($this->register)();
    ($this->sign)();
    ($this->pharmacy)();
    $ask = fn () => $this->from('/rx')->post('/rx/ask', ['pharmacy' => SHOP['pharmacy'], 'pharmacist' => SHOP['pharmacist'], 'phone' => '011 555 0177', 'words' => 'We have only 5 mg. May I give two?', 'key' => (string) str()->uuid()]);
    $ask()->assertSessionHas('message.kind', 'done');
    $ask();
    $ask();
    $ask()->assertSessionHas('message.kind', 'stopped');
    $page = ($this->doctor)()->get('/centre/scripts')->assertOk()->viewData('page')['props'];
    expect($page['numbers']['asks'])->toBe(3)->and($page['asks'])->toBe(3);
    $this->postJson("/centre/scripts/questions/{$page['questions'][0]['id']}", ['words' => 'Yes, two of 5 mg'])->assertOk();
    $this->postJson("/centre/scripts/questions/{$page['questions'][0]['id']}", ['words' => 'No'])->assertStatus(409);
    ($this->pharmacy)();
    expect(($this->open)()['file']['questions'][0])->toMatchArray(['answer' => 'Yes, two of 5 mg', 'answeredBy' => 'Dr Naledi Mokoena']);
});

it('is written by doctors, read by the care team, and closed for the desk', function (string $role, int $reads): void {
    ($this->register)();
    ($this->sign)();
    ($this->doctor)()->post('/centre/team', ['name' => 'Thabo Dlamini', 'phone' => SCRIPT_NURSE, 'roles' => [$role]]);
    ($this->doctor)(SCRIPT_NURSE)->get('/centre/scripts')->assertStatus($reads);
    $this->getJson("{$this->base}/form")->assertForbidden();
    $this->postJson($this->base, [])->assertStatus(422);
    $this->postJson($this->base, ['items' => [PILL], 'allergies' => 'None', 'address' => '7 Mandela Road', 'way' => 'paper', 'key' => (string) str()->uuid()])->assertForbidden();
})->with([['nurse', 200], ['receptionist', 403], ['community-health-worker', 403], ['centre-finance', 403]]);

it('shows the family the code, and the story shows the medicine without it', function (): void {
    ($this->register)();
    ($this->sign)();
    $code = ($this->code)();
    $mine = at($this, TAKER)->get('/me/scripts')->assertOk()->viewData('page')['props']['scripts'];
    expect($mine)->toHaveCount(1)->and($mine[0])->toMatchArray(['code' => $code, 'state' => 'open', 'who' => 'Zanele', 'centre' => 'Sun Practice'])->and($mine[0]['picture'])->toContain('<svg');
    $entries = collect($this->get('/me/passport')->viewData('page')['props']['entries'])->where('kind', 'script');
    expect($entries)->toHaveCount(1)->and($entries->first()['text'])->toBe('Exampril 10 mg: 1 in the morning');
    $story = ($this->doctor)()->get("/centre/patients/{$this->patient->id}/story")->assertOk();
    expect(json_encode($story->viewData('page')['props']['entries']))->toContain('Exampril')->not->toContain($code);
    // Nobody else.
    at($this, '0839999921')->get('/me/scripts')->assertOk();
    expect($this->get('/me/scripts')->viewData('page')['props']['scripts'])->toBe([]);
    ($this->doctor)()->postJson('/centre/scripts/'.($this->script)()->id.'/stop', ['because' => 'lost'])->assertOk();
    expect(at($this, TAKER)->get('/me/scripts')->viewData('page')['props']['scripts'][0])->toMatchArray(['state' => 'stopped', 'code' => '', 'picture' => '']);
});

it('stays inside one centre', function (): void {
    ($this->register)();
    ($this->sign)();
    $script = ($this->script)();
    $other = openCentre('Moon Practice', '0825555521');
    at($this, '0825555521', $other)->get("/centre/scripts/{$script->id}")->assertStatus(403);
    app()->forgetScopedInstances();
    app(CentreContext::class)->run($other->id, fn () => expect(Prescription::query()->find($script->id))->toBeNull());
    // Two centres have each a number 1, and each code leads to its own.
    expect(DB::table('script_codes')->where('for_centre_id', $other->id)->count())->toBe(0);
});

it('works in the care app and the patient app', function (): void {
    $api = function (string $phone) {
        $t = Account::forPhone(Phone::from($phone))->createToken('phone');
        $t->accessToken->forceFill(['second_step_at' => now(), 'door_open' => true])->save();
        app('auth')->forgetGuards();
        app()->forgetScopedInstances();

        return $this->withToken($t->plainTextToken);
    };
    $base = "/api/v1/centres/{$this->centre->id}";
    $api(PRESCRIBER)->putJson("{$base}/scripts/me", ['qualification' => 'MBChB', 'registration' => 'MP 0123456'])->assertOk();
    $api(PRESCRIBER)->getJson("{$base}/patients/{$this->patient->id}/scripts/form")->assertOk()->assertJsonPath('form.prescriber.registration', 'MP 0123456')->assertJsonPath('form.signer', null);
    $api(PRESCRIBER)->postJson("{$base}/patients/{$this->patient->id}/scripts/check", ['items' => [['name' => 'Exampril']], 'allergies' => '', 'takes' => ''])->assertOk();
    $id = $api(PRESCRIBER)->postJson("{$base}/patients/{$this->patient->id}/scripts", ['items' => [PILL], 'allergies' => 'None', 'address' => '7 Mandela Road', 'way' => 'paper', 'key' => (string) str()->uuid()])->assertOk()->json('signed');
    $api(PRESCRIBER)->getJson("{$base}/scripts?patient={$this->patient->id}")->assertOk()->assertJsonPath('scripts.0.id', $id)->assertJsonMissingPath('scripts.0.code');
    $api(PRESCRIBER)->getJson("{$base}/scripts/{$id}")->assertOk()->assertJsonPath('file.items.0.name', 'Exampril');
    $api(TAKER)->getJson('/api/v1/me/scripts')->assertOk()->assertJsonPath('scripts.0.id', $id);
    $api(PRESCRIBER)->postJson("{$base}/scripts/{$id}/stop", ['because' => 'wrong'])->assertOk();
});

it('shows the patient who the doctor is before the yes to an online visit', function (): void {
    $visit = ($this->in)(fn () => DB::table('visits')->whereNotNull('link_id')->first());
    $room = "/me/visits/{$visit->link_id}/{$visit->id}/online/now";
    at($this, TAKER)->getJson($room)->assertJsonPath('room.registered', '');
    ($this->in)(fn () => DB::table('visits')->where('id', $visit->id)->update(['staff_member_id' => StaffMember::query()->get()->firstWhere('name', 'Dr Naledi Mokoena')->id]));
    ($this->register)();
    at($this, TAKER)->getJson($room)->assertJsonPath('room.registered', 'MBChB, HPCSA MP 0123456, practice 0123456');
});

it('fills a demo centre with invented medicines', function (): void {
    $this->artisan('demo:centre', ['phone' => '0825555522', 'name' => 'Full Practice', '--scripts' => true])->assertSuccessful();
    $page = at($this, '0825555522', Centre::query()->where('name', 'Full Practice')->sole())->get('/centre/scripts')->assertOk()->viewData('page')['props'];
    expect($page['scripts'])->toHaveCount(13)->and($page['numbers']['asks'])->toBe(1)->and($page['weeks']['labels'])->toHaveCount(8);
});

it('speaks the open standard for signatures', function (): void {
    $keys = ['url' => 'https://sign.example.org/csc/v1', 'client_id' => 'a', 'client_secret' => 'b', 'accreditation' => 'SAAA-1'];
    $this->mock(OutsideAddress::class)->shouldReceive('check')->andReturn([$keys['url'], []]);
    $made = app(TestSignatures::class)->sign(['word' => 'x'], 'me', '1', 'words');
    $der = str_replace(['-----BEGIN CERTIFICATE-----', '-----END CERTIFICATE-----', "\n"], '', $made['certificate']);
    Http::fake(['*/oauth2/token' => Http::response(['access_token' => 'T']), '*/credentials/info' => Http::response(['cert' => ['certificates' => [$der]]]), '*/credentials/authorize' => Http::sequence([Http::response(['SAD' => 'S']), Http::response(['error' => 'invalid_pin'], 400)]), '*/signatures/signHash' => Http::response(['signatures' => [$made['signature']]])]);
    $seal = app(CloudSignatures::class)->sign($keys, 'cred', '4321', 'words');
    expect(Seal::look('words', $seal)['fits'])->toBeTrue()->and($seal['accreditation'])->toBe('SAAA-1');
    // Only the fingerprint goes out, never the prescription.
    Http::assertSent(fn ($r): bool => str_ends_with($r->url(), 'signHash') && $r['hash'] === [base64_encode(hash('sha256', 'words', true))] && $r['SAD'] === 'S');
    Http::assertNotSent(fn ($r): bool => str_contains($r->body(), 'words'));
    expect(fn () => app(CloudSignatures::class)->sign($keys, 'cred', '1', 'words'))->toThrow(SendFailed::class, 'The PIN is not right');
});

it('speaks the open standard for medicine checks, without a name', function (): void {
    $keys = ['url' => 'https://cds.example.org', 'service' => 'check', 'token' => 't'];
    $this->mock(OutsideAddress::class)->shouldReceive('check')->andReturn([$keys['url'], []]);
    Http::fake(['*/cds-services' => Http::response(['services' => [['id' => 'check']]]), '*/cds-services/check' => Http::response(['cards' => [['summary' => 'A and B do not go together', 'indicator' => 'critical', 'source' => ['label' => 'Licensed data']], ['summary' => 'Good to know', 'indicator' => 'info', 'source' => ['label' => 'x']], ['indicator' => 'info']]])]);
    app(CdsHooks::class)->test($keys);
    expect(app(CdsHooks::class)->check($keys, ['A 1 mg', 'B'], ['nuts'], ['C']))->toBe([['stops' => true, 'words' => 'A and B do not go together', 'more' => null, 'from' => 'Licensed data'], ['stops' => false, 'words' => 'Good to know', 'more' => null, 'from' => 'x']]);
    Http::assertSent(fn ($r): bool => $r->method() === 'GET' || ($r['hook'] === 'order-sign' && count($r['context']['draftOrders']['entry']) === 2 && $r['prefetch']['allergies']['entry'][0]['resource']['code']['text'] === 'nuts'));
    expect(fn () => app(CdsHooks::class)->test([...$keys, 'service' => 'other']))->toThrow(SendFailed::class);
});

it('never lets a typed address lead into our own network', function (string $typed): void {
    expect(fn () => (new OutsideAddress)->check($typed))->toThrow(SendFailed::class);
})->with(['http://sign.example.org', 'https://127.0.0.1', 'https://localhost', 'https://user:x@example.org', 'https://example.org/?a=1', 'https://[::1]/', 'ftp://example.org']);

it('refuses a name that means a computer of ours', function (): void {
    $address = new class extends OutsideAddress
    {
        protected function numbers(string $host): array
        {
            return $host === 'inside.example.org' ? ['10.0.0.5'] : ['203.0.114.7'];
        }
    };
    expect($address->check('https://good.example.org/v1/')[0])->toBe('https://good.example.org/v1')->and(fn () => $address->check('https://inside.example.org'))->toThrow(SendFailed::class, 'cannot be used');
});

it('offers the test services only on a test system', function (): void {
    $real = new Catalogue(base_path('../../packages/domain/connections.json'), false);
    expect(fn () => $real->signatures('test'))->toThrow(Refusal::class)->and(fn () => $real->checks('test'))->toThrow(Refusal::class);
});

it('writes numbers in words', function (): void {
    expect(array_map(ScriptRules::inWords(...), [7, 14, 20, 28, 100, 115, 384]))->toBe(['seven', 'fourteen', 'twenty', 'twenty-eight', 'one hundred', 'one hundred and fifteen', 'three hundred and eighty-four']);
});
