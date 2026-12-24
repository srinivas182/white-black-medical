<?php

declare(strict_types=1);

use App\Centres\StaffMember;
use App\Country\Country;
use App\Http\Middleware\HandleInertiaRequests;
use App\Prices\Payer;
use App\Prices\PriceList;
use App\Prices\Service;
use App\Prices\ServicePrice;
use App\Tenancy\CentreContext;
use Illuminate\Database\QueryException;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

const OWNER = '0821111111';
const OTHER = '0822222222';

beforeEach(function (): void {
    $this->sun = openCentre('Sunrise', OWNER);
    $this->hill = openCentre('Hillside', OTHER);
    $this->today = Country::of('ZA')->today()->toDateString();
});

function inside(string $centreId, Closure $work): mixed
{
    app()->forgetScopedInstances();

    return app(CentreContext::class)->run($centreId, $work);
}

function newService(string $name = 'Doctor visit'): string
{
    at(test()->target ?? test(), OWNER, test()->sun)->post('/centre/prices/services', ['name' => $name, 'kind' => 'visit', 'minutes' => 15, 'vat_kind' => 'standard'])->assertSessionHas('message.kind', 'done');

    return inside(test()->sun->id, fn () => Service::query()->where('name', $name)->sole()->id);
}

function setPrice(string $service, string $amount, array $more = []): TestResponse
{
    return at(test()->target ?? test(), OWNER, test()->sun)->post("/centre/prices/services/{$service}/price", ['payer' => 'cash', 'amount' => $amount, 'from' => test()->today, ...$more]);
}

it('sets a price and shows the VAT inside', function (): void {
    $id = newService();
    setPrice($id, 'R 520')->assertSessionHas('message.kind', 'done');
    at($this, OWNER, $this->sun)->put('/centre/prices/vat', ['registered' => true, 'number' => '4123 456 789']);

    at($this, OWNER, $this->sun)->get('/centre/prices')->assertInertia(fn (AssertableInertia $p) => $p
        ->component('centre/Prices')->where('services.0.prices.cash.now', 52000)->where('services.0.prices.cash.vat', 6783)->where('services.0.prices.medical_aid.now', null)->missing('plan'));
});

it('shows no VAT when the centre is not registered or the service is exempt', function (): void {
    $id = newService();
    setPrice($id, '520');
    at($this, OWNER, $this->sun)->get('/centre/prices')->assertInertia(fn (AssertableInertia $p) => $p->where('services.0.prices.cash.vat', 0));

    at($this, OWNER, $this->sun)->put('/centre/prices/vat', ['registered' => true, 'number' => '4123456789']);
    at($this, OWNER, $this->sun)->put("/centre/prices/services/{$id}", ['name' => 'Doctor visit', 'kind' => 'visit', 'minutes' => 15, 'vat_kind' => 'exempt']);
    at($this, OWNER, $this->sun)->get('/centre/prices')->assertInertia(fn (AssertableInertia $p) => $p->where('services.0.prices.cash.vat', 0));
});

it('refuses a VAT number that cannot be right', function (): void {
    at($this, OWNER, $this->sun)->put('/centre/prices/vat', ['registered' => true, 'number' => '123'])->assertSessionHas('message.kind', 'stopped');
});

it('starts a new price on its day and keeps the old one before', function (): void {
    $id = newService();
    $later = now('Africa/Johannesburg')->addDays(10)->toDateString();
    setPrice($id, '520');
    setPrice($id, '560', ['from' => $later]);

    [$now, $then] = inside($this->sun->id, fn () => [PriceList::load()->on($this->today, $id, Payer::Cash), PriceList::load()->on($later, $id, Payer::Cash)]);
    expect([$now, $then])->toBe([52000, 56000]);
    at($this, OWNER, $this->sun)->get('/centre/prices')->assertInertia(fn (AssertableInertia $p) => $p->where('services.0.prices.cash.next', ['cents' => 56000, 'from' => $later]));
});

it('never changes a price of the past', function (): void {
    $id = newService();
    setPrice($id, '100', ['from' => now('Africa/Johannesburg')->subDay()->toDateString()])->assertSessionHas('message.kind', 'stopped');
    expect(inside($this->sun->id, fn () => ServicePrice::query()->count()))->toBe(0);
});

it('lets one doctor have an own price, and go back', function (): void {
    $id = newService();
    setPrice($id, '520');
    at($this, OWNER, $this->sun)->post('/centre/team', ['name' => 'Dr van Wyk', 'phone' => '0833333333', 'roles' => ['doctor-and-solo-gp']]);
    at($this, OWNER, $this->sun)->post('/centre/team', ['name' => 'Desk', 'phone' => '0844444444', 'roles' => ['receptionist']]);
    [$doctor, $desk] = inside($this->sun->id, fn () => [StaffMember::query()->whereJsonContains('roles', 'doctor-and-solo-gp')->sole()->id, StaffMember::query()->whereJsonContains('roles', 'receptionist')->sole()->id]);
    $price = fn (?string $who) => inside($this->sun->id, fn () => PriceList::load()->on($this->today, $id, Payer::Cash, $who));

    setPrice($id, '600', ['person' => $doctor]);
    expect($price($doctor))->toBe(60000)->and($price(null))->toBe(52000)->and($price($desk))->toBe(52000);

    setPrice($id, '', ['person' => $doctor]);
    expect($price($doctor))->toBe(52000);

    setPrice($id, '600', ['person' => $desk])->assertSessionHasErrors('person');
    setPrice($id, '')->assertSessionHas('message.kind', 'stopped');
});

it('raises all prices exactly as the preview says', function (): void {
    $visit = newService();
    $test = newService('Sugar test');
    setPrice($visit, '520');
    setPrice($test, '120');
    $from = now('Africa/Johannesburg')->addMonth()->toDateString();
    $form = ['percent' => '6,5', 'step' => '500', 'from' => $from];

    at($this, OWNER, $this->sun)->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'centre/Prices', 'X-Inertia-Partial-Data' => 'plan', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())])
        ->get('/centre/prices?'.http_build_query($form))->assertJsonPath('props.plan.0.then', 55500)->assertJsonPath('props.plan.1.then', 13000);
    $this->flushHeaders();

    at($this, OWNER, $this->sun)->post('/centre/prices/raise', $form)->assertSessionHas('message.kind', 'done');
    expect(inside($this->sun->id, fn () => [PriceList::load()->on($from, $visit, Payer::Cash), PriceList::load()->on($from, $test, Payer::Cash), PriceList::load()->on($this->today, $visit, Payer::Cash)]))->toBe([55500, 13000, 52000]);

    // A raise before an already planned price would be undone by it.
    at($this, OWNER, $this->sun)->post('/centre/prices/raise', [...$form, 'from' => $this->today])->assertSessionHas('message.kind', 'stopped');
});

it('adds the starter list once', function (): void {
    newService('doctor visit');
    at($this, OWNER, $this->sun)->post('/centre/prices/starter');
    at($this, OWNER, $this->sun)->post('/centre/prices/starter');
    expect(inside($this->sun->id, fn () => Service::query()->count()))->toBe(9);
});

it('refuses the same service twice', function (): void {
    newService();
    at($this, OWNER, $this->sun)->post('/centre/prices/services', ['name' => 'DOCTOR VISIT', 'kind' => 'visit', 'minutes' => 15, 'vat_kind' => 'standard'])->assertSessionHas('message.kind', 'stopped');
});

it('shows prices to everyone in the centre, and lets only owner and manager change them', function (): void {
    $id = newService();
    at($this, OWNER, $this->sun)->post('/centre/team', ['name' => 'Desk', 'phone' => '0833333333', 'roles' => ['receptionist']]);

    at($this, '0833333333', $this->sun)->get('/centre/prices')->assertInertia(fn (AssertableInertia $p) => $p->where('mayChange', false)->has('services', 1));

    foreach ([['post', '/centre/prices/services'], ['post', '/centre/prices/starter'], ['post', '/centre/prices/raise'], ['put', '/centre/prices/vat'], ['put', "/centre/prices/services/{$id}"], ['post', "/centre/prices/services/{$id}/offer"], ['post', "/centre/prices/services/{$id}/price"]] as [$verb, $path]) {
        at($this, '0833333333', $this->sun)->{$verb}($path)->assertForbidden();
    }
});

it('keeps prices of centres apart', function (): void {
    $id = newService();
    setPrice($id, '520');
    at($this, OTHER, $this->hill)->get('/centre/prices')->assertInertia(fn (AssertableInertia $p) => $p->has('services', 0));
    at($this, OTHER, $this->hill)->post("/centre/prices/services/{$id}/price", ['payer' => 'cash', 'amount' => '1', 'from' => $this->today])->assertNotFound();
});

it('refuses in the database a price for the service of another centre', function (): void {
    $id = newService();
    inside($this->hill->id, fn () => ServicePrice::create(['service_id' => $id, 'payer' => Payer::Cash, 'amount_cents' => 1, 'starts_on' => $this->today]));
})->throws(QueryException::class);
