<?php

declare(strict_types=1);

use App\Bills\Bill;
use App\Bills\Payment;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Connections\CentreConnection;
use App\Connections\HqConnection;
use App\Connections\SendFailed;
use App\Connections\Services\Paystack;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Online\OnlinePayment;
use App\Online\Refund;
use App\Tenancy\CentreContext;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as Call;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

const PATRON = '0821111111';
const FRONT = '0823333333';
const PAYKEYS = ['secret_key' => 'sk_test_centre', 'email' => 'desk@sunrise.example', 'signing_secret' => 'whsec_abc'];

function inOnline(Centre $centre, Closure $work): mixed
{
    app()->forgetScopedInstances();

    return app(CentreContext::class)->run($centre->id, $work);
}

/** What Paystack says about our payment. Amounts are of the fourth bill: R560 open. */
function paystackSays(string $status = 'success', int $amount = 56000, string $currency = 'ZAR'): void
{
    Http::fake([
        'api.paystack.co/transaction/initialize' => fn (Call $c) => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/abc', 'reference' => $c['reference']]]),
        'api.paystack.co/transaction/verify/*' => fn (Call $c) => Http::response(['status' => true, 'data' => ['status' => $status, 'reference' => basename($c->url()), 'amount' => $amount, 'currency' => $currency]]),
    ]);
}

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->artisan('demo:centre', ['phone' => PATRON]);
    $this->centre = Centre::query()->sole();
    [$this->bill, $this->hook] = inOnline($this->centre, function (): array {
        app(Team::class)->invite(Phone::from(FRONT), 'Zanele Dube', ['receptionist'], StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->isOwner()));

        return [Bill::query()->where('number', 4)->sole()->id, CentreConnection::create(['kind' => 'online', 'service' => 'paystack', 'keys' => PAYKEYS, 'active' => true, 'test_ok' => true])->id];
    });
    $this->link = function (string $who = FRONT): string {
        $answer = at($this, $who, $this->centre)->post("/centre/bills/{$this->bill}/pay-link");

        return (string) parse_url($answer->getSession()->get('payLink')['address'], PHP_URL_PATH);
    };
    $this->guest = function () {
        app()->forgetScopedInstances();
        auth()->guard('web')->logout();

        return $this;
    };
    $this->payments = fn (): array => inOnline($this->centre, fn (): array => Payment::query()->where('bill_id', $this->bill)->orderBy('number')->pluck('amount_cents')->all());
    $this->try = fn (): OnlinePayment => inOnline($this->centre, fn (): OnlinePayment => OnlinePayment::query()->latest('id')->firstOrFail());
    $this->call2 = function (string $body, array $headers) {
        app()->forgetScopedInstances();

        return $this->call('POST', "/api/hooks/payments/{$this->centre->id}/{$this->hook}", [], [], [], [...collect($headers)->mapWithKeys(fn ($v, $k) => ["HTTP_{$k}" => $v])->all(), 'CONTENT_TYPE' => 'application/json'], $body);
    };
    $this->paid = function (): string {
        paystackSays();
        ($this->guest)()->post(($this->link)());
        ($this->guest)();
        $id = ($this->try)()->id;
        $body = json_encode(['event' => 'charge.success', 'data' => ['reference' => $id]]);
        ($this->call2)($body, ['x-paystack-signature' => hash_hmac('sha512', $body, 'sk_test_centre')])->assertOk();

        return $id;
    };
});

it('shows a stranger only the centre and the amount', function (): void {
    $path = ($this->link)();
    $page = ($this->guest)()->get($path)->assertOk()->assertHeader('X-Robots-Tag', 'noindex')->assertInertia(fn (AssertableInertia $p) => $p->component('Pay')->where('bill.centre', 'Sunrise Medical Centre')->where('bill.open', 56000)->where('bill.possible', true)->where('bill.practice', true));
    expect((string) $page->getContent())->not->toContain('Patel')->not->toContain('Ayesha')->not->toContain('Doctor visit')->not->toContain($this->bill);
    ($this->guest)()->get('/pay/'.Str::random(24))->assertNotFound();
    // The database holds no link that works.
    expect(json_encode(DB::table('pay_links')->get()))->not->toContain(basename($path));
    $this->travel(61)->days();
    ($this->guest)()->get($path)->assertNotFound();
});

it('sends the patient to the service and tells it nothing about the patient', function (): void {
    paystackSays('ongoing');
    $path = ($this->link)();
    ($this->guest)()->post($path)->assertRedirect('https://checkout.paystack.com/abc');
    Http::assertSent(fn (Call $c): bool => $c['amount'] === 56000 && $c['currency'] === 'ZAR' && $c['email'] === 'desk@sunrise.example' && ! str_contains($c->body(), 'Patel') && $c->hasHeader('Authorization', 'Bearer sk_test_centre') && ! isset($c['subaccount'], $c['split_code']));
    // A second tap opens the same page.
    ($this->guest)()->post($path)->assertRedirect('https://checkout.paystack.com/abc');
    expect(inOnline($this->centre, fn () => OnlinePayment::query()->count()))->toBe(1);
});

it('writes a payment once, whoever tells it first and how often', function (): void {
    $id = ($this->paid)();
    $body = json_encode(['event' => 'charge.success', 'data' => ['reference' => $id]]);
    ($this->call2)($body, ['x-paystack-signature' => hash_hmac('sha512', $body, 'sk_test_centre')])->assertOk();
    app()->forgetScopedInstances();
    $this->artisan('payments:watch');
    expect(($this->payments)())->toBe([56000]);
    $row = inOnline($this->centre, fn () => Payment::query()->where('bill_id', $this->bill)->sole());
    expect($row->way->value)->toBe('online')->and($row->received_by)->toBeNull()->and($row->drawer_id)->toBeNull();
    at($this, FRONT, $this->centre)->get("/centre/bills/{$this->bill}")->assertInertia(fn (AssertableInertia $p) => $p->where('bill.state', 'paid')->where('bill.payments.0.by', 'Payment service')->where('bill.online.possible', false));
});

it('believes only the service, not a call or a browser', function (): void {
    paystackSays('abandoned');
    $path = ($this->link)();
    ($this->guest)()->post($path);
    $id = ($this->try)()->id;
    $body = json_encode(['event' => 'charge.success', 'data' => ['reference' => $id, 'status' => 'success', 'amount' => 56000]]);
    ($this->call2)($body, [])->assertForbidden();
    ($this->call2)($body, ['x-paystack-signature' => hash_hmac('sha512', $body, 'other key')])->assertForbidden();
    // Signed, but the service itself says it is not paid.
    ($this->call2)($body, ['x-paystack-signature' => hash_hmac('sha512', $body, 'sk_test_centre')])->assertOk();
    ($this->guest)()->get("{$path}?back=1&status=success")->assertInertia(fn (AssertableInertia $p) => $p->where('bill.open', 56000)->where('bill.waits', true));
    expect(($this->payments)())->toBe([]);
});

it('checks the new signature with its time', function (): void {
    $service = new Paystack;
    $sign = fn (int $time, string $secret): array => ['paystack-signature' => "t={$time},v1=whk_1:".hash_hmac('sha512', "{$time}.{}", $secret)];
    $now = now()->getTimestamp();
    expect($service->isSigned(PAYKEYS, '{}', $sign($now, 'whsec_abc')))->toBeTrue()
        ->and($service->isSigned(PAYKEYS, '{}', $sign($now - 400, 'whsec_abc')))->toBeFalse()
        ->and($service->isSigned(PAYKEYS, '{}', $sign($now, 'whsec_no')))->toBeFalse()
        ->and($service->isSigned([...PAYKEYS, 'signing_secret' => ''], '{}', $sign($now, '')))->toBeFalse()
        ->and($service->isSigned(PAYKEYS, '{}', []))->toBeFalse();
});

it('asks the service to call again when it cannot answer', function (): void {
    paystackSays('ongoing');
    ($this->guest)()->post(($this->link)());
    $id = ($this->try)()->id;
    $body = json_encode(['data' => ['reference' => $id]]);
    Http::swap(new Factory);
    Http::fake(['*' => Http::response('', 500)]);
    ($this->call2)($body, ['x-paystack-signature' => hash_hmac('sha512', $body, 'sk_test_centre')])->assertStatus(503);
});

it('writes money that came although the bill was paid in the meantime', function (): void {
    paystackSays();
    ($this->guest)()->post(($this->link)());
    at($this, FRONT, $this->centre)->post("/centre/bills/{$this->bill}/payments", ['key' => (string) Str::uuid(), 'way' => 'card', 'amount' => '560'])->assertSessionHas('message.kind', 'done');
    $this->travel(3)->minutes();
    app()->forgetScopedInstances();
    $this->artisan('payments:watch');
    expect(($this->payments)())->toBe([56000, 56000]);
    at($this, FRONT, $this->centre)->get("/centre/bills/{$this->bill}")->assertInertia(fn (AssertableInertia $p) => $p->where('bill.state', 'give_back'));
});

it('finds a payment without any call, and stops asking after a day', function (): void {
    paystackSays('ongoing');
    ($this->guest)()->post(($this->link)());
    $this->travel(25)->hours();
    app()->forgetScopedInstances();
    $this->artisan('payments:watch');
    expect(($this->try)()->state)->toBe('ended');
});

it('refuses an answer in another currency or about another payment', function (): void {
    paystackSays('success', 56000, 'NGN');
    ($this->guest)()->post(($this->link)());
    $this->travel(3)->minutes();
    app()->forgetScopedInstances();
    $this->artisan('payments:watch');
    expect(($this->payments)())->toBe([]);
    Http::swap(new Factory);
    Http::fake(['*' => Http::response(['status' => true, 'data' => ['status' => 'success', 'reference' => 'other', 'amount' => 1]])]);
    expect(fn () => (new Paystack)->look(PAYKEYS, 'mine'))->toThrow(SendFailed::class);
});

it('sends nobody to a page that is not of the service', function (): void {
    Http::fake(['*' => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://paystack.com.evil.example/x']])]);
    ($this->guest)()->from('/x')->post(($this->link)())->assertSessionHas('message.kind', 'stopped');
});

it('gives money back after a yes, once, and never more than was paid', function (): void {
    $id = ($this->paid)();
    $url = "/centre/bills/{$this->bill}/online/{$id}/back";
    $ask = fn (array $change = [], string $who = FRONT) => at($this, $who, $this->centre)->from('/x')->post($url, ['key' => (string) Str::uuid(), 'amount' => '300', 'reason' => 'Paid too much', ...$change]);
    $ask(['amount' => '561'])->assertSessionHas('message.kind', 'stopped');
    $ask(['reason' => ''])->assertSessionHasErrors('reason');
    $ask()->assertSessionHas('message.title', 'Sent for a yes');
    // What waits counts already.
    $ask()->assertSessionHas('message.text', 'Type an amount up to R260. That is what can still be given back.');
    $refund = inOnline($this->centre, fn () => Refund::query()->sole());
    at($this, FRONT, $this->centre)->post("/centre/refunds/{$refund->id}", ['yes' => true])->assertForbidden();
    expect($refund->accepted_at)->toBeNull();

    Http::swap(new Factory);
    Http::fake(fn (Call $c) => $c->method() === 'POST' ? Http::response(['status' => true, 'data' => []]) : Http::response(['status' => true, 'data' => [['status' => 'pending', 'amount' => 30000]]]));
    at($this, PATRON, $this->centre)->get('/centre/bills')->assertInertia(fn (AssertableInertia $p) => $p->where('refunds.0.amount', 30000)->where('refunds.0.asker', 'Zanele Dube'));
    at($this, PATRON, $this->centre)->post("/centre/refunds/{$refund->id}", ['yes' => true])->assertSessionHas('message.title', 'The money goes back');
    at($this, PATRON, $this->centre)->post("/centre/refunds/{$refund->id}", ['yes' => true])->assertSessionHas('message.kind', 'stopped');
    Http::assertSent(fn (Call $c): bool => $c->method() === 'POST' && $c['transaction'] === $id && $c['reference'] === $refund->id && $c['amount'] === 30000);
    // On its way: the bill changes when the money really went back.
    expect(($this->payments)())->toBe([56000]);

    Http::swap(new Factory);
    Http::fake(['*' => Http::response(['status' => true, 'data' => [['status' => 'processed', 'amount' => 30000]]])]);
    foreach ([1, 2] as $_) {
        app()->forgetScopedInstances();
        $this->artisan('payments:watch');
    }
    expect(($this->payments)())->toBe([56000, -30000])->and(inOnline($this->centre, fn () => Refund::query()->sole()->state))->toBe('done');
    Http::assertNotSent(fn (Call $c): bool => $c->method() === 'POST');
});

it('tries a refund again with the same number when the service was down', function (): void {
    $id = ($this->paid)();
    Http::swap(new Factory);
    Http::fake(['*' => Http::response('', 503)]);
    at($this, PATRON, $this->centre)->post("/centre/bills/{$this->bill}/online/{$id}/back", ['key' => (string) Str::uuid(), 'amount' => '560', 'reason' => 'Twice'])->assertSessionHas('message.title', 'The money goes back');
    expect(inOnline($this->centre, fn () => Refund::query()->sole()))->state->toBe('sent')->accepted_at->toBeNull();
    Http::swap(new Factory);
    // The first call did arrive after all: the service knows the number.
    Http::fake(fn (Call $c) => $c->method() === 'POST' ? Http::response(['status' => false], 409) : Http::response(['status' => true, 'data' => [['status' => 'failed', 'amount' => 56000]]]));
    app()->forgetScopedInstances();
    $this->artisan('payments:watch');
    expect(inOnline($this->centre, fn () => Refund::query()->sole()))->state->toBe('failed')->and(($this->payments)())->toBe([56000]);
});

it('does not let anybody write or undo an online payment by hand', function (): void {
    at($this, FRONT, $this->centre)->post("/centre/bills/{$this->bill}/payments", ['key' => (string) Str::uuid(), 'way' => 'online', 'amount' => '560'])->assertSessionHasErrors('way');
    ($this->paid)();
    $line = inOnline($this->centre, fn () => Payment::query()->where('bill_id', $this->bill)->sole()->id);
    at($this, PATRON, $this->centre)->from('/x')->post("/centre/bills/{$this->bill}/payments/{$line}/undo", ['reason' => 'x'])->assertSessionHas('message.text', 'An online payment is given back through the payment service.');
});

it('puts the link into the message, and leaves it out without a service', function (): void {
    at($this, FRONT, $this->centre)->post("/centre/bills/{$this->bill}/send");
    [$template, $values] = inOnline($this->centre, function (): array {
        $sent = CentreMessage::query()->latest('id')->firstOrFail();

        return [$sent->template, $sent->values];
    });
    expect($template)->toBe('bill_pay')->and($values['link'])->toMatch('#/pay/[A-Za-z0-9]{24}$#');
    inOnline($this->centre, fn () => CentreConnection::query()->where('kind', 'online')->update(['active' => false]));
    $this->travel(6)->minutes();
    at($this, FRONT, $this->centre)->post("/centre/bills/{$this->bill}/send");
    expect(inOnline($this->centre, fn () => CentreMessage::query()->latest('id')->firstOrFail()->template))->toBe('bill');
    at($this, FRONT, $this->centre)->from('/x')->post("/centre/bills/{$this->bill}/pay-link")->assertSessionHas('message.kind', 'stopped');
});

it('never takes money of patients through HQ', function (): void {
    hqMember(phone: '0820000008');
    HqConnection::create(['kind' => 'online', 'service' => 'paystack', 'keys' => PAYKEYS, 'active' => true, 'shared' => true, 'test_ok' => true]);
    inOnline($this->centre, fn () => CentreConnection::query()->where('kind', 'online')->update(['active' => false]));
    at($this, FRONT, $this->centre)->from('/x')->post("/centre/bills/{$this->bill}/pay-link")->assertSessionHas('message.kind', 'stopped');
    at($this, '0820000008')->put('/hq/settings/connections/online', ['service' => 'paystack', 'keys' => PAYKEYS])->assertNotFound();
});

it('connects and tests a payment service without moving money', function (): void {
    $save = fn (array $keys) => at($this, PATRON, $this->centre)->from('/x')->put('/centre/settings/connections/online', ['service' => 'paystack', 'keys' => $keys]);
    inOnline($this->centre, fn () => CentreConnection::query()->where('kind', 'online')->delete());
    $save(['secret_key' => 'sk_live_1'])->assertSessionHas('message.text', 'Fill in: Email of the centre for receipts.');
    $save(['secret_key' => 'sk_live_1', 'email' => 'a@b.example'])->assertSessionHas('message.kind', 'done');
    // Before the test nobody can pay.
    at($this, FRONT, $this->centre)->get("/centre/bills/{$this->bill}")->assertInertia(fn (AssertableInertia $p) => $p->where('bill.online.possible', false));
    Http::fake(['api.paystack.co/transaction?*' => Http::sequence()->push('', 401)->push(['status' => true, 'data' => []])]);
    at($this, PATRON, $this->centre)->post('/centre/settings/connections/online/test')->assertSessionHas('message.text', 'The service does not accept the keys. Check them.');
    at($this, PATRON, $this->centre)->post('/centre/settings/connections/online/test')->assertSessionHas('message.title', 'It works');
    Http::assertNotSent(fn (Call $c): bool => $c->method() !== 'GET');
    $page = at($this, PATRON, $this->centre)->get('/centre/settings')->assertInertia(fn (AssertableInertia $p) => $p->where('connections.3.connected.practice', false));
    expect((string) $page->getContent())->not->toContain('sk_live_1');
});

it('does not find a payment of another centre', function (): void {
    $id = ($this->paid)();
    $other = openCentre('Hillside', '0822222222');
    at($this, '0822222222', $other)->post("/centre/bills/{$this->bill}/online/{$id}/back", ['key' => (string) Str::uuid(), 'amount' => '1', 'reason' => 'x'])->assertNotFound();
    at($this, '0822222222', $other)->post("/centre/bills/{$this->bill}/pay-link")->assertNotFound();
});
