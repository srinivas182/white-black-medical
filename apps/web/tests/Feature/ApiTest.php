<?php

declare(strict_types=1);

use App\Centres\Centre;
use App\Identity\Account;
use App\Identity\Phone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/** Signs a phone in and returns the headers of its next calls. */
function phoneOf(string $number): array
{
    $code = test()->postJson('/api/v1/sign-in', ['phone' => $number])->assertOk()->json('testCode');
    $token = test()->postJson('/api/v1/sign-in/code', ['phone' => $number, 'code' => $code, 'device' => 'Test phone'])->assertOk()->json('token');

    return ['Authorization' => "Bearer {$token}"];
}

function workPhoneOf(string $number): array
{
    $headers = phoneOf($number);
    test()->getJson('/api/v1/second-step', $headers)->assertOk()->assertJsonStructure(['setup' => ['secret', 'address']]);
    $code = app(Google2FA::class)->getCurrentOtp((string) Account::forPhone(Phone::from($number))->authenticator_secret);
    test()->postJson('/api/v1/second-step/set-up', ['code' => $code], $headers)->assertOk()->assertJsonCount(8, 'recoveryCodes');

    return $headers;
}

/** Each call of an app is a new request on the server. */
function fresh(): void
{
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();
}

it('signs a patient in on the phone and adds a child', function (): void {
    $me = phoneOf('0821111111');
    $child = ['first_name' => 'Amo', 'last_name' => 'Khumalo', 'birth_date' => '2020-05-02', 'relation' => 'child'];
    $this->postJson('/api/v1/me/people', $child, $me)->assertCreated()->assertJsonPath('people.0.name', 'Amo Khumalo');
    $this->postJson('/api/v1/me/people', $child, $me)->assertConflict()->assertJsonPath('message.kind', 'stopped');
    $this->postJson('/api/v1/me/people', [...$child, 'first_name' => ''], $me)->assertUnprocessable()->assertJsonPath('errors.first_name.0', 'Type the first name.');
});

it('needs a token, and a signed-out phone is out', function (): void {
    $this->getJson('/api/v1/me/people')->assertUnauthorized();
    $me = phoneOf('0821111111');
    $this->deleteJson('/api/v1/session', [], $me)->assertNoContent();
    fresh();
    $this->getJson('/api/v1/me/people', $me)->assertUnauthorized();
});

it('does not accept the session of the website', function (): void {
    at($this, '0821111111')->getJson('/api/v1/me/people')->assertUnauthorized();
});

it('lets staff work after the second step, for one shift', function (): void {
    $centre = openCentre('Sunrise', '0821111111');
    $early = phoneOf('0821111111');
    $this->getJson("/api/v1/centres/{$centre->id}/home", $early)->assertForbidden()->assertJsonPath('code', 'second_step');
    fresh();

    $me = workPhoneOf('0821111111');
    $this->getJson('/api/v1/places', $me)->assertJsonPath('places.0.name', 'Sunrise');
    fresh();
    $this->postJson("/api/v1/centres/{$centre->id}/arrive", [], $me)->assertOk()->assertJsonPath('me.roles.0', 'Centre owner')->assertJsonPath('latest.0.action', 'centre.entered');
    fresh();
    $this->getJson("/api/v1/centres/{$centre->id}/prices", $me)->assertOk()->assertJsonPath('services', []);
    fresh();
    $this->travel(13)->hours();
    $this->getJson("/api/v1/centres/{$centre->id}/home", $me)->assertForbidden();
});

it('keeps a phone out of another centre', function (): void {
    openCentre('Sunrise', '0821111111');
    $hill = openCentre('Hillside', '0822222222');
    $me = workPhoneOf('0821111111');
    fresh();
    $this->getJson("/api/v1/centres/{$hill->id}/home", $me)->assertNotFound();
    fresh();
    $this->postJson("/api/v1/centres/{$hill->id}/arrive", [], $me)->assertNotFound();
});

it('stores only a hash of the token', function (): void {
    $token = substr(phoneOf('0821111111')['Authorization'], 7);
    expect((string) json_encode(DB::table('personal_access_tokens')->get()))->not->toContain(explode('|', $token)[1]);
});

it('ends a phone sign-in after 90 days', function (): void {
    $me = phoneOf('0821111111');
    $this->travel(91)->days();
    $this->getJson('/api/v1/me/people', $me)->assertUnauthorized();
});

it('answers privacy questions on the phone', function (): void {
    $me = phoneOf('0821111111');
    $id = $this->postJson('/api/v1/me/people', ['first_name' => 'Lerato', 'last_name' => 'Khumalo', 'birth_date' => '1992-03-14', 'relation' => 'self'], $me)->json('people.0.id');
    $this->postJson('/api/v1/me/privacy/answers', ['person' => $id, 'purpose' => 'reminders', 'answer' => true], $me)->assertOk()->assertJsonPath('people.0.answers.reminders', 'yes')->assertJsonPath('phones.0.here', true);
    $this->putJson("/api/v1/me/people/{$id}", ['first_name' => 'Lerato', 'last_name' => 'Dlamini', 'birth_date' => '1992-03-14', 'relation' => 'self'], $me)->assertOk()->assertJsonPath('people.0.name', 'Lerato Dlamini');

    $second = phoneOf('0821111111');
    fresh();
    $this->getJson('/api/v1/me/people', $second)->assertForbidden()->assertJsonPath('code', 'birth_date');
    $this->postJson('/api/v1/me/door', ['birth_date' => '1992-03-14'], $second)->assertOk();
    fresh();
    $this->postJson('/api/v1/me/privacy/sign-out-everywhere', [], $second)->assertOk()->assertJsonCount(1, 'phones');
    fresh();
    $this->getJson('/api/v1/me/people', $me)->assertUnauthorized();
});

it('registers, finds and corrects a patient on the phone', function (): void {
    $centre = openCentre('Sunrise', '0821111111');
    $me = workPhoneOf('0821111111');
    $base = "/api/v1/centres/{$centre->id}/patients";
    $new = ['first_name' => 'Sipho', 'last_name' => 'Khumalo', 'birth_date' => '1975-03-30', 'sex' => 'male', 'id_kind' => 'za', 'id_number' => '7503305044089', 'payer' => 'cash'];
    $id = $this->postJson($base, $new, $me)->assertCreated()->assertJsonPath('patient.name', 'Sipho Khumalo')->json('patient.id');
    $this->postJson($base, $new, $me)->assertConflict()->assertJsonPath('code', 'doubles')->assertJsonPath('doubles.0.id', $id);
    $this->postJson("{$base}/find", ['find' => 'khum'], $me)->assertOk()->assertJsonCount(1, 'patients')->assertJsonPath('numbers.all', 1);
    $this->putJson("{$base}/{$id}", [...$new, 'phone' => '0825550101'], $me)->assertOk()->assertJsonPath('patient.phone', '+27825550101');
    $this->getJson("{$base}/{$id}", $me)->assertOk()->assertJsonPath('patient.number', 1);
});

it('makes a bill and takes a payment on the phone', function (): void {
    $this->artisan('demo:centre', ['phone' => '0821111111']);
    $centre = Centre::query()->sole();
    $me = workPhoneOf('0821111111');
    $base = "/api/v1/centres/{$centre->id}";
    $patient = $this->postJson("{$base}/patients/find", ['find' => 'dlamini'], $me)->json('patients.0.id');
    $form = $this->getJson("{$base}/patients/{$patient}/bill", $me)->assertOk()->json();
    $visit = collect($form['services'])->firstWhere('name', 'Doctor visit');
    expect($visit['prices']['cash'][''])->toBe(52000);
    $bill = $this->postJson("{$base}/patients/{$patient}/bill", ['key' => (string) Str::uuid(), 'payer' => 'cash', 'lines' => [['service' => $visit['id'], 'quantity' => 1]], 'expected' => 52000], $me)->assertCreated()->json('bill');
    $this->postJson("{$base}/bills/{$bill}/payments", ['key' => (string) Str::uuid(), 'way' => 'cash', 'amount' => '520'], $me)->assertCreated()->assertJsonPath('bill.state', 'paid');
    $this->getJson("{$base}/bills", $me)->assertOk()->assertJsonPath('bills.0.id', $bill)->assertJsonPath('mayApprove', true);
});

it('books, follows and cancels a visit on the phone', function (): void {
    $this->artisan('demo:centre', ['phone' => '0821111111']);
    $centre = Centre::query()->sole();
    $me = workPhoneOf('0821111111');
    $base = "/api/v1/centres/{$centre->id}";
    $patient = $this->postJson("{$base}/patients/find", ['find' => 'dlamini'], $me)->json('patients.0.id');
    $form = $this->getJson("{$base}/patients/{$patient}/visit", $me)->assertOk()->json();
    $service = collect($form['services'])->firstWhere('name', 'Doctor visit')['id'];
    $day = now('Africa/Johannesburg')->addDays(3)->toDateString();
    $slot = $this->getJson("{$base}/patients/{$patient}/visit?service={$service}&day={$day}", $me)->json("times.{$day}.0");
    $wish = ['key' => (string) Str::uuid(), 'service' => $service, 'person' => $slot['people'][0], 'day' => $day, 'time' => $slot['time']];
    $id = $this->postJson("{$base}/patients/{$patient}/visit", [...$wish, 'reason' => 'Cough'], $me)->assertCreated()->assertJsonPath('visit.state', 'booked')->json('visit.id');
    $this->getJson("{$base}/diary?day={$day}", $me)->assertOk()->assertJsonPath('visits.0.id', $id);
    // The reason is not sent when a visit is moved, and stays.
    $this->putJson("{$base}/visits/{$id}", [...$wish, 'why' => 'Asked for it'], $me)->assertOk()->assertJsonPath('visit.reason', 'Cough');
    $this->postJson("{$base}/visits/{$id}/step", ['to' => 'arrived'], $me)->assertConflict();
    $this->postJson("{$base}/visits/{$id}/cancel", ['reason' => 'Feels better'], $me)->assertOk()->assertJsonPath('visit.state', 'cancelled');
});

it('counts a drawer on the phone', function (): void {
    $this->artisan('demo:centre', ['phone' => '0821111111']);
    $me = workPhoneOf('0821111111');
    $base = '/api/v1/centres/'.Centre::query()->sole()->id.'/cash';
    // The demo owner has started with R500 and received R200 in cash.
    $id = $this->getJson($base, $me)->assertOk()->assertJsonPath('mine.state', 'open')->json('mine.id');
    $this->postJson($base, ['amount' => '500'], $me)->assertConflict();
    $this->getJson("{$base}/{$id}", $me)->assertOk()->assertJsonPath('drawer.counted', null);
    $this->postJson("{$base}/{$id}/moves", ['key' => (string) Str::uuid(), 'amount' => '50', 'out' => true, 'reason' => 'Milk'], $me)->assertCreated();
    $this->postJson("{$base}/{$id}/counts", ['key' => (string) Str::uuid(), 'pieces' => ['20000' => 3]], $me)->assertCreated()->assertJsonPath('drawer.difference', -5000);
    $this->postJson("{$base}/{$id}/reason", ['reason' => 'Wrong change'], $me)->assertOk()->assertJsonPath('drawer.state', 'waiting');
    $this->postJson("{$base}/{$id}/answer", ['yes' => true], $me)->assertOk()->assertJsonPath('drawer.state', 'agreed');
});
