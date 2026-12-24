<?php

declare(strict_types=1);

use App\Activity\Activity;
use App\Bills\Bill;
use App\Bills\DiscountRequest;
use App\Bills\Payment;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Prices\Service;
use App\Tenancy\CentreContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

const BOSS = '0821111111';
const DESK = '0823333333';

/** Work inside a centre, as a new request. */
function inBills(Centre $centre, Closure $work): mixed
{
    app()->forgetScopedInstances();

    return app(CentreContext::class)->run($centre->id, $work);
}

beforeEach(function (): void {
    $this->artisan('demo:centre', ['phone' => BOSS]);
    $this->centre = Centre::query()->sole();
    [$this->patient, $this->visit, $this->shot] = inBills($this->centre, function (): array {
        app(Team::class)->invite(Phone::from(DESK), 'Zanele Dube', ['receptionist'], StaffMember::query()->oldest()->firstOrFail());

        return [Patient::query()->where('file_number', 5)->sole()->id, Service::query()->where('name', 'Doctor visit')->sole()->id, Service::query()->where('name', 'Injection')->sole()->id];
    });
    $this->start = inBills($this->centre, fn () => [Bill::query()->count(), Payment::query()->count()]);
    $this->order = fn (array $change = []): array => ['key' => (string) Str::uuid(), 'payer' => 'cash', 'lines' => [['service' => $this->visit, 'quantity' => 1], ['service' => $this->shot, 'quantity' => 2]], 'expected' => 82000, ...$change];
    $this->bill = function (array $change = [], string $who = DESK) {
        at($this, $who, $this->centre)->post("/centre/patients/{$this->patient}/bill", ($this->order)($change))->assertSessionHas('message.kind', 'done');

        return inBills($this->centre, fn () => Bill::query()->latest('number')->firstOrFail()->id);
    };
});

it('makes a bill from the price list and takes payments until it is paid', function (): void {
    $id = ($this->bill)();
    $pay = fn (string $amount, string $way) => at($this, DESK, $this->centre)->post("/centre/bills/{$id}/payments", ['key' => (string) Str::uuid(), 'way' => $way, 'amount' => $amount]);

    $pay('300', 'cash')->assertSessionHas('message.kind', 'done');
    $this->get("/centre/bills/{$id}")->assertInertia(fn (AssertableInertia $p) => $p->where('bill.total', 82000)->where('bill.open', 52000)->where('bill.state', 'part')->where('bill.details.centre', 'Sunrise Medical Centre')->where('bill.lines.1.amount', 30000)->where('bill.vat', 0));
    $pay('600', 'card')->assertSessionHas('message.kind', 'stopped');
    $pay('520', 'card')->assertSessionHas('message.kind', 'done');
    $pay('1', 'cash')->assertSessionHas('message.text', 'Nothing is open on this bill.');
    $this->get("/centre/bills/{$id}")->assertInertia(fn (AssertableInertia $p) => $p->where('bill.state', 'paid')->has('bill.payments', 2));
});

it('makes one bill and one payment, also after a second tap', function (): void {
    $order = ($this->order)();
    $url = "/centre/patients/{$this->patient}/bill";
    at($this, DESK, $this->centre)->post($url, $order);
    at($this, DESK, $this->centre)->post($url, $order)->assertSessionHas('message.kind', 'done');
    $id = inBills($this->centre, fn () => Bill::query()->latest('number')->firstOrFail()->id);
    $payment = ['key' => (string) Str::uuid(), 'way' => 'cash', 'amount' => '100'];
    at($this, DESK, $this->centre)->post("/centre/bills/{$id}/payments", $payment);
    at($this, DESK, $this->centre)->post("/centre/bills/{$id}/payments", $payment);
    expect(inBills($this->centre, fn () => [Bill::query()->count(), Payment::query()->count()]))->toBe([$this->start[0] + 1, $this->start[1] + 1]);
});

it('works out the VAT per line after the discount, and needs the address of the centre', function (): void {
    at($this, BOSS, $this->centre)->put('/centre/prices/vat', ['registered' => true, 'number' => '4123456789']);
    at($this, BOSS, $this->centre)->post("/centre/patients/{$this->patient}/bill", ($this->order)())->assertSessionHas('message.kind', 'stopped');
    at($this, BOSS, $this->centre)->put('/centre/bills/settings', ['address' => '12 Long Street, Pretoria', 'bank' => 'Test Bank 123', 'percent' => '0'])->assertSessionHas('message.kind', 'done');
    $id = ($this->bill)(['discount' => '10%', 'reason' => 'Pensioner', 'expected' => 73800], BOSS);
    $this->get("/centre/bills/{$id}/paper")->assertInertia(fn (AssertableInertia $p) => $p
        ->where('bill.discount', 8200)->where('bill.lines.0.amount', 46800)->where('bill.lines.0.vat', 6104)->where('bill.lines.1.vat', 3522)->where('bill.vat', 9626)
        ->where('bill.details.vatNumber', '4123456789')->where('bill.details.address', '12 Long Street, Pretoria')->where('bill.details.discountReason', 'Pensioner'));
});

it('asks for the address of the patient on a big bill with VAT', function (): void {
    at($this, BOSS, $this->centre)->put('/centre/prices/vat', ['registered' => true, 'number' => '4123456789']);
    at($this, BOSS, $this->centre)->put('/centre/bills/settings', ['address' => '12 Long Street', 'percent' => '0']);
    $big = ($this->order)(['lines' => [['service' => $this->visit, 'quantity' => 10]], 'expected' => 520000]);
    at($this, BOSS, $this->centre)->post("/centre/patients/{$this->patient}/bill", $big)->assertSessionHas('message.kind', 'stopped');
    at($this, BOSS, $this->centre)->post("/centre/patients/{$this->patient}/bill", [...$big, 'bill_to' => '4 Main Road'])->assertSessionHas('message.kind', 'done');
});

it('keeps a discount of reception waiting until the owner says yes', function (): void {
    $order = ($this->order)(['discount' => '50', 'reason' => 'Waited long', 'expected' => 77000]);
    at($this, DESK, $this->centre)->post("/centre/patients/{$this->patient}/bill", $order)->assertRedirect('/centre/bills');
    [$bills, $request] = inBills($this->centre, fn () => [Bill::query()->count(), DiscountRequest::query()->where('key', $order['key'])->sole()->id]);
    expect($bills)->toBe($this->start[0]);
    at($this, DESK, $this->centre)->post("/centre/discounts/{$request}", ['yes' => true])->assertForbidden();
    at($this, BOSS, $this->centre)->post("/centre/discounts/{$request}", ['yes' => true])->assertSessionHas('message.kind', 'done');
    at($this, BOSS, $this->centre)->post("/centre/discounts/{$request}", ['yes' => true])->assertSessionHas('message.kind', 'stopped');
    expect(inBills($this->centre, fn () => Bill::query()->latest('number')->firstOrFail()->only(['total_cents', 'discount_cents'])))->toBe(['total_cents' => 77000, 'discount_cents' => 5000])
        ->and(inBills($this->centre, fn () => Bill::query()->latest('number')->firstOrFail()->details['madeBy']))->toBe('Zanele Dube');
});

it('makes no bill after a no, and lets reception give a small discount within the limit', function (): void {
    $order = ($this->order)(['discount' => '10%', 'reason' => 'Pensioner', 'expected' => 73800]);
    at($this, DESK, $this->centre)->post("/centre/patients/{$this->patient}/bill", $order);
    $request = inBills($this->centre, fn () => DiscountRequest::query()->where('key', $order['key'])->sole()->id);
    at($this, BOSS, $this->centre)->post("/centre/discounts/{$request}", ['yes' => false])->assertSessionHas('message.title', 'You said no');
    expect(inBills($this->centre, fn () => Bill::query()->count()))->toBe($this->start[0]);
    at($this, BOSS, $this->centre)->put('/centre/bills/settings', ['percent' => '10']);
    ($this->bill)(['discount' => '10%', 'reason' => 'Pensioner', 'expected' => 73800]);
    expect(inBills($this->centre, fn () => Bill::query()->count()))->toBe($this->start[0] + 1);
});

it('refuses a wrong total, a discount without a reason and a service without a price', function (): void {
    $try = fn (array $change) => at($this, BOSS, $this->centre)->post("/centre/patients/{$this->patient}/bill", ($this->order)($change))->assertSessionHas('message.kind', 'stopped');
    $try(['expected' => 1]);
    $try(['discount' => '50', 'expected' => 77000]);
    $report = inBills($this->centre, fn () => Service::query()->where('name', 'Medical report')->sole()->id);
    $try(['lines' => [['service' => $report, 'quantity' => 1]], 'expected' => 0]);
});

it('cancels a bill with a credit note, and gives money back by undoing the payment', function (): void {
    $id = ($this->bill)();
    at($this, DESK, $this->centre)->post("/centre/bills/{$id}/payments", ['key' => (string) Str::uuid(), 'way' => 'cash', 'amount' => '820']);
    at($this, DESK, $this->centre)->post("/centre/bills/{$id}/cancel", ['reason' => 'Wrong patient'])->assertForbidden();
    at($this, BOSS, $this->centre)->post("/centre/bills/{$id}/cancel", ['reason' => 'Wrong patient'])->assertSessionHas('message.kind', 'done');
    at($this, BOSS, $this->centre)->post("/centre/bills/{$id}/cancel", ['reason' => 'Again'])->assertSessionHas('message.kind', 'stopped');
    $payment = null;
    $this->get("/centre/bills/{$id}")->assertInertia(function (AssertableInertia $p) use (&$payment): void {
        $payment = $p->toArray()['props']['bill']['payments'][0]['id'];
        $p->where('bill.state', 'give_back')->where('bill.open', -82000)->where('bill.creditNote.reason', 'Wrong patient');
    });
    at($this, BOSS, $this->centre)->post("/centre/bills/{$id}/payments/{$payment}/undo", ['reason' => 'Money given back'])->assertSessionHas('message.kind', 'done');
    at($this, BOSS, $this->centre)->post("/centre/bills/{$id}/payments/{$payment}/undo", ['reason' => 'Again'])->assertSessionHas('message.kind', 'stopped');
    $this->get("/centre/bills/{$id}")->assertInertia(fn (AssertableInertia $p) => $p->where('bill.state', 'cancelled')->where('bill.open', 0)->where('bill.total', 82000));
});

it('cannot change a bill or a payment, not even in the database', function (string $table): void {
    ($this->bill)();
    inBills($this->centre, fn () => DB::table($table)->update(['centre_id' => $this->centre->id]));
})->with(['bills', 'bill_lines', 'payments'])->throws(QueryException::class, 'permission denied');

it('locks names, services and bank details', function (): void {
    at($this, BOSS, $this->centre)->put('/centre/bills/settings', ['address' => 'x', 'bank' => 'Secret Bank 998877', 'percent' => '0']);
    ($this->bill)();
    $rows = json_encode(inBills($this->centre, fn () => [DB::table('bills')->get(), DB::table('bill_lines')->get(), DB::table('bill_settings')->get(), DB::table('discount_requests')->get()]));
    expect($rows)->not->toContain('Dlamini')->not->toContain('Doctor visit')->not->toContain('998877');
});

it('keeps bills of two centres apart', function (): void {
    $id = ($this->bill)();
    $other = openCentre('Hillside', '0822222222');
    at($this, '0822222222', $other)->get("/centre/bills/{$id}")->assertNotFound();
    at($this, '0822222222', $other)->post("/centre/bills/{$id}/payments", ['key' => (string) Str::uuid(), 'way' => 'cash', 'amount' => '1'])->assertNotFound();
    at($this, '0822222222', $other)->post("/centre/patients/{$this->patient}/bill", ($this->order)())->assertNotFound();
});

it('lets each role do only its part', function (string $role, int $see, int $make): void {
    inBills($this->centre, fn () => app(Team::class)->invite(Phone::from('0824444444'), 'Somebody', [$role], StaffMember::query()->oldest()->firstOrFail()));
    at($this, '0824444444', $this->centre)->get('/centre/bills')->assertStatus($see);
    at($this, '0824444444', $this->centre)->get("/centre/patients/{$this->patient}/bill")->assertStatus($make);
    at($this, '0824444444', $this->centre)->put('/centre/bills/settings', ['percent' => '50'])->assertForbidden();
})->with([['billing-and-claims', 200, 200], ['centre-finance', 200, 403], ['nurse', 403, 403], ['practice-manager', 200, 200]]);

it('shows the money of today, and the log tells every step', function (): void {
    $before = null;
    at($this, BOSS, $this->centre)->get('/centre/bills')->assertInertia(function (AssertableInertia $p) use (&$before): void {
        $before = $p->toArray()['props']['numbers'];
    });
    $id = ($this->bill)();
    at($this, DESK, $this->centre)->post("/centre/bills/{$id}/payments", ['key' => (string) Str::uuid(), 'way' => 'bank_transfer', 'amount' => '20']);
    at($this, BOSS, $this->centre)->get('/centre/bills')->assertInertia(fn (AssertableInertia $p) => $p
        ->where('numbers.billedToday', $before['billedToday'] + 82000)->where('numbers.receivedToday', $before['receivedToday'] + 2000)->where('numbers.open', $before['open'] + 80000)->where('numbers.openCount', $before['openCount'] + 1));
    expect(inBills($this->centre, fn () => Activity::query()->latest('id')->limit(2)->pluck('action')->all()))->toContain('payment.received');
});
