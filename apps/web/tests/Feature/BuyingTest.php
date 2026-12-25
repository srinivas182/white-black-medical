<?php

declare(strict_types=1);

use App\Buying\BuyRequest;
use App\Buying\Order;
use App\Buying\OrderReturn;
use App\Centres\StaffMember;
use App\Connections\HqConnection;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Messages\HqMessage;
use App\Shop\Product;
use App\Shop\Vendor;
use App\Shop\VendorAccount;
use App\Shop\VendorMember;
use App\Tenancy\CentreContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

const SHOPPER = '0821234567';
const WARD_NURSE = '0821234568';
const STAND_IN = '0821234569';
const TRADER = '0831234567';
const OTHER_TRADER = '0831234568';
const REFEREE = '0820000009';
const TO = ['why' => 'The last box is open', 'address' => '12 Long Street, Durban', 'person' => 'Nomsa Dlamini', 'phone' => '0821234568', 'note' => ''];

beforeEach(function (): void {
    Storage::fake('local');
    // A Tuesday.
    $this->travelTo(new DateTimeImmutable('2027-01-05 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->referee = hqMember('hq-vendor-manager', REFEREE);
    $this->centre = openCentre('Sunrise', SHOPPER);
    at($this, SHOPPER, $this->centre)->withSession(['centre_is_new' => true])->get('/centre');
    $this->inside = fn (Closure $work) => app(CentreContext::class)->run($this->centre->id, $work);

    foreach ([[WARD_NURSE, 'nurse'], [STAND_IN, 'practice-manager']] as [$phone, $role]) {
        ($this->inside)(function () use ($phone, $role): void {
            $account = Account::forPhone(Phone::from($phone));
            StaffMember::create(['account_id' => $account->id, 'name' => $role === 'nurse' ? 'Thandi Radebe' : 'Pieter Botha', 'phone' => $account->phone, 'roles' => [$role], 'status' => 'active']);
        });
        DB::table('workplaces')->insert(['account_id' => Account::forPhone(Phone::from($phone))->id, 'centre_id' => $this->centre->id, 'created_at' => now()]);
    }

    $this->shop = function (string $phone, string $name): Vendor {
        $this->artisan('demo:shop', ['phone' => $phone, 'name' => $name])->assertSuccessful();

        return VendorMember::query()->where('account_id', Account::forPhone(Phone::from($phone))->id)->sole()->vendor;
    };
    $this->vendor = ($this->shop)(TRADER, 'Ubuntu Medical');
    $this->product = fn (string $find, ?Vendor $v = null): Product => ($v ?? $this->vendor)->products()->where('name', 'ilike', "%{$find}%")->sole();
    $this->as = fn (string $phone) => at($this, $phone, $this->centre);
    $this->sells = fn (string $phone = TRADER, ?Vendor $v = null) => at($this, $phone)->withSession(['vendor_id' => ($v ?? $this->vendor)->id]);
    $this->props = fn ($response): array => $response->assertOk()->viewData('page')['props'];
    $this->fill = function (string $phone, array $goods): BuyRequest {
        foreach ($goods as $id => $amount) {
            ($this->as)($phone)->put('/centre/store/basket', ['product' => $id, 'amount' => $amount])->assertSessionHas('message.kind', 'done');
        }

        ($this->as)($phone)->post('/centre/store/basket', TO)->assertSessionHasNoErrors()->assertRedirect();

        return ($this->inside)(fn (): BuyRequest => BuyRequest::query()->latest()->orderByDesc('id')->firstOrFail());
    };
    $this->yes = function (BuyRequest $r, string $way = 'later', string $phone = SHOPPER) {
        $page = ($this->props)(($this->as)($phone)->get("/centre/store/requests/{$r->id}"))['request'];

        return ($this->as)($phone)->post("/centre/store/requests/{$r->id}/yes", ['total' => $page['total'], 'ways' => array_fill_keys(array_column(array_column($page['vendors'], 'vendor'), 'id'), $way)]);
    };
    /** An order for 2 boxes of gloves, R230, on its way through as many steps as asked. */
    $this->order = function (string $until = 'sent', string $way = 'later'): Order {
        ($this->yes)(($this->fill)(SHOPPER, [($this->product)('gloves')->id => 2]), $way)->assertSessionHas('message.kind', 'done');
        $order = Order::ofCentre($this->centre->id)->latest('number')->firstOrFail();
        $until === 'sent' || ($this->sells)()->post("/vendor/orders/{$order->id}/accept", ['deliver_by' => '2027-01-07'])->assertSessionHas('message.kind', 'done');
        in_array($until, ['sent', 'accepted'], true) || ($this->sells)()->post("/vendor/orders/{$order->id}/send", ['carrier' => 'Own driver', 'batches' => [$order->lines()->sole()->id => 'LOT-7']])->assertSessionHas('message.kind', 'done');
        $until !== 'received' || ($this->as)(WARD_NURSE)->post("/centre/store/orders/{$order->id}/received")->assertSessionHas('message.kind', 'done');

        return $order->refresh();
    };
    $this->returns = fn (Order $o, array $change = []) => ($this->as)(WARD_NURSE)->post("/centre/store/orders/{$o->id}/back", ['reason' => 'broken', 'words' => 'The box is torn', 'wants' => 'money', 'amounts' => [$o->lines()->sole()->id => 1], ...$change]);
});

it('lets a nurse ask and only the owner say yes, and gives each vendor its own order', function (): void {
    $other = ($this->shop)(OTHER_TRADER, 'Khanya Supplies');
    $request = ($this->fill)(WARD_NURSE, [($this->product)('gloves')->id => 3, ($this->product)('stethoscope', $other)->id => 1]);
    expect(($this->inside)(fn () => CentreMessage::query()->where('template', 'order_asked')->count()))->toBe(1)
        ->and(Order::query()->count())->toBe(0);

    ($this->as)(WARD_NURSE)->post("/centre/store/requests/{$request->id}/yes", ['total' => 99_000, 'ways' => ['x' => 'later']])->assertForbidden();
    // The practice manager has no limit yet.
    ($this->yes)($request, phone: STAND_IN)->assertSessionHas('message.text', 'This is above your limit. The owner has to say yes.');
    ($this->yes)($request)->assertSessionHas('message.title', '2 orders are out');
    ($this->yes)($request)->assertSessionHas('message.kind', 'stopped');

    $orders = Order::ofCentre($this->centre->id)->with('lines')->get()->keyBy('vendor_id');
    expect($orders)->toHaveCount(2)->and($orders[$this->vendor->id])->total_cents->toBe(34_500)->vat_cents->toBe(4_500)->stage->toBe('sent')
        ->and($orders[$other->id]->total_cents)->toBe(64_500)
        // Two working days, until the end of the day.
        ->and($orders[$other->id]->answer_by->setTimezone('Africa/Johannesburg')->format('Y-m-d H:i'))->toBe('2027-01-07 17:00');

    // The vendor never learns who asked, or why.
    $seen = json_encode(($this->props)(($this->sells)()->get("/vendor/orders/{$orders[$this->vendor->id]->id}")));
    expect($seen)->toContain('Nomsa Dlamini')->not->toContain('Thandi')->not->toContain('last box');
});

it('keeps an order between its two sides', function (): void {
    $order = ($this->order)('received');
    $other = ($this->shop)(OTHER_TRADER, 'Khanya Supplies');
    ($this->sells)(OTHER_TRADER, $other)->get("/vendor/orders/{$order->id}")->assertNotFound();
    ($this->sells)(OTHER_TRADER, $other)->post("/vendor/orders/{$order->id}/stop", ['reason' => 'Test'])->assertNotFound();
    expect(($this->props)(($this->sells)(OTHER_TRADER, $other)->get('/vendor/orders'))['orders'])->toBe([]);

    $foreign = openCentre('Moonlight', '0829999999');
    at($this, '0829999999', $foreign)->withSession(['centre_is_new' => true])->get("/centre/store/orders/{$order->id}")->assertNotFound();
    at($this, '0829999999', $foreign)->post("/centre/store/orders/{$order->id}/paid")->assertNotFound();
    expect(($this->props)(at($this, '0829999999', $foreign)->get('/centre/store/orders?all=1'))['orders'])->toBe([]);

    // HQ sees numbers, but no order that nobody asked about.
    expect(json_encode(($this->props)(at($this, REFEREE)->get('/hq/store'))['buying']))->not->toContain('Sunrise');
    ($this->returns)($order)->assertSessionHas('message.kind', 'done');
    at($this, REFEREE)->get('/hq/store/disputes/'.OrderReturn::query()->sole()->id)->assertNotFound();
});

it('lets the practice manager buy up to the limit of the owner', function (): void {
    ($this->as)(STAND_IN)->put('/centre/store/limit', ['limit' => '500'])->assertForbidden();
    ($this->as)(SHOPPER)->put('/centre/store/limit', ['limit' => 'much'])->assertSessionHasErrors('limit');
    $this->put('/centre/store/limit', ['limit' => '230'])->assertSessionHas('message.kind', 'done');
    $gloves = ($this->product)('gloves')->id;
    ($this->yes)(($this->fill)(STAND_IN, [$gloves => 2]), phone: STAND_IN)->assertSessionHas('message.kind', 'done');
    ($this->yes)(($this->fill)(STAND_IN, [$gloves => 3]), phone: STAND_IN)->assertSessionHas('message.kind', 'stopped');
});

it('buys only for the total that was on the screen', function (): void {
    $gloves = ($this->product)('gloves');
    $request = ($this->fill)(SHOPPER, [$gloves->id => 2]);
    $ways = [$this->vendor->id => 'later'];
    ($this->sells)()->put("/vendor/products/{$gloves->id}/offer", ['price' => '130', 'stock' => 'here', 'days' => 2])->assertSessionHasNoErrors();
    ($this->as)(SHOPPER)->post("/centre/store/requests/{$request->id}/yes", ['total' => 23_000, 'ways' => $ways])->assertSessionHas('message.text', 'A price has changed. Look at the new total before you say yes.');
    $page = ($this->props)($this->get("/centre/store/requests/{$request->id}"))['request'];
    expect($page['total'])->toBe(26_000)->and($page['vendors'][0]['lines'][0]['before'])->toBe(11_500);

    // One instead of two, and a way that this vendor does not take.
    $this->post("/centre/store/requests/{$request->id}/yes", ['total' => 13_000, 'ways' => [$this->vendor->id => 'gold'], 'amounts' => [$gloves->id => 1]])->assertSessionHasErrors('ways.'.$this->vendor->id);
    $this->post("/centre/store/requests/{$request->id}/yes", ['total' => 0, 'ways' => $ways, 'amounts' => [$gloves->id => 0]])->assertSessionHas('message.kind', 'stopped');
    $this->post("/centre/store/requests/{$request->id}/yes", ['total' => 13_000, 'ways' => $ways, 'amounts' => [$gloves->id => 1]])->assertSessionHas('message.kind', 'done');
    expect(Order::query()->sole()->lines()->sole())->amount->toBe(1)->price_cents->toBe(13_000);
});

it('stops when a product or a vendor is gone', function (): void {
    $gloves = ($this->product)('gloves');
    $request = ($this->fill)(SHOPPER, [$gloves->id => 2]);
    ($this->as)(SHOPPER)->put('/centre/store/basket', ['product' => $gloves->id, 'amount' => 1]);
    at($this, REFEREE)->post("/hq/store/vendors/{$this->vendor->id}/answer", ['answer' => 'pause', 'reason' => 'Licence is false']);
    ($this->yes)($request)->assertSessionHas('message.kind', 'stopped');
    expect(($this->props)(($this->as)(SHOPPER)->get('/centre/store/basket'))['basket']['gone'])->toHaveCount(1);
    $this->post('/centre/store/basket', TO)->assertSessionHas('message.kind', 'stopped');
    $this->put('/centre/store/basket', ['product' => $gloves->id, 'amount' => 0]);
    $this->post('/centre/store/basket', TO)->assertSessionHas('message.text', 'Your basket is empty.');
    expect(Order::query()->count())->toBe(0);
});

it('shows an order with several products on each side', function (): void {
    ($this->yes)(($this->fill)(SHOPPER, [($this->product)('gloves')->id => 2, ($this->product)('stethoscope')->id => 1]))->assertSessionHas('message.kind', 'done');
    $order = Order::query()->sole();
    expect(($this->props)(($this->as)(SHOPPER)->get("/centre/store/orders/{$order->id}"))['order']['lines'])->toHaveCount(2)
        ->and(($this->props)(($this->sells)()->get("/vendor/orders/{$order->id}"))['order']['lines'])->toHaveCount(2)
        ->and(($this->props)(($this->sells)()->get('/vendor/orders'))['numbers']['answer'])->toBe(1);
});

it('does not sell for a vendor that has not said how to pay', function (): void {
    $this->vendor->update(['pay_ways' => []]);
    ($this->as)(SHOPPER)->put('/centre/store/basket', ['product' => ($this->product)('gloves')->id, 'amount' => 1])->assertSessionHas('message.kind', 'stopped');
    expect(($this->props)(($this->sells)()->get('/vendor'))['canBuy'])->toBeFalse();
});

it('goes from yes to arrived, and the money goes from one bank to the other', function (): void {
    $order = ($this->order)('sent', 'first');
    // No bank account before the vendor has said yes.
    expect(($this->props)(($this->as)(SHOPPER)->get("/centre/store/orders/{$order->id}"))['order']['account'])->toBeNull();
    ($this->sells)()->post("/vendor/orders/{$order->id}/accept", ['deliver_by' => '2027-01-04'])->assertSessionHasErrors('deliver_by');
    $this->post("/vendor/orders/{$order->id}/accept", ['deliver_by' => '2027-01-07', 'invoice' => 'INV-9'])->assertSessionHas('message.kind', 'done');
    $this->post("/vendor/orders/{$order->id}/accept", ['deliver_by' => '2027-01-07'])->assertSessionHas('message.kind', 'stopped');
    $this->post("/vendor/orders/{$order->id}/send")->assertSessionHas('message.kind', 'stopped');

    $page = ($this->props)(($this->as)(SHOPPER)->get("/centre/store/orders/{$order->id}"))['order'];
    expect($page['account']['details'])->toContain('0000 111 222')->and($page['account']['changed'])->toBeNull()->and($page['todo'])->toBe('Pay, then they send it');
    ($this->as)(WARD_NURSE)->post("/centre/store/orders/{$order->id}/paid")->assertForbidden();
    ($this->as)(SHOPPER)->post("/centre/store/orders/{$order->id}/paid")->assertSessionHas('message.kind', 'done');
    ($this->sells)()->post("/vendor/orders/{$order->id}/money", ['there' => false])->assertSessionHas('message.kind', 'done');
    expect($order->refresh()->pay_state)->toBe('open');
    ($this->as)(SHOPPER)->post("/centre/store/orders/{$order->id}/paid");
    ($this->sells)()->post("/vendor/orders/{$order->id}/money", ['there' => true])->assertSessionHas('message.kind', 'done');
    $this->post("/vendor/orders/{$order->id}/send", ['carrier' => 'Own driver', 'batches' => [$order->lines()->sole()->id => 'LOT-7']])->assertSessionHas('message.kind', 'done');
    ($this->as)(WARD_NURSE)->post("/centre/store/orders/{$order->id}/received")->assertSessionHas('message.kind', 'done');
    expect($order->refresh())->stage->toBe('received')->pay_state->toBe('paid')->invoice->toBe('INV-9')->and($order->lines()->sole()->batch)->toBe('LOT-7');
    // Both logs have it. The log of the centre names the person, the one of the vendor does not.
    expect(json_encode(($this->props)(($this->as)(SHOPPER)->get('/centre/activity'))))->toContain('order.received')->toContain('Thandi Radebe')
        ->and(DB::table('vendor_activities')->where(['vendor_id' => $this->vendor->id, 'action' => 'order.received'])->value('actor'))->toBe('Sunrise');
});

it('is free to cancel until the yes, and again when the vendor breaks its promise', function (): void {
    $first = ($this->order)();
    ($this->as)(WARD_NURSE)->post("/centre/store/orders/{$first->id}/cancel", ['reason' => 'Test'])->assertForbidden();
    ($this->as)(SHOPPER)->post("/centre/store/orders/{$first->id}/cancel", ['reason' => 'Found it here'])->assertSessionHas('message.kind', 'done');
    // The address is gone for the vendor.
    expect(json_encode(($this->props)(($this->sells)()->get("/vendor/orders/{$first->id}"))))->not->toContain('Long Street');

    $kept = ($this->order)('accepted');
    ($this->as)(SHOPPER)->post("/centre/store/orders/{$kept->id}/cancel", ['reason' => 'Too late now'])->assertSessionHas('message.kind', 'stopped');
    $this->travelTo(new DateTimeImmutable('2027-01-08 09:00', new DateTimeZone('Africa/Johannesburg')));
    ($this->as)(SHOPPER)->post("/centre/store/orders/{$kept->id}/cancel", ['reason' => 'It did not come'])->assertSessionHas('message.kind', 'done');

    // The store said 2 days, the vendor says 12.
    $slow = ($this->order)();
    ($this->sells)()->post("/vendor/orders/{$slow->id}/accept", ['deliver_by' => '2027-01-20']);
    $page = ($this->props)(($this->as)(SHOPPER)->get("/centre/store/orders/{$slow->id}"))['order'];
    expect($page['laterThanStore'])->toBeTrue()->and($page['may']['cancel'])->toBeTrue();
});

it('keeps the money open when a paid order is cancelled', function (): void {
    $order = ($this->order)('accepted', 'first');
    ($this->as)(SHOPPER)->post("/centre/store/orders/{$order->id}/paid");
    ($this->sells)()->post("/vendor/orders/{$order->id}/stop", ['reason' => 'Sold out'])->assertSessionHas('message.kind', 'done');
    $back = OrderReturn::query()->sole();
    expect($back)->reason->toBe('cancelled')->stage->toBe('agreed')->amount_cents->toBe(23_000)->off->toBeFalse();
    ($this->as)(SHOPPER)->post("/centre/store/orders/{$order->id}/back/{$back->id}/hq", ['reason' => 'No money yet'])->assertSessionHas('message.kind', 'stopped');
    ($this->sells)()->post("/vendor/orders/{$order->id}/back/{$back->id}/settle")->assertSessionHas('message.kind', 'done');
    ($this->as)(SHOPPER)->post("/centre/store/orders/{$order->id}/back/{$back->id}/solved")->assertSessionHas('message.kind', 'done');
    expect($back->refresh()->stage)->toBe('closed');
});

it('takes goods back within the promised days, and never more than were bought', function (): void {
    $order = ($this->order)('received');
    ($this->returns)($order, ['words' => ''])->assertSessionHasErrors('words');
    ($this->returns)($order, ['amounts' => [$order->lines()->sole()->id => 3]])->assertSessionHas('message.kind', 'stopped');
    ($this->returns)($order)->assertSessionHas('message.kind', 'done');
    ($this->returns)($order, ['amounts' => [$order->lines()->sole()->id => 2]])->assertSessionHas('message.kind', 'stopped');
    $back = OrderReturn::query()->sole();
    ($this->sells)()->post("/vendor/orders/{$order->id}/back/{$back->id}/answer", ['yes' => true, 'words' => 'We collect it on Friday'])->assertSessionHas('message.kind', 'done');
    // Nothing was paid yet, so it comes off.
    expect(($this->props)(($this->as)(SHOPPER)->get("/centre/store/orders/{$order->id}"))['order']['toPay'])->toBe(11_500);

    // The vendor changes its days later: this order keeps its promise of 14 days.
    $this->vendor->update(['return_days' => 0]);
    $this->travel(14)->days();
    ($this->returns)($order, ['reason' => 'unopened', 'words' => ''])->assertSessionHas('message.kind', 'done');
    $this->travel(1)->days();
    ($this->as)(WARD_NURSE)->post("/centre/store/orders/{$order->id}/back/".OrderReturn::query()->where('reason', 'unopened')->sole()->id.'/keep')->assertSessionHas('message.kind', 'done');
    ($this->returns)($order, ['reason' => 'unopened', 'words' => ''])->assertSessionHas('message.kind', 'stopped');
    ($this->returns)($order, ['reason' => 'fault'])->assertSessionHas('message.kind', 'done');
    $this->travel(6)->months();
    ($this->returns)($order, ['reason' => 'fault'])->assertSessionHas('message.kind', 'stopped');
});

it('brings HQ in only after a no or a silence, and HQ decides once with a reason', function (): void {
    $order = ($this->order)('received');
    ($this->returns)($order);
    $back = OrderReturn::query()->sole();
    $askHq = fn () => ($this->as)(SHOPPER)->post("/centre/store/orders/{$order->id}/back/{$back->id}/hq", ['reason' => 'They do not answer us']);
    $askHq()->assertSessionHas('message.kind', 'stopped');
    ($this->sells)()->post("/vendor/orders/{$order->id}/back/{$back->id}/answer", ['yes' => false, 'words' => 'It was fine when it left'])->assertSessionHas('message.kind', 'done');
    $askHq()->assertSessionHas('message.kind', 'done');

    expect(($this->props)(at($this, REFEREE)->get('/hq/store'))['buying']['disputes'])->toHaveCount(1);
    expect(json_encode(($this->props)(at($this, REFEREE)->get("/hq/store/disputes/{$back->id}"))))->toContain('The box is torn')->not->toContain('Long Street')->not->toContain('Nomsa');
    $this->post("/hq/store/disputes/{$back->id}", ['centre' => true, 'words' => 'short'])->assertSessionHasErrors('words');
    $this->post("/hq/store/disputes/{$back->id}", ['centre' => true, 'words' => 'The photo shows damage from the way. Please solve it.'])->assertSessionHas('message.kind', 'done');
    expect($back->refresh())->stage->toBe('agreed')->judge->toContain('damage')
        ->and(DB::table('hq_activities')->whereIn('action', ['order.read', 'order.judged'])->pluck('action')->unique()->sort()->values()->all())->toBe(['order.judged', 'order.read']);
    $this->post("/hq/store/disputes/{$back->id}", ['centre' => false, 'words' => 'We changed our mind about this.'])->assertSessionHas('message.kind', 'stopped');
});

it('does not let somebody at HQ judge the own company', function (): void {
    $order = ($this->order)('received');
    ($this->returns)($order);
    $back = OrderReturn::query()->sole();
    $back->update(['stage' => 'referee']);
    VendorMember::create(['vendor_id' => $this->vendor->id, 'account_id' => $this->referee->account_id, 'name' => 'Lindiwe', 'phone' => REFEREE, 'role' => VendorMember::STAFF, 'status' => 'active', 'invited_at' => now()]);
    at($this, REFEREE)->post("/hq/store/disputes/{$back->id}", ['centre' => false, 'words' => 'The vendor is right about this.'])->assertSessionHas('message.kind', 'stopped');
});

it('protects the bank account of a vendor with a second person, a waiting time and a warning', function (): void {
    $order = ($this->order)('accepted', 'first');
    $new = ['details' => "Other bank\nNumber 99999 888"];
    ($this->sells)()->post('/vendor/money/account', $new)->assertSessionHas('message.text', 'It starts in 72 hours, because nobody else can say yes.');
    $this->post('/vendor/money/account', $new)->assertSessionHas('message.kind', 'stopped');
    $this->post('/vendor/money/account/'.VendorAccount::query()->where('first', false)->sole()->id.'/stop')->assertSessionHas('message.kind', 'done');

    $this->post('/vendor/team', ['name' => 'Sipho Nkosi', 'phone' => OTHER_TRADER, 'admin' => true])->assertSessionHasNoErrors();
    ($this->sells)(OTHER_TRADER)->get('/vendor')->assertOk();
    ($this->sells)()->post('/vendor/money/account', $new);
    $change = VendorAccount::query()->where('state', 'waiting')->sole();
    $this->post("/vendor/money/account/{$change->id}/yes")->assertSessionHas('message.kind', 'stopped');
    ($this->sells)(OTHER_TRADER)->post("/vendor/money/account/{$change->id}/yes")->assertSessionHas('message.kind', 'done');
    $account = fn (): array => ($this->props)(($this->as)(SHOPPER)->get("/centre/store/orders/{$order->id}"))['order']['account'];
    expect($account()['details'])->toContain('0000 111 222');
    $this->travel(25)->hours();
    expect($account())->details->toContain('99999 888')->changed->toBe('2027-01-06');
    $this->travel(31)->days();
    expect($account()['changed'])->toBeNull()->and(DB::table('vendor_accounts')->where('id', $change->id)->value('details'))->not->toContain('99999');
});

it('tells both sides once when somebody is late', function (): void {
    $order = ($this->order)();
    $this->artisan('orders:watch')->assertSuccessful();
    expect($order->refresh()->told)->toBe([]);
    $this->travelTo(new DateTimeImmutable('2027-01-07 17:30', new DateTimeZone('Africa/Johannesburg')));
    $count = fn (): array => [($this->inside)(fn () => CentreMessage::query()->where('template', 'order_news')->count()), HqMessage::query()->where('template', 'order_news')->count()];
    $this->artisan('orders:watch');
    expect($order->refresh()->told)->toBe(['answer'])->and($count())->toBe([1, 1]);
    $this->artisan('orders:watch');
    expect($count())->toBe([1, 1]);
});

it('sends a message of HQ with the connection of HQ, also while a centre is open', function (): void {
    HqConnection::create(['kind' => 'sms', 'service' => 'bulksms', 'keys' => ['id' => 'a', 'secret' => 'b'], 'active' => true, 'shared' => false]);
    Http::fake(['*' => Http::response([['id' => 'm1']])]);
    ($this->order)();
    // The order goes out while the centre is open. It is a message of HQ to a vendor.
    expect(HqMessage::query()->where('template', 'order_new')->sole()->state)->toBe('sent');
});

it('compares products and finds what a job needs', function (): void {
    $other = ($this->shop)(OTHER_TRADER, 'Khanya Supplies');
    $of = implode(',', [($this->product)('stethoscope')->id, ($this->product)('stethoscope', $other)->id, 'x']);
    expect(($this->props)(($this->as)(WARD_NURSE)->get("/centre/store/compare?of={$of}"))['products'])->toHaveCount(2);
    $items = ($this->props)($this->get('/centre/store/needs/room'))['items'];
    expect(array_column($items, 'title'))->toContain('Stethoscope')->and($items[2]['products'])->toHaveCount(2)
        ->and(array_unique(array_column($items[1]['products'], 'name')))->toBe(['Blood pressure monitor, arm']);
    $this->get('/centre/store/needs/unknown')->assertNotFound();
});

it('gives the phone app the same steps, with the same rules', function (): void {
    $api = function (string $phone) {
        app()->forgetScopedInstances();
        app('auth')->forgetGuards();
        $t = Account::forPhone(Phone::from($phone))->createToken('phone', ['app']);
        $t->accessToken->forceFill(['second_step_at' => now(), 'door_open' => true])->save();

        return $this->withToken($t->plainTextToken);
    };
    $base = "/api/v1/centres/{$this->centre->id}/store";
    $gloves = ($this->product)('gloves')->id;
    $api(WARD_NURSE)->putJson("{$base}/basket", ['product' => $gloves, 'amount' => 2])->assertOk()->assertJsonPath('basket.total', 23_000)->assertJsonPath('basket.mayBuy', false);
    $id = $api(WARD_NURSE)->postJson("{$base}/basket", TO)->assertCreated()->json('request.id');
    $yes = ['total' => 23_000, 'ways' => [$this->vendor->id => 'later'], 'amounts' => []];
    $api(WARD_NURSE)->postJson("{$base}/requests/{$id}/yes", $yes)->assertForbidden();
    $order = $api(SHOPPER)->postJson("{$base}/requests/{$id}/yes", $yes)->assertOk()->json('request.orders.0.id');
    ($this->sells)()->post("/vendor/orders/{$order}/accept", ['deliver_by' => '2027-01-07']);
    $api(SHOPPER)->postJson("{$base}/orders/{$order}/cancel", ['reason' => 'Test'])->assertStatus(409);
    $api(WARD_NURSE)->postJson("{$base}/orders/{$order}/received")->assertOk()->assertJsonPath('order.stage', 'received');
    $api(WARD_NURSE)->getJson("{$base}/orders")->assertOk()->assertJsonPath('orders.0.number', Order::query()->sole()->number);
});
