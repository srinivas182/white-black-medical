<?php

declare(strict_types=1);

use App\Buying\Order;
use App\Buying\OrderReturn;
use App\Centres\Centre;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\HqMessage;
use App\Packages\Invoice;
use App\Shop\Branch;
use App\Shop\Vendor;
use App\Shop\VendorMember;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

const V_BOSS = '0820000001';
const V_MONEY = '0820000002';
const V_STORE = '0820000003';
const V_MOVER = '0820000004';
const V_HEAD = '0831555001';
const V_BRANCH = '0831555002';
const V_CLINIC = '0821555003';

function onDay(object $test, string $day): void
{
    $test->travelTo(new DateTimeImmutable("{$day} 09:00", new DateTimeZone('Africa/Johannesburg')));
}

beforeEach(function (): void {
    onDay($this, '2027-01-10');
    hqMember();
    hqMember('hq-finance', V_MONEY);
    hqMember('hq-vendor-manager', V_STORE);
    hqMember('hq-order-and-delivery-manager', V_MOVER);
    $this->artisan('demo:shop', ['phone' => V_HEAD, 'name' => 'Ubuntu Medical', '--branches' => V_BRANCH])->assertSuccessful();
    $this->vendor = Vendor::query()->sole();
    $this->turn = function (bool $on): void {
        Update::query()->delete();
        $on && Update::query()->create(['key' => 'vendor-package', 'state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        app()->forgetScopedInstances();
    };
    ($this->turn)(true);
    at($this, V_BOSS)->put('/hq/invoices/company', ['name' => 'Example Company', 'address' => 'Pretoria', 'vat' => '4123456789', 'bank' => 'Example Bank 1'])->assertSessionHas('message.kind', 'done');
    $this->terms = fn (?string $from, string $by = V_MONEY) => at($this, $by)->put("/hq/invoices/vendors/{$this->vendor->id}", ['from' => $from]);
    $this->make = fn () => $this->artisan('invoices:make')->assertSuccessful();
    $this->shop = fn (string $path = '/vendor/package', string $phone = V_HEAD) => at($this, $phone)->withSession(['vendor_id' => $this->vendor->id])->get($path);
    $this->props = fn (string $path, string $phone): array => at($this, $phone)->get($path)->assertOk()->viewData('page')['props'];
});

it('bills a shop and each branch after the first one, once a month, in one row of numbers with the centres', function (): void {
    $centre = openCentre('Sunrise', V_CLINIC, 'solo-gp');
    at($this, V_MONEY)->put("/hq/centres/{$centre->id}/terms", ['from' => '2027-02-01']);
    ($this->terms)('2027-02-01')->assertSessionHas('message.kind', 'done');
    ($this->make)();
    expect(Invoice::query()->count())->toBe(0);
    onDay($this, '2027-02-01');
    ($this->make)();
    ($this->make)();
    $all = Invoice::query()->orderBy('number')->get();
    $mine = $all->firstOrFail(fn (Invoice $i): bool => $i->vendor_id !== null);
    expect($all->pluck('number')->all())->toBe([1, 2])->and($mine->for_centre_id)->toBeNull()->and($mine->total_cents)->toBe(99_900 + 2 * 29_900)->and($mine->vat_cents)->toBe(20_830)
        ->and($mine->details['lines'][1])->toMatchArray(['title' => 'One more branch', 'units' => 2, 'amount' => 59_800])->and($mine->details['to']['name'])->toBe('Ubuntu Medical (Pty) Ltd')
        ->and(HqMessage::query()->where('template', 'platform_invoice')->count())->toBeGreaterThanOrEqual(1);
    // One branch closes: the next invoice is smaller, the old one stays.
    Branch::query()->firstOrFail()->update(['open' => false]);
    onDay($this, '2027-03-01');
    ($this->make)();
    expect(Invoice::query()->where('vendor_id', $this->vendor->id)->orderByDesc('number')->firstOrFail()->total_cents)->toBe(129_800)->and($mine->refresh()->total_cents)->toBe(159_700);
});

it('takes nothing for the month in which a shop opens, nor while it is closed', function (): void {
    ($this->terms)('2027-01-01');
    ($this->make)();
    expect(Invoice::query()->count())->toBe(0);
    onDay($this, '2027-02-01');
    $this->vendor->update(['stage' => 'paused']);
    ($this->make)();
    expect(Invoice::query()->count())->toBe(0);
    onDay($this, '2027-02-10');
    $this->vendor->update(['stage' => 'active', 'decided_at' => now()]);
    ($this->make)();
    expect(Invoice::query()->count())->toBe(0);
    onDay($this, '2027-03-01');
    ($this->make)();
    expect(Invoice::query()->sole()->month)->toBe('2027-03-01');
});

it('writes payments, credit notes and the money check for vendors too', function (): void {
    ($this->terms)('2027-02-01');
    onDay($this, '2027-02-01');
    Update::query()->create(['key' => 'money_check', 'state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    $missing = fn (): int => array_column(($this->props)('/hq/invoices/check', V_MONEY)['check']['parts'], 'count', 'key')['billed'];
    expect($missing())->toBe(1);
    at($this, V_MONEY)->post('/hq/invoices')->assertSessionHas('message.title', '1 invoice is made');
    expect($missing())->toBe(0);
    $i = Invoice::query()->sole();
    at($this, V_MONEY)->post("/hq/invoices/{$i->id}/payments", ['key' => (string) Str::uuid(), 'amount' => '2000', 'day' => '2027-02-01', 'more' => true])->assertSessionHas('message.kind', 'done');
    $back = array_column(($this->props)('/hq/invoices/check', V_MONEY)['check']['parts'], null, 'key')['back'];
    expect($back['count'])->toBe(1)->and($back['rows'][0]['title'])->toBe('Ubuntu Medical, invoice 1');
    at($this, V_MONEY)->post("/hq/invoices/{$i->id}/credit", ['reason' => 'Wrong month'])->assertSessionHas('message.kind', 'done');
    expect(Invoice::query()->where('corrects_id', $i->id)->sole()->vendor_id)->toBe($this->vendor->id);
    expect(($this->props)('/hq/invoices', V_MONEY)['invoices'][0])->toMatchArray(['centre' => 'Ubuntu Medical', 'vendor' => true]);
    expect(at($this, V_MONEY)->get('/hq/invoices/check/file')->assertOk()->getContent())->toContain('Ubuntu Medical');
    expect(fn () => DB::transaction(fn () => DB::table('hq_invoices')->insert(['id' => (string) Str::uuid(), 'number' => 99, 'month' => '2027-02-01', 'day' => '2027-02-01', 'due_day' => '2027-02-01', 'total_cents' => 1, 'vat_cents' => 0, 'details' => '', 'created_at' => now()])))->toThrow(QueryException::class);
});

it('reminds a late vendor three times, and closes nothing by itself', function (): void {
    ($this->terms)('2027-02-01');
    onDay($this, '2027-02-01');
    ($this->make)();
    $told = function (string $day): int {
        onDay($this, $day);
        $this->artisan('invoices:remind')->assertSuccessful();

        return HqMessage::query()->where('template', 'vendor_invoice_late')->count();
    };
    expect([$told('2027-02-15'), $told('2027-02-16'), $told('2027-02-17'), $told('2027-02-23'), $told('2027-03-02'), $told('2027-04-20')])->toBe([0, 1, 1, 2, 3, 3])
        ->and($this->vendor->refresh()->stage)->toBe('active');
});

it('shows the package to the admin of the shop only, and only the own invoices', function (): void {
    ($this->terms)('2027-02-01');
    onDay($this, '2027-02-01');
    ($this->make)();
    $page = ($this->shop)()->assertOk()->viewData('page')['props'];
    expect($page['invoices'])->toHaveCount(1)->and($page['next']['total'])->toBe(159_700)->and($page['aims'])->toHaveCount(3);
    // People of a branch are sent to their branch.
    ($this->shop)('/vendor/package', V_BRANCH)->assertRedirect();
    ($this->shop)("/vendor/package/invoices/{$page['invoices'][0]['id']}")->assertOk();
    at($this, V_HEAD)->withSession(['vendor_id' => $this->vendor->id])->put('/vendor/package', ['address' => ''])->assertSessionHasErrors('address');
    at($this, V_HEAD)->withSession(['vendor_id' => $this->vendor->id])->put('/vendor/package', ['address' => "14 Example Road\nDurban"])->assertSessionHas('message.kind', 'done');
    onDay($this, '2027-03-01');
    ($this->make)();
    expect(Invoice::query()->orderByDesc('number')->firstOrFail()->details['to']['address'])->toContain('Example Road')->and(DB::table('vendor_terms')->value('billed_from'))->toBe('2027-02-01');
    // Another vendor finds nothing of it.
    $this->artisan('demo:shop', ['phone' => '0831555009', 'name' => 'Khanya Supplies']);
    $other = Vendor::query()->where('name', 'Khanya Supplies')->sole();
    at($this, '0831555009')->withSession(['vendor_id' => $other->id])->get("/vendor/package/invoices/{$page['invoices'][0]['id']}")->assertNotFound();
});

it('changes nothing for a vendor that does not have it yet, and keeps invoices readable when it goes back', function (): void {
    ($this->turn)(false);
    ($this->shop)()->assertNotFound();
    ($this->terms)('2027-02-01')->assertSessionHas('message.kind', 'stopped');
    ($this->turn)(true);
    ($this->terms)('2027-02-01');
    onDay($this, '2027-02-01');
    ($this->make)();
    ($this->turn)(false);
    expect(($this->shop)()->assertOk()->viewData('page')['props']['new'])->toContain('vendor-package');
});

it('changes the prices of vendors with notice, and keeps other people of HQ out', function (): void {
    $price = fn (string $from, string $item = 'vendor:store') => at($this, V_BOSS)->post('/hq/packages/prices', ['item' => $item, 'price' => '1200', 'from' => $from]);
    $price('2027-01-10')->assertSessionHas('message.kind', 'done');
    $price('2027-01-10', 'vendor:moon')->assertSessionHas('message.kind', 'stopped');
    expect(($this->props)('/hq/packages', V_BOSS)['vendors'][0]['price'])->toMatchArray(['cents' => 120_000, 'standard' => false]);
    ($this->terms)('2027-01-01');
    $price('2027-01-20', 'vendor:branch')->assertSessionHas('message.kind', 'stopped');
    ($this->terms)('2027-02-01', V_STORE)->assertForbidden();
    at($this, V_STORE)->get("/hq/invoices/vendors/{$this->vendor->id}")->assertForbidden();
    at($this, V_MONEY)->get('/hq/first-orders')->assertForbidden();
});

describe('first orders', function (): void {
    beforeEach(function (): void {
        $this->centre = openCentre('Sunrise', V_CLINIC);
        $this->branch = Branch::query()->firstOrFail();
        $this->order = function (array $more = []): Order {
            $order = Order::create(['for_centre_id' => $this->centre->id, 'vendor_id' => $this->vendor->id, 'request_id' => (string) Str::uuid(), 'centre_name' => 'Sunrise', 'delivery' => ['address' => 'Soweto', 'contact' => 'Nomsa', 'phone' => '0821234567', 'note' => ''], 'total_cents' => 10_000, 'pay_way' => 'later', 'return_days' => 14, 'pay_days' => 30, 'store_days' => 3, 'answer_by' => now()->addDays(2), 'branch_id' => $this->branch->id]);
            $order->forceFill(['stage' => 'received', 'accepted_at' => now(), 'deliver_by' => now()->addDays(3)->toDateString(), 'received_at' => now()->addDays(3), ...$more])->save();

            return $order;
        };
        $this->page = fn (string $by = V_STORE): array => ($this->props)('/hq/first-orders', $by)['page'];
        $this->back = fn (Order $o, string $reason, string $stage) => OrderReturn::create(['order_id' => $o->id, 'reason' => $reason, 'wants' => 'money', 'lines' => [], 'amount_cents' => 100, 'stage' => $stage]);
    });

    it('counts who answers, who arrives in time and what was wrong', function (): void {
        ($this->back)(($this->order)(), 'broken', 'settled');
        ($this->back)(($this->order)(), 'unopened', 'asked');
        ($this->back)(($this->order)(), 'fault', 'withdrawn');
        ($this->order)(['received_at' => now()->addDays(4)]);
        ($this->order)(['accepted_at' => now()->addDays(2)->addMinute()]);
        // No, in time. And one that nobody has answered, still in time.
        ($this->order)(['stage' => 'refused', 'accepted_at' => null, 'received_at' => null, 'deliver_by' => null, 'ended_at' => now()]);
        ($this->order)(['stage' => 'sent', 'accepted_at' => null, 'received_at' => null, 'deliver_by' => null]);
        $n = fn (): array => array_map(fn (array $a): array => [$a['good'], $a['of']], array_column(($this->page)()['aims'], null, 'key'));
        expect($n())->toBe(['answered' => [5, 6], 'arrived' => [4, 5], 'clean' => [4, 5]]);
        // Three days later the open one is late.
        $this->travel(3)->days();
        expect($n()['answered'])->toBe([5, 7]);
        $page = ($this->page)(V_MOVER);
        expect(array_column($page['goals'], 'now', 'key'))->toBe(['vendors' => 1, 'branches' => 1, 'orders' => 5, 'returns' => 1])->and($page['mayTry'])->toBeFalse()
            ->and($page['vendors'][0]['troubles'])->toContain('answer')->toContain('late')->toContain('faults')->and(json_encode($page))->not->toContain('Sunrise');
    });

    it('does not count orders of a practice centre, and only the first fifty', function (): void {
        $first = ($this->order)(['accepted_at' => now()->addDays(3)]);
        for ($i = 0; $i < 50; $i++) {
            ($this->order)();
        }
        expect(($this->page)()['aims'][0])->toMatchArray(['of' => 50, 'good' => 49]);
        // The vendor is judged by its newest fifty.
        expect(($this->page)()['vendors'][0]['aims'][0])->toMatchArray(['of' => 50, 'good' => 50]);
        $practice = Centre::create(['name' => 'Practice', 'package' => 'centre', 'cell' => 'za-1', 'country' => 'ZA', 'status' => 'practice', 'practice_of' => $this->centre->id, 'locked_key' => '']);
        $first->forceFill(['for_centre_id' => $practice->id])->save();
        expect(($this->page)()['vendors'][0]['orders'])->toBe(50);
    });

    it('keeps each try of the trial order, and the newest one counts', function (): void {
        $try = fn (array $more = [], string $by = V_STORE) => at($this, $by)->post("/hq/first-orders/{$this->vendor->id}", ['step' => 'send', 'ok' => false, 'words' => 'No label came out', 'key' => (string) Str::uuid(), ...$more]);
        expect(($this->page)()['vendors'][0]['troubles'])->toContain('trial');
        $try()->assertSessionHas('message.kind', 'done');
        $try([], V_MOVER)->assertForbidden();
        $try(['step' => 'fly'])->assertSessionHasErrors('step');
        $try(['words' => ''])->assertSessionHasErrors('words');
        $this->travel(1)->minutes();
        foreach (['order', 'yes', 'send', 'receive', 'back', 'money'] as $step) {
            $try(['step' => $step, 'ok' => true, 'words' => 'Works now']);
        }
        $row = ($this->page)()['vendors'][0];
        expect($row['troubles'])->not->toContain('trial')->and($row['trial'][2]['done']['words'])->toBe('Works now')->and(DB::table('vendor_trials')->count())->toBe(7)
            ->and(fn () => DB::transaction(fn () => DB::table('vendor_trials')->delete()))->toThrow(QueryException::class);
        // Nobody writes down a trial of a company they work for.
        VendorMember::create(['vendor_id' => $this->vendor->id, 'account_id' => Account::forPhone(Phone::from(V_STORE))->id, 'name' => 'X', 'phone' => '+27820000003', 'role' => VendorMember::STAFF, 'status' => 'active', 'invited_at' => now()]);
        $try()->assertSessionHas('message.kind', 'stopped');
    });

    it('fills the pages on a test system, with less than 110 questions to the database', function (): void {
        $this->artisan('demo:vendor-package', ['phone' => V_HEAD])->assertSuccessful();
        app()->forgetScopedInstances();
        foreach (['/hq/first-orders' => V_STORE, '/hq/invoices' => V_MONEY, "/hq/invoices/vendors/{$this->vendor->id}" => V_MONEY] as $page => $phone) {
            DB::enableQueryLog();
            at($this, $phone)->get($page)->assertOk();
            expect(count(DB::getQueryLog()))->toBeLessThan(110);
            DB::flushQueryLog();
        }
        $page = ($this->shop)()->viewData('page')['props'];
        expect(array_column($page['invoices'], 'state'))->toContain('paid');
        config(['platform.demo' => false]);
        $this->artisan('demo:vendor-package', ['phone' => V_HEAD])->assertFailed();
    });
});
