<?php

declare(strict_types=1);

use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Exchange\ExchangeCall;
use App\Exchange\ExchangeDesk;
use App\Exchange\ExchangeState;
use App\Exchange\ExchangeSystem;
use App\Exchange\ExchangeYes;
use App\Exchange\FhirBook;
use App\Lab\LabWork;
use App\Notes\Note;
use App\Patients\Patient;
use App\Refusal;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

const EX_OWNER = '0821655001';
const EX_PATIENT = '0821655002';
const EX_KEY = 'a-key-that-only-this-test-knows';

beforeEach(function (): void {
    config(['platform.demo' => true]);
    $this->travelTo(new DateTimeImmutable('2027-09-13 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('demo:centre', ['phone' => EX_OWNER, 'name' => 'Sunrise', '--letters' => EX_PATIENT, '--exchange' => true])->assertSuccessful();
    $this->centre = Centre::query()->sole();
    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $this->zanele = Patient::query()->get()->firstWhere('first_name', 'Zanele');
        $this->hospital = ExchangeSystem::query()->where('name', 'Demo Hospital Records')->sole();
        $this->clinic = ExchangeSystem::query()->where('name', 'Demo Heart Clinic')->sole();
        ExchangeSystem::query()->update(['key_print' => hash('sha256', EX_KEY)]);
        $this->owner = StaffMember::query()->oldest('id')->get()->firstOrFail(fn (StaffMember $m): bool => $m->isOwner());
    });
    $this->base = "/api/fhir/r4/{$this->centre->id}";
    // A machine: no session, no cookie, no person.
    $this->machine = function (string $method, string $path, array $data = [], array $head = []): TestResponse {
        app()->forgetScopedInstances();
        app('auth')->forgetGuards();
        $this->flushSession();

        return $this->withHeaders(['Accept' => 'application/fhir+json', ...$head])->call($method, $this->base.$path, $data, server: $this->transformHeadersToServerVars($head));
    };
    $this->key = fn (ExchangeSystem $s, string $key = EX_KEY, string $scope = ''): TestResponse => ($this->machine)('POST', '/token', ['grant_type' => 'client_credentials', 'scope' => $scope], ['Authorization' => 'Basic '.base64_encode("{$s->key_name}:{$key}")]);
    $this->short = fn (ExchangeSystem $s): string => (string) ($this->key)($s)->assertOk()->json('access_token');
    $this->get2 = fn (string $path, string $short): TestResponse => ($this->machine)('GET', $path, [], ['Authorization' => "Bearer {$short}"]);
    $this->agree = fn (array $kinds, ?ExchangeSystem $s = null): string => ($this->in)(fn (): string => app(ExchangeDesk::class)->yes(($s ?? $this->hospital)->id, $this->zanele, $kinds, 'paper', $this->centre, $this->owner)->id);
    $this->calls = fn (): array => ($this->in)(fn (): array => ExchangeCall::query()->where('created_at', '>=', now()->subMinute())->orderBy('id')->get()->map(fn (ExchangeCall $c): string => trim("{$c->what} {$c->result} {$c->why}"))->all());
    $this->link = fn (): CareLink => CareLink::query()->where('patient_id', $this->zanele->id)->sole();
});

it('gives a short key only for the right key, and writes down the wrong one', function (): void {
    $ok = ($this->key)($this->hospital)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    expect($ok->json('expires_in'))->toBe(300)->and($ok->json('scope'))->toContain('system/Patient.rs')->toContain('system/Condition.rs');
    ($this->key)($this->hospital, 'wrong')->assertUnauthorized()->assertJsonPath('error', 'invalid_client');
    ($this->machine)('POST', '/token', ['grant_type' => 'password'])->assertStatus(400);
    expect(($this->calls)())->toContain('key refused wrong key');
    // A smaller wish gives a smaller key, and one for more gives nothing.
    expect(($this->key)($this->clinic, EX_KEY, 'system/Observation.rs')->json('scope'))->toBe('system/Observation.rs');
    ($this->key)($this->clinic, EX_KEY, 'system/Condition.rs')->assertStatus(400)->assertJsonPath('error', 'invalid_scope');
    // Another centre does not know this key.
    $other = openCentre('Elsewhere', '0821655099');
    $this->postJson("/api/fhir/r4/{$other->id}/token", ['grant_type' => 'client_credentials', 'client_id' => $this->hospital->key_name, 'client_secret' => EX_KEY])->assertUnauthorized();
});

it('keeps no key anywhere, only its fingerprint', function (): void {
    $made = ($this->in)(fn (): array => app(ExchangeDesk::class)->open(['name' => 'New', 'company' => 'X', 'why' => 'Because', 'contact' => 'A', 'kinds' => ['measured'], 'until' => '2027-12-01', 'agreed_on' => '2027-09-01'], $this->centre, $this->owner));
    $raw = ($this->in)(fn (): string => (string) json_encode([DB::table('exchange_systems')->get(), DB::table('activities')->get()]));
    expect($raw)->not->toContain($made['key'])->and(strlen($made['key']))->toBe(64);
});

it('gives only patients who said yes, under a number that nobody else knows', function (): void {
    $yes = ($this->agree)(['measured']);
    $short = ($this->short)($this->hospital);
    $list = ($this->get2)('/Patient?_count=50', $short)->assertOk()->assertHeader('Content-Type', 'application/fhir+json; fhirVersion=4.0');
    $ids = array_column(array_column($list->json('entry'), 'resource'), 'id');
    $all = ($this->in)(fn (): int => ExchangeYes::query()->where('system_id', $this->hospital->id)->whereNull('ended_at')->count());
    expect($ids)->toContain($yes)->toHaveCount($all)->and($list->getContent())->not->toContain($this->zanele->id);
    $one = ($this->get2)("/Patient/{$yes}", $short)->assertOk();
    expect($one->json('name.0.text'))->toBe('Zanele Dube')->and($one->json('birthDate'))->toBe('1991-04-17')->and($one->getContent())->not->toContain('0821655002')->not->toContain('telecom');
    // The number of the clinic is another one, and does not open here.
    $there = ($this->in)(fn (): string => ExchangeYes::query()->where(['system_id' => $this->clinic->id, 'patient_id' => $this->zanele->id])->sole()->id);
    ($this->get2)("/Patient/{$there}", $short)->assertNotFound();
    ($this->get2)("/Observation?patient={$there}", $short)->assertNotFound();
    // Page after page.
    $first = ($this->get2)('/Patient?_count=2', $short);
    $next = collect($first->json('link'))->firstWhere('relation', 'next')['url'];
    expect($first->json('entry'))->toHaveCount(2)->and(($this->get2)(substr($next, strpos($next, '/Patient')), $short)->json('entry.0.resource.id'))->not->toBe($first->json('entry.0.resource.id'));
});

it('sends each kind that was ticked, and says nothing about the others', function (): void {
    $yes = ($this->agree)(['measured', 'results', 'allergies', 'medicines', 'conditions']);
    $short = ($this->short)($this->hospital);
    $ask = fn (string $type, string $more = ''): array => array_column(($this->get2)("/{$type}?patient={$yes}{$more}", $short)->assertOk()->json('entry') ?? [], 'resource');
    $values = $ask('Observation', '&category=vital-signs');
    expect($values[0]['component'])->toHaveCount(2)->and($values[0]['component'][0]['valueQuantity'])->toBe(['value' => 126, 'unit' => 'mmHg'])->and(count($ask('Observation', '&category=laboratory')))->toBe(4);
    expect($ask('DiagnosticReport')[0]['code']['text'])->toBe('Sugar')->and($ask('AllergyIntolerance')[0]['code']['text'])->toBe('Penicillin, rash as a child')
        ->and($ask('MedicationRequest')[0]['medicationCodeableConcept']['text'])->toStartWith('Exampril 10 mg')->and($ask('Condition')[0]['code']['text'])->toBe('Demo: a cold. The sugar is better.');
    // One alone, by its number.
    ($this->get2)("/Observation/{$values[0]['id']}", $short)->assertOk()->assertJsonPath('id', $values[0]['id']);
    ($this->get2)("/Condition/{$values[0]['id']}", $short)->assertNotFound();

    ($this->agree)(['measured']);
    $less = ($this->in)(fn (): string => ExchangeYes::query()->where(['system_id' => $this->hospital->id, 'patient_id' => $this->zanele->id])->whereNull('ended_at')->sole()->id);
    expect($less)->not->toBe($yes);
    ($this->get2)("/Condition?patient={$yes}", $short)->assertNotFound();
    expect(($this->get2)("/Condition?patient={$less}", $short)->assertOk()->json())->not->toHaveKey('entry')->and(($this->get2)("/Observation?patient={$less}&category=laboratory", $short)->json('total'))->toBe(0);
});

it('never sends an HIV test, a result that was not shown, a closed note or words about the mind', function (): void {
    ($this->in)(function (): void {
        LabWork::query()->where('patient_id', $this->zanele->id)->whereNotNull('shown_id')->oldest('shown_at')->firstOrFail()->update(['careful' => true]);
        LabWork::query()->where('patient_id', $this->zanele->id)->whereNotNull('shown_id')->where('careful', false)->oldest('shown_at')->firstOrFail()->update(['shown_id' => null]);
        $say = fn (array $body, bool $closed, bool $open): Note => tap(Note::create(['patient_id' => $this->zanele->id, 'written_by' => $this->owner->id, 'body' => $body, 'closed' => $closed, 'about_day' => '2027-09-12', 'key' => (string) str()->uuid()]), fn (Note $n) => $open && DB::table('note_openings')->insert(['centre_id' => $this->centre->id, 'note_id' => $n->id, 'open' => true, 'staff_member_id' => $this->owner->id, 'created_at' => now()]));
        $say(['think' => 'Closed words'], true, true);
        $say(['think' => 'Never opened'], false, false);
        $say(['think' => 'Tired', 'plan' => 'Goes on with ARVs'], false, true);
        $say(['think' => 'Signs of depression'], false, true);
    });
    $yes = ($this->agree)(['results', 'conditions']);
    $short = ($this->short)($this->hospital);
    expect(($this->get2)("/DiagnosticReport?patient={$yes}", $short)->json('total'))->toBe(2);
    $conditions = ($this->get2)("/Condition?patient={$yes}", $short);
    expect($conditions->json('total'))->toBe(1)->and($conditions->getContent())->not->toContain('Tired')->not->toContain('Closed')->not->toContain('opened"');
});

it('never leaves out an allergy because of a word, and never sends "none" as one', function (string $words, int $many): void {
    $found = ($this->in)(function () use ($words): bool {
        $book = app(FhirBook::class);

        return (new ReflectionMethod($book, 'noAllergy'))->invoke($book, $words);
    });
    expect($found)->toBe($many === 0);
})->with([['Asked, none known', 0], ['None', 0], ['no known allergies', 0], ['', 0], ['Penicillin', 1], ['None to food, but penicillin', 1], ['Alcohol wipes', 1], ['No penicillin!', 1]]);

it('stops at once: the system, the key, the patient and the last day', function (): void {
    $yes = ($this->agree)(['measured']);
    $short = ($this->short)($this->hospital);
    ($this->get2)("/Observation?patient={$yes}", $short)->assertOk();
    // The patient stops.
    ($this->in)(fn () => app(ExchangeDesk::class)->no($this->hospital->id, $this->zanele, null));
    ($this->get2)("/Observation?patient={$yes}", $short)->assertNotFound();
    // A new key ends the short one of the old key too.
    ($this->in)(fn () => app(ExchangeDesk::class)->newKey($this->hospital->id, $this->centre, $this->owner));
    ($this->get2)('/Patient', $short)->assertUnauthorized()->assertJsonPath('resourceType', 'OperationOutcome');
    // The centre stops.
    $clinic = ($this->short)($this->clinic);
    ($this->in)(fn () => app(ExchangeDesk::class)->stop($this->clinic->id, 'Over', $this->centre, $this->owner));
    ($this->get2)('/Patient', $clinic)->assertUnauthorized();
    ($this->key)($this->clinic)->assertStatus(400);
    // The last day.
    ($this->in)(fn () => ExchangeSystem::query()->whereKey($this->hospital->id)->update(['key_print' => hash('sha256', EX_KEY), 'until' => '2027-09-12']));
    ($this->key)($this->hospital)->assertStatus(400);
    expect(($this->calls)())->toContain('Observation refused no yes')->toContain('key refused stopped');
});

it('sends nothing about somebody from 12 to 17, not with a yes from before either', function (string $born, bool $out): void {
    $yes = ($this->agree)(['measured']);
    ($this->in)(fn () => Patient::query()->findOrFail($this->zanele->id)->update(['birth_date' => $born]));
    $short = ($this->short)($this->hospital);
    ($this->get2)("/Patient/{$yes}", $short)->assertStatus($out ? 200 : 404);
    $out || expect(fn () => ($this->in)(fn () => app(ExchangeDesk::class)->yes($this->hospital->id, Patient::query()->findOrFail($this->zanele->id), ['measured'], 'here', $this->centre, $this->owner)))->toThrow(Refusal::class);
})->with([['2015-09-14', true], ['2015-09-13', false], ['2009-09-14', false], ['2009-09-13', true]]);

it('refuses a part of a question that it does not know, and more than the key covers', function (): void {
    $yes = ($this->agree)(['measured']);
    $short = ($this->short)($this->hospital);
    ($this->get2)("/Observation?patient={$yes}&date=ge2027", $short)->assertStatus(400)->assertJsonPath('issue.0.code', 'not-supported');
    ($this->get2)('/Observation', $short)->assertStatus(400);
    ($this->get2)('/Condition?patient='.$yes, ($this->short)($this->clinic))->assertForbidden();
    ($this->get2)('/Patient', 'nonsense')->assertUnauthorized();
    ($this->machine)('POST', '/Patient', [], ['Authorization' => "Bearer {$short}"])->assertStatus(405);
    ($this->machine)('GET', '/Encounter', [], ['Authorization' => "Bearer {$short}"])->assertNotFound();
    // What it can do, everybody may read.
    ($this->machine)('GET', '/metadata')->assertOk()->assertJsonPath('fhirVersion', '4.0.1')->assertJsonPath('kind', 'instance');
    ($this->machine)('GET', '/.well-known/smart-configuration')->assertOk()->assertJsonPath('grant_types_supported.0', 'client_credentials');
});

it('writes down each time for good, shows it to the patient, and tells HQ only numbers', function (): void {
    $link = ($this->link)();
    at($this, EX_PATIENT)->post("/me/systems/{$link->id}/{$this->hospital->id}/yes", ['kinds' => ['measured', 'medicines']])->assertSessionHas('message.kind', 'done');
    $yes = ($this->in)(fn (): ExchangeYes => ExchangeYes::query()->where('system_id', $this->hospital->id)->where('patient_id', $this->zanele->id)->whereNull('ended_at')->sole());
    expect([$yes->way, $yes->link_id])->toBe(['app', $link->id]);
    ($this->get2)("/Observation?patient={$yes->id}", ($this->short)($this->hospital))->assertOk();
    at($this, EX_PATIENT)->get('/me/systems')->assertInertia(fn (AssertableInertia $p) => $p->component('me/Systems')->where('page.rows', fn ($rows): bool => collect($rows)->firstWhere('id', $this->hospital->id)['reads'][0]['what'] === 'Observation'));
    ($this->get2)("/Condition?patient={$yes->id}", ($this->short)($this->hospital))->assertOk();
    at($this, EX_PATIENT)->get('/me/systems')->assertInertia(fn (AssertableInertia $p) => $p->where('page.rows', fn ($rows): bool => count(collect($rows)->firstWhere('id', $this->hospital->id)['reads']) === 1));
    at($this, EX_PATIENT)->post("/me/systems/{$link->id}/{$this->hospital->id}/stop")->assertSessionHas('message.kind', 'done');
    ($this->get2)("/Observation?patient={$yes->id}", ($this->short)($this->hospital))->assertNotFound();
    $state = (string) json_encode(ExchangeState::query()->sole());
    expect($state)->not->toContain('Hospital')->not->toContain($yes->id)->and(ExchangeState::query()->sole()->answered)->toBeGreaterThan(0);
    ($this->in)(fn () => DB::table('exchange_calls')->update(['why' => null]));
})->throws(QueryException::class, 'permission denied');

it('forgets a yes of an account that cannot see the file any more', function (): void {
    $yes = ($this->in)(fn (): string => ExchangeYes::query()->where(['system_id' => $this->clinic->id, 'patient_id' => $this->zanele->id])->sole()->id);
    $short = ($this->short)($this->clinic);
    ($this->get2)("/Patient/{$yes}", $short)->assertOk();
    ($this->link)()->delete();
    ($this->get2)("/Patient/{$yes}", $short)->assertNotFound();
});

it('lets the owner open and stop a system, and nobody else', function (): void {
    $new = ['name' => 'City Hospital', 'company' => 'City', 'why' => 'For our doctors', 'contact' => 'Ann, 011', 'kinds' => ['measured'], 'until' => '2028-01-31', 'agreed_on' => '2027-09-10', 'here' => true];
    $as = fn () => at($this, EX_OWNER, $this->centre)->from('/centre/exchange');
    $as()->post('/centre/exchange', [...$new, 'here' => false])->assertSessionHasErrors('here');
    $as()->post('/centre/exchange', [...$new, 'agreed_on' => '2027-09-14'])->assertSessionHas('message.kind', 'stopped');
    $as()->post('/centre/exchange', [...$new, 'until' => '2028-10-01'])->assertSessionHas('message.kind', 'stopped');
    $as()->post('/centre/exchange', $new)->assertSessionHas('exchange_key')->assertSessionHas('message.kind', 'done');
    $as()->get('/centre/exchange')->assertInertia(fn (AssertableInertia $p) => $p->component('centre/Exchange')->has('board.systems', 4)->has('board.days.labels', 14));
    $as()->get('/centre/exchange/example')->assertInertia(fn (AssertableInertia $p) => $p->has('example.Observation', 3));
    ($this->in)(fn () => $this->owner->update(['roles' => ['receptionist']]));
    $as()->get('/centre/exchange')->assertForbidden();
    // The desk writes down what a patient says.
    $as()->post("/centre/exchange/patients/{$this->zanele->id}/{$this->hospital->id}/yes", ['kinds' => ['measured'], 'way' => 'paper'])->assertSessionHas('message.kind', 'done');
    $as()->post("/centre/exchange/patients/{$this->zanele->id}/{$this->hospital->id}/no")->assertSessionHas('message.kind', 'done');
});

it('is closed without the switch, for machines too, and keeps the list', function (): void {
    $short = ($this->short)($this->hospital);
    $before = ($this->in)(fn (): int => ExchangeCall::query()->count());
    Update::query()->where('key', 'exchange')->delete();
    ($this->get2)('/Patient', $short)->assertUnauthorized();
    ($this->key)($this->hospital)->assertUnauthorized();
    at($this, EX_OWNER, $this->centre)->get('/centre/exchange')->assertNotFound();
    at($this, EX_PATIENT)->get('/me/systems')->assertInertia(fn (AssertableInertia $p) => $p->has('page.rows', 0));
    expect(($this->in)(fn (): int => ExchangeCall::query()->count()))->toBe($before);
});
