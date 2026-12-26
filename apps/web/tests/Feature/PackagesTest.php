<?php

declare(strict_types=1);

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Messages\HqMessage;
use App\Packages\Invoice;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

const SELLER = '0820000001';
const BUYER = '0821111111';
const HELPER = '0825555555';

function inPackage(Centre $centre, Closure $work): mixed
{
    app()->forgetScopedInstances();

    return app(CentreContext::class)->run($centre->id, $work);
}

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-01-10 09:00', new DateTimeZone('Africa/Johannesburg')));
    hqMember();
    $this->centre = openCentre('Sunrise', BUYER, 'solo-gp');
    inPackage($this->centre, function (): void {
        StaffMember::query()->sole()->update(['status' => 'active', 'roles' => ['centre-owner', 'doctor-and-solo-gp']]);
        $m = app(Team::class)->invite(Phone::from(HELPER), 'Lebo Practice', ['practice-manager'], StaffMember::query()->firstOrFail());
        StaffMember::query()->whereKey($m->id)->update(['status' => 'active']);
    });
    $this->hq = fn () => at($this, SELLER)->from('/hq/x');
    $this->owner = fn () => at($this, BUYER, $this->centre)->from('/centre/package');
    $this->price = fn (string $item, string $price, string $from) => ($this->hq)()->post('/hq/packages/prices', compact('item', 'price', 'from'));
    $this->company = fn (string $vat = '4123456789') => ($this->hq)()->put('/hq/invoices/company', ['name' => 'Example Company', 'address' => 'Pretoria', 'vat' => $vat, 'bank' => 'Example Bank 1']);
    $this->terms = fn (?string $from) => ($this->hq)()->put("/hq/centres/{$this->centre->id}/terms", ['from' => $from]);
    $this->make = function (): void {
        app()->forgetScopedInstances();
        $this->artisan('invoices:make')->assertSuccessful();
    };
});

it('opens and closes a module with the package, on the server too', function (): void {
    ($this->owner)()->get('/centre')->assertInertia(fn (AssertableInertia $p) => $p->where('can.diary', true));
    ($this->hq)()->put('/hq/packages/solo-gp/modules', ['modules' => []])->assertSessionHas('message.kind', 'done');
    ($this->owner)()->get('/centre')->assertInertia(fn (AssertableInertia $p) => $p->where('can.diary', false)->where('visitsToday', null));
    ($this->owner)()->get('/centre/diary')->assertForbidden();
    ($this->owner)()->post('/centre/package/diary/buy')->assertSessionHas('message.title', 'It is open now');
    ($this->owner)()->get('/centre/diary')->assertOk();
});

it('lets the owner buy and stop, and the practice manager only ask', function (): void {
    at($this, HELPER, $this->centre)->post('/centre/package/online/buy')->assertForbidden();
    at($this, HELPER, $this->centre)->post('/centre/package/online/ask')->assertSessionHas('message.kind', 'done');
    ($this->owner)()->get('/centre/package')->assertInertia(fn (AssertableInertia $p) => $p->where('modules.2.state', 'closed')->where('modules.2.wishedBy', 'Lebo Practice')->where('modules.2.price.standard', true));
    ($this->owner)()->put('/centre/settings/connections/online', ['service' => 'test', 'keys' => ['word' => 'yes']])->assertSessionHas('message.text', 'Online payment is not in your package. You can add it under Package.');
    ($this->owner)()->post('/centre/package/online/buy');
    ($this->owner)()->post('/centre/package/online/buy')->assertSessionHas('message.kind', 'stopped');
    ($this->owner)()->put('/centre/settings/connections/online', ['service' => 'test', 'keys' => ['word' => 'yes']])->assertSessionHas('message.kind', 'done');
    ($this->owner)()->post('/centre/package/online/stop')->assertSessionHas('message.text', 'You can use it until 31 Jan 2027. What you wrote in it is kept.');
    ($this->owner)()->get('/centre/package')->assertInertia(fn (AssertableInertia $p) => $p->where('modules.2.state', 'ending')->where('modules.2.wishedBy', null)->has('next.lines', 1));
    // Changed the mind: it goes on without a gap.
    ($this->owner)()->post('/centre/package/online/buy')->assertSessionHas('message.kind', 'done');
    ($this->owner)()->get('/centre/package')->assertInertia(fn (AssertableInertia $p) => $p->where('modules.2.state', 'addon')->has('next.lines', 2));
    ($this->owner)()->post('/centre/package/online/stop');
    $this->travelTo(new DateTimeImmutable('2027-02-01 09:00', new DateTimeZone('Africa/Johannesburg')));
    ($this->owner)()->get('/centre/package')->assertInertia(fn (AssertableInertia $p) => $p->where('modules.2.state', 'closed'));
    // What is not built yet, or is there already, cannot be bought.
    ($this->owner)()->post('/centre/package/claims/buy')->assertSessionHas('message.text', 'This module cannot be sold yet.');
    ($this->owner)()->post('/centre/package/diary/buy')->assertSessionHas('message.text', 'Your package has this already.');
});

it('bills one month once, per doctor, with VAT inside', function (): void {
    ($this->price)('package:solo-gp', '600', '2027-01-10')->assertSessionHas('message.kind', 'done');
    ($this->price)('module:online', '115', '2027-01-10');
    ($this->company)()->assertSessionHas('message.kind', 'done');
    ($this->terms)('2027-02-01');
    ($this->owner)()->put('/centre/package/account', ['name' => 'Dr N Mokoena Inc', 'address' => 'Long Street', 'vat' => '']);
    ($this->owner)()->post('/centre/package/online/buy');
    ($this->make)();
    expect(Invoice::query()->count())->toBe(0);
    // A second doctor comes in, one is only invited, and a nurse is free.
    inPackage($this->centre, function (): void {
        $by = StaffMember::query()->oldest()->firstOrFail();
        foreach ([['0831111111', 'doctor-and-solo-gp', 'active'], ['0832222222', 'doctor-and-solo-gp', 'invited'], ['0833333333', 'nurse', 'active']] as [$phone, $role, $status]) {
            $m = app(Team::class)->invite(Phone::from($phone), "Person {$phone}", [$role], $by);
            StaffMember::query()->whereKey($m->id)->update(['status' => $status]);
        }
    });
    $this->travelTo(new DateTimeImmutable('2027-02-01 09:00', new DateTimeZone('Africa/Johannesburg')));
    ($this->make)();
    ($this->make)();
    $invoice = Invoice::query()->sole();
    expect($invoice->total_cents)->toBe(2 * 60000 + 11500)->and($invoice->vat_cents)->toBe(17152)->and($invoice->number)->toBe(1)->and($invoice->due_day)->toBe('2027-02-15')
        ->and($invoice->details['to']['name'])->toBe('Dr N Mokoena Inc')->and($invoice->details['lines'][0]['units'])->toBe(2)
        ->and((string) DB::table('hq_invoices')->value('details'))->not->toContain('Mokoena')
        ->and(HqMessage::query()->where('template', 'platform_invoice')->count())->toBe(1);
    ($this->owner)()->get("/centre/package/invoices/{$invoice->id}")->assertOk();
    $other = openCentre('Hillside', '0822222222');
    at($this, '0822222222', $other)->get("/centre/package/invoices/{$invoice->id}")->assertNotFound();
});

it('does not bill the month in which an add-on was bought', function (): void {
    ($this->company)();
    ($this->terms)('2027-02-01');
    $this->travelTo(new DateTimeImmutable('2027-02-01 05:00', new DateTimeZone('Africa/Johannesburg')));
    ($this->owner)()->post('/centre/package/online/buy');
    ($this->make)();
    expect(Invoice::query()->sole()->details['lines'])->toHaveCount(1);
});

it('bills the standard price until HQ changes it', function (): void {
    ($this->company)();
    ($this->terms)('2027-01-01');
    ($this->make)();
    expect(Invoice::query()->sole()->total_cents)->toBe(49_900);
    // Somebody pays already, so the first change also needs notice.
    ($this->price)('package:solo-gp', '600', '2027-01-20')->assertSessionHas('message.kind', 'stopped');
    ($this->price)('package:solo-gp', '600', '2027-03-01')->assertSessionHas('message.kind', 'done');
    $this->travelTo(new DateTimeImmutable('2027-03-01 09:00', new DateTimeZone('Africa/Johannesburg')));
    ($this->make)();
    expect(Invoice::query()->where('month', '2027-03-01')->sole()->total_cents)->toBe(60_000);
});

it('warns first, then closes only the add-ons, and opens them when it is paid', function (): void {
    $on = function (string $day): void {
        $this->travelTo(new DateTimeImmutable("{$day} 09:30", new DateTimeZone('Africa/Johannesburg')));
        app()->forgetScopedInstances();
        $this->artisan('invoices:remind')->assertSuccessful();
    };
    $told = fn (): array => HqMessage::query()->whereIn('template', ['invoice_late', 'addons_closed'])->orderBy('created_at')->pluck('template')->all();
    $can = fn (): bool => ($this->owner)()->get('/centre')->viewData('page')['props']['can']['queue'];
    ($this->company)();
    ($this->terms)('2027-01-01');
    ($this->owner)()->post('/centre/package/queue/buy')->assertSessionHas('message.kind', 'done');
    ($this->make)();
    $invoice = Invoice::query()->sole();

    $on('2027-01-24');
    expect($told())->toBe([]);
    $on('2027-01-25');
    $on('2027-01-26');
    expect($told())->toBe(['invoice_late'])->and($can())->toBeTrue();
    ($this->owner)()->get('/centre/package')->assertInertia(fn (AssertableInertia $p) => $p->where('late.closes', '2027-02-08')->where('late.closed', false)->where('late.open', 49_900));
    $on('2027-02-05');
    $on('2027-02-07');
    expect($told())->toBe(['invoice_late', 'invoice_late'])->and($can())->toBeTrue();
    $on('2027-02-08');
    $on('2027-02-09');
    expect($told())->toBe(['invoice_late', 'invoice_late', 'addons_closed'])->and($can())->toBeFalse();
    // The package, the files and the bills go on.
    ($this->owner)()->get('/centre/patients')->assertOk();
    ($this->owner)()->get('/centre/diary')->assertOk();
    ($this->owner)()->get('/centre/queue')->assertForbidden();
    ($this->owner)()->post('/centre/package/online/buy')->assertSessionHas('message.kind', 'stopped');

    // They called: more time.
    ($this->hq)()->put("/hq/centres/{$this->centre->id}/more-time", ['until' => '2027-06-01'])->assertSessionHasErrors('until');
    ($this->hq)()->put("/hq/centres/{$this->centre->id}/more-time", ['until' => '2027-02-20'])->assertSessionHas('message.kind', 'done');
    expect($can())->toBeTrue();
    $on('2027-02-20');
    expect($can())->toBeFalse();

    ($this->hq)()->post("/hq/invoices/{$invoice->id}/payments", ['key' => (string) Str::uuid(), 'amount' => '499', 'day' => '2027-02-20', 'note' => ''])->assertSessionHas('message.kind', 'done');
    expect($can())->toBeTrue();
    ($this->hq)()->put("/hq/centres/{$this->centre->id}/more-time", ['until' => '2027-02-25'])->assertSessionHas('message.kind', 'stopped');
});

it('never closes without a warning, also when nobody ran the scheduler', function (): void {
    ($this->company)();
    ($this->terms)('2027-01-01');
    ($this->owner)()->post('/centre/package/queue/buy');
    ($this->make)();
    $this->travelTo(new DateTimeImmutable('2027-06-01 09:30', new DateTimeZone('Africa/Johannesburg')));
    expect(($this->owner)()->get('/centre')->viewData('page')['props']['can']['queue'])->toBeTrue();
    app()->forgetScopedInstances();
    $this->artisan('invoices:remind');
    ($this->owner)()->get('/centre/package')->assertInertia(fn (AssertableInertia $p) => $p->where('late.closes', '2027-06-15'));
});

it('gives thirty days of notice before a new price', function (): void {
    ($this->price)('package:solo-gp', '600', '2027-01-10')->assertSessionHas('message.kind', 'done');
    ($this->price)('package:solo-gp', '700', '2027-02-01')->assertSessionHas('message.text', 'Choose 9 Feb 2027 or later, so everybody who pays hears of it in time.');
    ($this->price)('package:solo-gp', '700', '2027-03-01')->assertSessionHas('message.kind', 'done');
    ($this->hq)()->get('/hq/packages')->assertInertia(fn (AssertableInertia $p) => $p->where('packages.0.price.cents', 60000)->where('packages.0.price.next.cents', 70000));
    ($this->price)('module:claims', '10', '2027-03-01')->assertSessionHas('message.kind', 'stopped');
    ($this->price)('package:solo-gp', 'abc', '2027-03-01')->assertSessionHasErrors('price');
});

it('writes payments of a centre, undoes them, and takes an invoice back', function (): void {
    ($this->company)('');
    ($this->terms)('2027-01-01');
    ($this->make)();
    $id = Invoice::query()->sole()->id;
    expect(Invoice::query()->sole()->vat_cents)->toBe(0);
    $key = (string) Str::uuid();
    $pay = fn (string $amount, string $day = '2027-01-10', ?string $k = null) => ($this->hq)()->post("/hq/invoices/{$id}/payments", ['key' => $k ?? (string) Str::uuid(), 'amount' => $amount, 'day' => $day]);
    $pay('500')->assertSessionHas('message.kind', 'stopped');
    $pay('100', '2027-01-11')->assertSessionHas('message.kind', 'stopped');
    $pay('100', '2027-01-10', $key)->assertSessionHas('message.kind', 'done');
    $pay('100', '2027-01-10', $key);
    ($this->hq)()->get("/hq/invoices/{$id}")->assertInertia(fn (AssertableInertia $p) => $p->where('invoice.open', 39900)->has('invoice.payments', 1));
    $line = DB::table('hq_invoice_payments')->value('id');
    ($this->hq)()->post("/hq/invoices/{$id}/payments/{$line}/undo", ['reason' => 'Wrong centre'])->assertSessionHas('message.kind', 'done');
    ($this->hq)()->post("/hq/invoices/{$id}/payments/{$line}/undo", ['reason' => 'Again'])->assertSessionHas('message.kind', 'stopped');
    $this->travel(20)->days();
    ($this->hq)()->get('/hq/invoices?open=1')->assertInertia(fn (AssertableInertia $p) => $p->where('numbers.lateCount', 1)->where('invoices.0.state', 'late')->where('invoices.0.centre', 'Sunrise'));
    ($this->hq)()->post("/hq/invoices/{$id}/credit", ['reason' => 'Started later'])->assertSessionHas('message.kind', 'done');
    ($this->hq)()->post("/hq/invoices/{$id}/credit", ['reason' => 'Again'])->assertSessionHas('message.kind', 'stopped');
    ($this->hq)()->get('/hq/invoices')->assertInertia(fn (AssertableInertia $p) => $p->where('numbers.lateCount', 0)->where('invoices.0.state', 'cancelled'));
    // Taken back: the same month can be billed again, correctly.
    ($this->make)();
    expect(Invoice::query()->whereNull('corrects_id')->count())->toBe(2)->and(Invoice::query()->orderBy('number')->pluck('number')->all())->toBe([1, 2, 3]);
});

it('changes a package only when the people fit', function (): void {
    $put = fn (string $package) => ($this->hq)()->put("/hq/centres/{$this->centre->id}/package", ['package' => $package]);
    $put('diagnostics')->assertSessionHas('message.kind', 'stopped');
    $put('hospital')->assertSessionHas('message.kind', 'done');
    ($this->hq)()->get("/hq/centres/{$this->centre->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('next.missing', 'The number of beds is missing.'));
    ($this->hq)()->put("/hq/centres/{$this->centre->id}/terms", ['from' => '2027-02-01', 'beds' => 40]);
    $page = ($this->hq)()->get("/hq/centres/{$this->centre->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('next.lines.0.units', 40));
    // HQ sees numbers, no people.
    expect((string) $page->getContent())->not->toContain('Lebo');
});

it('keeps HQ money for the right people', function (): void {
    hqMember('hq-sales', '0820000002');
    hqMember('hq-finance', '0820000003');
    foreach (['/hq/packages', '/hq/invoices', "/hq/centres/{$this->centre->id}"] as $path) {
        at($this, '0820000002')->get($path)->assertForbidden();
        at($this, '0820000003')->get($path)->assertOk();
    }
    at($this, '0820000003')->post('/hq/packages/prices', ['item' => 'package:centre', 'price' => '1', 'from' => '2027-01-10'])->assertForbidden();
    at($this, '0820000003')->put('/hq/invoices/company', [])->assertForbidden();
    at($this, BUYER)->get('/hq/invoices')->assertNotFound();
});

it('lets the database refuse a change of an invoice', function (): void {
    ($this->company)();
    ($this->terms)('2027-01-01');
    ($this->make)();
    DB::table('hq_invoices')->update(['total_cents' => 1]);
})->throws(QueryException::class, 'permission denied');

it('writes money that a centre paid twice, says what to give back, and never gives it back twice', function (): void {
    ($this->company)('');
    ($this->terms)('2027-01-01');
    ($this->make)();
    $id = Invoice::query()->sole()->id;
    $send = fn (string $what, string $amount, array $more = []) => ($this->hq)()->post("/hq/invoices/{$id}/{$what}", ['key' => (string) Str::uuid(), 'amount' => $amount, 'day' => '2027-01-10', ...$more]);
    $send('payments', '499')->assertSessionHas('message.kind', 'done');
    $send('back', '1')->assertSessionHas('message.kind', 'stopped');
    $send('payments', '499')->assertSessionHas('message.kind', 'stopped');
    $send('payments', '499', ['more' => true])->assertSessionHas('message.kind', 'done');
    ($this->hq)()->get("/hq/invoices/{$id}")->assertInertia(fn (AssertableInertia $p) => $p->where('invoice.open', -49900)->where('invoice.state', 'give_back'));
    // It stays under "open" however old it is. Before, it was gone from the list after six months.
    $this->travel(8)->months();
    app()->forgetScopedInstances();
    ($this->hq)()->get('/hq/invoices?open=1')->assertInertia(fn (AssertableInertia $p) => $p->where('invoices.0.state', 'give_back')->where('numbers.owed', 49900)->where('numbers.open', 0));
    $send('back', '500')->assertSessionHas('message.kind', 'stopped');
    $send('back', '100')->assertSessionHas('message.kind', 'done');
    // Undoing the payment now would send the same money a second time.
    $line = DB::table('hq_invoice_payments')->where('amount_cents', '>', 0)->value('id');
    ($this->hq)()->post("/hq/invoices/{$id}/payments/{$line}/undo", ['reason' => 'x'])->assertSessionHas('message.kind', 'stopped');
    $send('back', '399')->assertSessionHas('message.kind', 'done');
    $send('back', '1')->assertSessionHas('message.kind', 'stopped');
});

it('checks the money of HQ: invoices that are missing, late, paid twice or to give back', function (): void {
    $turn = function (string $state): void {
        Update::query()->updateOrCreate(['key' => 'money_check'], ['state' => $state, 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        app()->forgetScopedInstances();
    };
    $turn('done');
    $check = fn (): array => ($this->hq)()->get('/hq/invoices/check')->assertOk()->viewData('page')['props']['check'];
    $counts = fn (): array => array_column($check()['parts'], 'count', 'key');
    ($this->company)();
    ($this->terms)('2027-01-01');
    expect($counts())->toBe(['billed' => 1, 'back' => 0, 'twice' => 0, 'late' => 0, 'sums' => 0]);
    ($this->make)();
    expect($check())->toMatchArray(['open' => 0]);
    $id = Invoice::query()->sole()->id;

    foreach ([1, 2] as $_) {
        ($this->hq)()->post("/hq/invoices/{$id}/payments", ['key' => (string) Str::uuid(), 'amount' => '100', 'day' => '2027-01-10']);
    }

    expect($counts())->toMatchArray(['twice' => 1, 'late' => 0]);
    $this->travel(20)->days();
    app()->forgetScopedInstances();
    $now = $check();
    expect(array_column($now['parts'], 'count', 'key'))->toMatchArray(['late' => 1, 'twice' => 1])->and($now['numbers'])->toMatchArray(['open' => 29900, 'late' => 29900, 'lateCount' => 1])->and(array_column($now['ages'], 'value'))->toBe([0, 29900, 0, 0])
        ->and($now['months'][0])->toMatchArray(['title' => 'Jan 2027', 'billed' => 49900, 'credited' => 0, 'vat' => 6509, 'paid' => 20000]);
    ($this->hq)()->post("/hq/invoices/{$id}/credit", ['reason' => 'Wrong']);
    $now = $check();
    expect(array_column($now['parts'], 'count', 'key'))->toMatchArray(['back' => 1, 'late' => 0, 'billed' => 1])->and($now['months'][0])->toMatchArray(['credited' => 49900, 'vat' => 0]);
    // The file has the same numbers, line by line.
    $file = ($this->hq)()->get('/hq/invoices/check/file')->assertOk()->getContent();
    expect($file)->toContain('"Credit note"')->toContain('"-499.00"')->toContain('"-65.09"');
    $turn('off');
    ($this->hq)()->get('/hq/invoices/check')->assertNotFound();
    ($this->hq)()->get('/hq/invoices/check/file')->assertNotFound();
    $turn('done');
    HqMember::query()->update(['role' => 'hq-sales']);
    app()->forgetScopedInstances();
    ($this->hq)()->get('/hq/invoices/check')->assertForbidden();
    HqMember::query()->update(['role' => 'hq-finance']);
    app()->forgetScopedInstances();
    ($this->hq)()->get('/hq/invoices/check')->assertOk();
});
