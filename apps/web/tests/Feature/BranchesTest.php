<?php

declare(strict_types=1);

use App\Buying\Order;
use App\Buying\OrderOffer;
use App\Buying\OrderPick;
use App\Buying\OrderRules;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Messages\HqMessage;
use App\Safety\NoticeCentre;
use App\Shop\Branch;
use App\Shop\BranchStock;
use App\Shop\Product;
use App\Shop\Vendor;
use App\Shop\VendorMember;
use App\Tenancy\CentreContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

const HEAD_OFFICE = '0831234571';
const SOWETO = '0831234572';
const RIVAL_SHOP = '0831234573';
const MOVER = '0820000071';
const BUYER_CLINIC = '0821234571';
const CLINIC_MANAGER = '0821234572';
const SOWETO_DOOR = '12 Vilakazi Street, Soweto';

beforeEach(function (): void {
    Storage::fake('local');
    // A Tuesday.
    $this->travelTo(new DateTimeImmutable('2027-01-05 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->mover = hqMember('hq-order-and-delivery-manager', MOVER);
    $this->centre = openCentre('Sunrise', BUYER_CLINIC);
    at($this, BUYER_CLINIC, $this->centre)->withSession(['centre_is_new' => true])->get('/centre');
    $this->inside = fn (Closure $work) => app(CentreContext::class)->run($this->centre->id, $work);
    $this->shop = function (string $phone, string $name, array $more = []): Vendor {
        $this->artisan('demo:shop', ['phone' => $phone, 'name' => $name, ...$more])->assertSuccessful();

        return VendorMember::query()->where('account_id', Account::forPhone(Phone::from($phone))->id)->sole()->vendor;
    };
    $this->vendor = ($this->shop)(HEAD_OFFICE, 'Ubuntu Medical', ['--branches' => SOWETO]);
    $this->product = fn (string $find, ?Vendor $v = null): Product => ($v ?? $this->vendor)->products()->where('name', 'ilike', "%{$find}%")->sole();
    $this->branch = fn (string $town): Branch => $this->vendor->branches()->where('town', $town)->sole();
    $this->as = fn (string $phone = BUYER_CLINIC) => at($this, $phone, $this->centre);
    $this->sells = fn (string $phone = HEAD_OFFICE) => at($this, $phone)->withSession(['vendor_id' => $this->vendor->id]);
    $this->hq = fn (string $phone = MOVER) => at($this, $phone);
    $this->props = fn ($response): array => $response->assertOk()->viewData('page')['props'];
    $this->buy = function (array $goods, string $address = SOWETO_DOOR, string $way = 'later'): Order {
        foreach ($goods as $id => $amount) {
            ($this->as)()->put('/centre/store/basket', ['product' => $id, 'amount' => $amount]);
        }

        ($this->as)()->post('/centre/store/basket', ['why' => 'Empty', 'address' => $address, 'person' => 'Nomsa Dlamini', 'phone' => '0821234568', 'note' => ''])->assertSessionHasNoErrors();
        $id = ($this->inside)(fn (): string => (string) DB::table('buy_requests')->where('state', 'waiting')->value('id'));
        $page = ($this->props)(($this->as)()->get("/centre/store/requests/{$id}"))['request'];
        ($this->as)()->post("/centre/store/requests/{$id}/yes", ['total' => $page['total'], 'ways' => array_fill_keys(array_column(array_column($page['vendors'], 'vendor'), 'id'), $way)])->assertSessionHas('message.kind', 'done');

        return Order::ofCentre($this->centre->id)->latest('number')->firstOrFail();
    };
    $this->gloves = fn (int $n = 10, string $address = SOWETO_DOOR, string $way = 'later'): Order => ($this->buy)([($this->product)('gloves')->id => $n], $address, $way);
    $this->onShelf = fn (string $town, string $batch): int => BranchStock::query()->where(['branch_id' => ($this->branch)($town)->id, 'batch' => $batch])->sole()->count;
    $this->accept = fn (Order $o, string $phone = HEAD_OFFICE, string $day = '2027-01-07') => ($this->sells)($phone)->post("/vendor/orders/{$o->id}/accept", ['deliver_by' => $day]);
    $this->town = fn (Order $o): ?string => $o->refresh()->branch?->town;
    /** To the working day after the answer was due. */
    $this->tooLate = fn () => $this->travelTo(new DateTimeImmutable('2027-01-08 09:00', new DateTimeZone('Africa/Johannesburg')));
});

it('gives an order to the branch that delivers there and has all of it', function (): void {
    expect(($this->town)(($this->gloves)()))->toBe('Soweto')
        ->and(($this->town)(($this->gloves)(10, '3 Beach Road, Khayelitsha')))->toBe('Cape Town')
        // Soweto has 74 boxes, only Durban has 200.
        ->and(($this->town)(($this->gloves)(200)))->toBe('Durban')
        // Nobody has 5 000, so a person decides.
        ->and(($this->town)(($this->gloves)(999)))->toBeNull();
    $first = Order::ofVendor($this->vendor->id)->orderBy('number')->first();
    expect($first->branch_by->copy()->setTimezone('Africa/Johannesburg')->format('Y-m-d H:i'))->toBe('2027-01-05 14:00');
    // Only the people of the branch hear of it. Nobody works in Cape Town yet, so head office does.
    expect(HqMessage::query()->where(['template' => 'order_new', 'about' => "order:{$first->id}"])->count())->toBe(1);
});

it('does not find a town inside another word', function (): void {
    expect(($this->branch)('Durban')->servesAddress('1 Durbanville Road, Bellville'))->toBeFalse()->and(($this->branch)('Durban')->servesAddress("1 Long St,\nDURBAN"))->toBeTrue();
});

it('takes the batch that ends first, and writes each batch on the order', function (): void {
    $order = ($this->gloves)(20);
    ($this->accept)($order, SOWETO)->assertSessionHas('message.kind', 'done');
    expect(($this->onShelf)('Soweto', 'GL-2207'))->toBe(0)->and(($this->onShelf)('Soweto', 'GL-2301'))->toBe(54);
    $file = ($this->props)(($this->sells)(SOWETO)->get("/vendor/orders/{$order->id}"))['order'];
    expect(array_column($file['picks'], 'amount', 'batch'))->toBe(['GL-2207' => 14, 'GL-2301' => 6]);
    ($this->sells)(SOWETO)->post("/vendor/orders/{$order->id}/send", ['carrier' => 'Own driver', 'batches' => []])->assertSessionHas('message.kind', 'done');
    expect($order->lines()->sole()->batch)->toBe('GL-2207, GL-2301');
    // A call back finds an order with two batches.
    ($this->sells)()->post('/vendor/recalls', ['product' => ($this->product)('gloves')->id, 'all' => false, 'batch' => 'gl 2301', 'why' => 'The boxes can have holes', 'todo' => 'Put them aside and count them'])->assertSessionHas('message.kind', 'done');
    expect(NoticeCentre::query()->sole())->certain->toBeTrue()->for_centre_id->toBe($this->centre->id);
});

it('never promises a batch that ends too soon', function (): void {
    // 35 boxes in Cape Town end in 40 days: good for a delivery now, not for one in two weeks.
    $order = ($this->gloves)(5, 'Stellenbosch');
    expect(($this->town)($order))->toBe('Cape Town');
    ($this->accept)($order, HEAD_OFFICE, '2027-01-25')->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, 'Only 0 of Nitrile gloves'));
    ($this->accept)($order)->assertSessionHas('message.kind', 'done');
    expect(($this->town)(($this->buy)([($this->product)('sugar')->id => 3], 'Stellenbosch')))->toBe('Cape Town');
    BranchStock::query()->where('batch', 'ST-28')->update(['ends_on' => '2027-01-20']);
    expect(($this->town)(($this->buy)([($this->product)('sugar')->id => 3], 'Stellenbosch')))->toBe('Durban');
});

it('takes another batch when one is called back while the order waits', function (): void {
    $order = ($this->gloves)(10);
    ($this->accept)($order);
    ($this->sells)()->post('/vendor/recalls', ['product' => ($this->product)('gloves')->id, 'all' => false, 'batch' => 'GL-2207', 'why' => 'The boxes can have holes', 'todo' => 'Put them aside and count them']);
    ($this->sells)()->post("/vendor/orders/{$order->id}/send", [])->assertSessionHas('message.kind', 'done');
    expect($order->lines()->sole()->batch)->toBe('GL-2301')->and(($this->onShelf)('Soweto', 'GL-2207'))->toBe(14)->and(($this->onShelf)('Soweto', 'GL-2301'))->toBe(50);
    ($this->sells)()->post('/vendor/branches/'.($this->branch)('Soweto')->id.'/stock', ['product' => ($this->product)('gloves')->id, 'batch' => 'gl2207', 'ends_on' => '2028-01-01', 'amount' => 5])->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, 'called back'));
});

it('puts the goods back when the order ends before it was sent, and not after', function (): void {
    $order = ($this->gloves)(10);
    ($this->accept)($order);
    ($this->sells)()->post("/vendor/orders/{$order->id}/stop", ['reason' => 'Flood in the warehouse'])->assertSessionHas('message.kind', 'done');
    expect(($this->onShelf)('Soweto', 'GL-2207'))->toBe(14)->and(OrderPick::query()->sum('amount'))->toEqual(0);
    $order = ($this->gloves)(10);
    ($this->accept)($order);
    ($this->sells)()->post("/vendor/orders/{$order->id}/send", []);
    ($this->sells)()->post("/vendor/orders/{$order->id}/stop", ['reason' => 'The van was stolen']);
    expect(($this->onShelf)('Soweto', 'GL-2207'))->toBe(4);
});

it('moves an order to the next branch when nobody answers, and to head office at the end', function (): void {
    $order = ($this->gloves)(10);
    $this->travel(3)->hours();
    $this->artisan('orders:move')->assertSuccessful();
    expect(($this->town)($order))->toBe('Soweto');
    $this->travel(61)->minutes();
    $this->artisan('orders:move');
    expect(($this->town)($order))->toBe('Durban')->and($order->tried)->toHaveCount(1)->and($order->tried[0])->toMatchArray(['name' => 'Soweto branch', 'late' => true]);
    // 14:01 and four hours of work: the last hour falls on the next morning.
    expect($order->branch_by->copy()->setTimezone('Africa/Johannesburg')->format('D H:i'))->toBe('Wed 09:01');
    // The promise to the centre does not get longer.
    expect($order->answer_by->copy()->setTimezone('Africa/Johannesburg')->format('Y-m-d H:i'))->toBe('2027-01-07 17:00');
    $this->travelTo(new DateTimeImmutable('2027-01-06 09:05', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('orders:move');
    expect(($this->town)($order))->toBe('Cape Town');
    $this->travelTo(new DateTimeImmutable('2027-01-06 13:06', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('orders:move');
    expect(($this->town)($order))->toBeNull()->and($order->stage)->toBe('sent');
    $this->artisan('orders:move');
    expect($order->refresh()->tried)->toHaveCount(3);
    // The centre reads nothing of the walk inside the vendor.
    $centre = json_encode(($this->props)(($this->as)()->get("/centre/store/orders/{$order->id}"))['order']);
    expect($centre)->not->toContain('Durban warehouse')->not->toContain('Soweto branch');
    $page = ($this->props)(($this->sells)()->get('/vendor/branches'));
    expect($page['numbers']['head'])->toBe(1)->and($page['numbers']['inTime'])->toBe(0);
});

it('counts working hours from Monday to Friday', function (string $now, int $hours, string $end): void {
    $this->travelTo(new DateTimeImmutable($now, new DateTimeZone('Africa/Johannesburg')));
    expect(app(OrderRules::class)->workHoursEnd($hours, Country::of('ZA'))->format('Y-m-d H:i'))->toBe($end);
})->with([['2027-01-05 10:00', 4, '2027-01-05 14:00'], ['2027-01-05 05:00', 1, '2027-01-05 09:00'], ['2027-01-08 16:30', 2, '2027-01-11 09:30'], ['2027-01-09 12:00', 9, '2027-01-11 17:00'], ['2027-01-05 17:00', 1, '2027-01-06 09:00']]);

it('lets a branch pass an order on, and head office give it to any branch that has it', function (): void {
    $order = ($this->gloves)(10);
    ($this->sells)(SOWETO)->post("/vendor/orders/{$order->id}/pass", ['reason' => ''])->assertSessionHasErrors('reason');
    ($this->sells)(SOWETO)->post("/vendor/orders/{$order->id}/pass", ['reason' => 'Our driver is ill'])->assertRedirect('/vendor/orders');
    expect(($this->town)($order))->toBe('Durban');
    ($this->sells)(SOWETO)->get("/vendor/orders/{$order->id}")->assertNotFound();
    ($this->sells)()->post("/vendor/orders/{$order->id}/hand", ['branch' => ($this->branch)('Soweto')->id])->assertSessionHas('message.kind', 'done');
    expect(($this->town)($order))->toBe('Soweto');
    ($this->accept)($order, SOWETO);
    // A promise was given: now it goes to head office, and the goods go back.
    ($this->sells)(SOWETO)->post("/vendor/orders/{$order->id}/pass", ['reason' => 'The van is broken']);
    expect(($this->town)($order))->toBeNull()->and($order->stage)->toBe('accepted')->and(($this->onShelf)('Soweto', 'GL-2207'))->toBe(14);
    ($this->sells)()->post("/vendor/orders/{$order->id}/send", [])->assertSessionHas('message.kind', 'stopped');
    ($this->sells)()->post("/vendor/orders/{$order->id}/hand", ['branch' => ($this->branch)('Durban')->id])->assertSessionHas('message.kind', 'done');
    expect(($this->onShelf)('Durban', 'GL-2301'))->toBe(890);
    ($this->sells)()->post("/vendor/orders/{$order->id}/send", [])->assertSessionHas('message.kind', 'done');
});

it('shows a branch only its own orders and shelves', function (): void {
    $far = ($this->gloves)(10, 'Khayelitsha');
    $near = ($this->gloves)(10);
    expect(array_column(($this->props)(($this->sells)(SOWETO)->get('/vendor/orders'))['orders'], 'id'))->toBe([$near->id]);
    ($this->sells)(SOWETO)->get('/vendor')->assertRedirect('/vendor/branches/'.($this->branch)('Soweto')->id);
    ($this->sells)(SOWETO)->get("/vendor/orders/{$far->id}")->assertNotFound();
    ($this->accept)($far, SOWETO)->assertNotFound();
    ($this->sells)(SOWETO)->get('/vendor/branches/'.($this->branch)('Durban')->id)->assertNotFound();

    foreach (['/vendor/branches', '/vendor/products', '/vendor/money', '/vendor/team', '/vendor/company', '/vendor/licences', '/vendor/recalls'] as $path) {
        ($this->sells)(SOWETO)->get($path)->assertForbidden();
    }

    foreach (['refuse' => ['reason' => 'No'], 'hand' => ['branch' => ($this->branch)('Durban')->id], 'money' => ['there' => true], 'stop' => ['reason' => 'No']] as $step => $data) {
        ($this->sells)(SOWETO)->post("/vendor/orders/{$near->id}/{$step}", $data)->assertForbidden();
    }

    ($this->sells)(SOWETO)->post('/vendor/branches', ['name' => 'Mine', 'town' => 'Soweto', 'phone' => '0115550100'])->assertForbidden();
    // Another vendor knows none of it.
    $other = ($this->shop)(RIVAL_SHOP, 'Khanya Supplies');
    at($this, RIVAL_SHOP)->withSession(['vendor_id' => $other->id])->get('/vendor/branches/'.($this->branch)('Durban')->id)->assertNotFound();
});

it('keeps the book of a shelf: in, counted, moved, with a name and a reason', function (): void {
    $here = ($this->branch)('Soweto');
    $path = "/vendor/branches/{$here->id}/stock";
    $gloves = ($this->product)('gloves')->id;
    $add = fn (array $change = []) => ($this->sells)(SOWETO)->post($path, ['product' => $gloves, 'batch' => 'GL-9', 'ends_on' => '2028-06-30', 'amount' => 20, 'note' => 'Truck of Monday', ...$change]);
    $add(['amount' => 0])->assertSessionHasErrors('amount');
    $add(['ends_on' => '2027-01-05'])->assertSessionHasErrors('ends_on');
    $add(['batch' => 'A, B'])->assertSessionHasErrors('batch');
    $add()->assertSessionHas('message.kind', 'done');
    $add(['batch' => 'gl 9', 'ends_on' => '2028-07-31'])->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, 'another end date'));
    $add(['batch' => 'gl 9', 'amount' => 5]);
    $stock = BranchStock::query()->where(['branch_id' => $here->id, 'batch' => 'GL-9'])->sole();
    expect($stock->count)->toBe(25);
    ($this->sells)(SOWETO)->post("{$path}/{$stock->id}/count", ['found' => 22, 'why' => ''])->assertSessionHasErrors('why');
    ($this->sells)(SOWETO)->post("{$path}/{$stock->id}/count", ['found' => 22, 'why' => '3 boxes are wet'])->assertSessionHas('message.kind', 'done');
    ($this->sells)(SOWETO)->post("{$path}/{$stock->id}/bring", ['to' => ($this->branch)('Durban')->id, 'amount' => 23])->assertSessionHas('message.text', 'Only 22 are here.');
    ($this->sells)(SOWETO)->post("{$path}/{$stock->id}/bring", ['to' => ($this->branch)('Durban')->id, 'amount' => 10])->assertSessionHas('message.kind', 'done');
    expect($stock->refresh()->count)->toBe(12)->and(($this->onShelf)('Durban', 'GL-9'))->toBe(10);
    // The moves always add up to what stands on the shelf.
    expect(DB::table('branch_stock')->whereRaw('count <> (select coalesce(sum(amount), 0) from stock_moves where stock_id = branch_stock.id)')->count())->toBe(0);
    $page = ($this->props)(($this->sells)(SOWETO)->get("/vendor/branches/{$here->id}"));
    expect($page['moves'][0])->toMatchArray(['kind' => 'there', 'amount' => -10, 'actor' => 'Bongani Sithole', 'note' => 'Durban warehouse']);
    DB::table('stock_moves')->update(['amount' => 1]);
})->throws(QueryException::class);

it('says in the store what is really there', function (): void {
    $chair = ($this->product)('Wheelchair');
    expect($chair->stock)->toBe('here');
    $stock = BranchStock::query()->where('product_id', $chair->id)->sole();
    ($this->sells)()->post("/vendor/branches/{$stock->branch_id}/stock/{$stock->id}/count", ['found' => 0, 'why' => 'All are sold']);
    expect($chair->refresh()->stock)->toBe('order');
    ($this->sells)()->post("/vendor/branches/{$stock->branch_id}/stock", ['product' => $chair->id, 'amount' => 2])->assertSessionHasNoErrors();
    expect($chair->refresh()->stock)->toBe('here');
    ($this->sells)()->post("/vendor/branches/{$stock->branch_id}/turn", ['open' => false])->assertSessionHas('message.kind', 'done');
    expect($chair->refresh()->stock)->toBe('order');
});

it('sends what waits in a branch on when it closes', function (): void {
    [$new, $promised] = [($this->gloves)(10), ($this->gloves)(5)];
    ($this->accept)($promised);
    ($this->sells)()->post('/vendor/branches/'.($this->branch)('Soweto')->id.'/turn', ['open' => false]);
    expect(($this->town)($new))->toBe('Durban')->and(($this->town)($promised))->toBeNull()->and($promised->stage)->toBe('accepted');
    // Durban has one to do already, so the next one goes to Cape Town.
    expect(($this->town)(($this->gloves)(1)))->toBe('Cape Town');
});

it('changes nothing for a vendor without branches', function (): void {
    $other = ($this->shop)(RIVAL_SHOP, 'Khanya Supplies');
    $order = ($this->buy)([($this->product)('gloves', $other)->id => 2]);
    expect($order->branch_id)->toBeNull()->and($order->branch_by)->toBeNull();
    $file = ($this->props)(at($this, RIVAL_SHOP)->withSession(['vendor_id' => $other->id])->get("/vendor/orders/{$order->id}"))['order'];
    expect($file['may'])->toMatchArray(['accept' => true, 'pass' => false, 'hand' => false])->and($file['branches'])->toBe([]);
    at($this, RIVAL_SHOP)->withSession(['vendor_id' => $other->id])->post("/vendor/orders/{$order->id}/accept", ['deliver_by' => '2027-01-07'])->assertSessionHas('message.kind', 'done');
});

it('shows HQ late orders only, without the address, and writes down who looked', function (): void {
    $order = ($this->gloves)(10);
    ($this->hq)()->get("/hq/late/{$order->id}")->assertNotFound();
    expect(($this->props)(($this->hq)()->get('/hq/late'))['orders'])->toBe([]);
    ($this->tooLate)();
    expect(($this->props)(($this->hq)()->get('/hq/late')))->numbers->toMatchArray(['answer' => 1, 'goods' => 0, 'inTime' => 0])->openLate->toBe(1);
    $page = ($this->props)(($this->hq)()->get("/hq/late/{$order->id}"));
    expect(json_encode($page))->not->toContain('Vilakazi')->not->toContain('Nomsa Dlamini')->and($page['order']['branch'])->toBe('Soweto branch');
    expect(DB::table('hq_activities')->where('action', 'order.read')->count())->toBe(1);
    hqMember('hq-support', '0820000072');
    ($this->hq)('0820000072')->get('/hq/late')->assertForbidden();
});

it('lets HQ give a late order to another branch, but never one that is in time', function (): void {
    $order = ($this->gloves)(10);
    $to = ['branch' => ($this->branch)('Durban')->id];
    ($this->hq)()->post("/hq/late/{$order->id}/branch", $to)->assertNotFound();
    ($this->tooLate)();
    ($this->hq)()->post("/hq/late/{$order->id}/branch", $to)->assertSessionHas('message.kind', 'done');
    expect(($this->town)($order))->toBe('Durban')->and($order->branch_by->isFuture())->toBeTrue();
    ($this->hq)()->post("/hq/late/{$order->id}/note", ['words' => 'We called them. They answer before noon.'])->assertSessionHas('message.kind', 'done');
    expect(($this->props)(($this->as)()->get("/centre/store/orders/{$order->id}"))['order']['events'][0]['text'])->toContain('They answer before noon')
        ->and(($this->inside)(fn (): int => CentreMessage::query()->where('template', 'order_news')->count()))->toBeGreaterThan(1);
    ($this->accept)($order);
    ($this->hq)()->post("/hq/late/{$order->id}/branch", $to)->assertSessionHas('message.kind', 'stopped');
});

describe('another vendor', function (): void {
    beforeEach(function (): void {
        $this->other = ($this->shop)(RIVAL_SHOP, 'Khanya Supplies');
        $this->offer = fn (Order $o, array $change = []) => ($this->hq)()->post("/hq/late/{$o->id}/offer", ['vendor' => $this->other->id, 'why' => 'The same gloves, there in two days', 'lines' => [$o->lines()->sole()->id => ['product' => ($this->product)('gloves', $this->other)->id, 'amount' => 10]], ...$change]);
        $this->answer = fn (Order $o, array $data = [], string $word = 'yes', string $phone = BUYER_CLINIC) => ($this->as)($phone)->post("/centre/store/orders/{$o->id}/offers/".OrderOffer::query()->latest()->orderByDesc('id')->firstOrFail()->id."/{$word}", $data);
    });

    it('is found by HQ and chosen by the centre, never by HQ', function (): void {
        $order = ($this->gloves)(10);
        ($this->tooLate)();
        $found = ($this->props)(($this->hq)()->get("/hq/late/{$order->id}"))['others'];
        expect($found)->toHaveCount(1)->and($found[0])->toMatchArray(['name' => 'Khanya Supplies', 'total' => 115_000]);
        ($this->offer)($order, ['why' => 'x'])->assertSessionHasErrors('why');
        ($this->offer)($order, ['vendor' => $this->vendor->id])->assertSessionHas('message.kind', 'stopped');
        ($this->offer)($order)->assertSessionHas('message.kind', 'done');
        ($this->offer)($order)->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, 'has an offer already'));
        // Nothing has moved yet.
        expect(Order::query()->count())->toBe(1)->and($order->refresh()->stage)->toBe('sent');
        $seen = ($this->props)(($this->as)()->get("/centre/store/orders/{$order->id}"))['order']['offer'];
        expect($seen)->toMatchArray(['vendor' => 'Khanya Supplies', 'stage' => 'open', 'total' => 115_000, 'paid' => false, 'may' => true]);
        // The late vendor does not learn who gets the order.
        $theirs = fn (): string => json_encode([($this->props)(($this->sells)()->get("/vendor/orders/{$order->id}"))['order'], DB::table('vendor_activities')->where('vendor_id', $this->vendor->id)->get()]);
        expect($theirs())->not->toContain('Khanya');
        ($this->answer)($order, ['total' => 1, 'way' => 'later'])->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, 'price has changed'));
        ($this->answer)($order, ['total' => 115_000, 'way' => ''])->assertSessionHasErrors('way');
        ($this->answer)($order, ['total' => 115_000, 'way' => 'later'])->assertSessionHas('message.title', 'The new order is out');
        $new = Order::ofVendor($this->other->id)->sole();
        expect($order->refresh()->stage)->toBe('cancelled')->and($new)->stage->toBe('sent')->replaces_id->toBe($order->id)->total_cents->toBe(115_000)->and($new->delivery['address'])->toBe(SOWETO_DOOR);
        expect(($this->props)(($this->as)()->get("/centre/store/orders/{$order->id}"))['order']['instead'])->toBe(['id' => $new->id, 'number' => $new->number, 'of' => 'next']);
        ($this->answer)($order, ['total' => 115_000, 'way' => 'later'])->assertSessionHas('message.kind', 'stopped');
        expect(Order::query()->count())->toBe(2)->and($theirs())->toContain('Another vendor delivers')->not->toContain('Khanya');
    });

    it('keeps a paid order honest: the first vendor owes the money, the second one is paid by itself', function (): void {
        $order = ($this->gloves)(10, SOWETO_DOOR, 'first');
        ($this->accept)($order);
        ($this->as)()->post("/centre/store/orders/{$order->id}/paid")->assertSessionHas('message.kind', 'done');
        $this->travelTo(new DateTimeImmutable('2027-01-08 09:00', new DateTimeZone('Africa/Johannesburg')));
        ($this->offer)($order);
        ($this->answer)($order, ['total' => 115_000, 'way' => 'later'])->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, 'paid the first vendor'));
        expect($order->refresh()->stage)->toBe('accepted')->and(Order::query()->count())->toBe(1);
        ($this->answer)($order, ['total' => 115_000, 'way' => 'later', 'understood' => true])->assertSessionHas('message.kind', 'done');
        $back = $order->returns()->sole();
        expect($back)->reason->toBe('cancelled')->stage->toBe('agreed')->amount_cents->toBe(115_000)->and(Order::ofVendor($this->other->id)->sole()->pay_state)->toBe('open')
            ->and(($this->onShelf)('Soweto', 'GL-2207'))->toBe(14);
    });

    it('ends by itself when the first vendor answers after all, and after two working days', function (): void {
        $order = ($this->gloves)(10);
        ($this->tooLate)();
        ($this->offer)($order);
        ($this->accept)($order, HEAD_OFFICE, '2027-01-09');
        ($this->answer)($order, ['total' => 115_000, 'way' => 'later'])->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, 'offer is over'));
        $this->travelTo(new DateTimeImmutable('2027-01-11 09:00', new DateTimeZone('Africa/Johannesburg')));
        ($this->offer)($order)->assertSessionHas('message.kind', 'done');
        $this->travelTo(new DateTimeImmutable('2027-01-13 17:01', new DateTimeZone('Africa/Johannesburg')));
        ($this->answer)($order, ['total' => 115_000, 'way' => 'later'])->assertSessionHas('message.kind', 'stopped');
        ($this->offer)($order)->assertSessionHas('message.kind', 'done');
    });

    it('is not offered while the goods are on the way, nor by somebody who works there', function (): void {
        $order = ($this->gloves)(10);
        ($this->accept)($order);
        ($this->sells)()->post("/vendor/orders/{$order->id}/send", []);
        ($this->tooLate)();
        ($this->offer)($order)->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, 'twice'));
        $order = ($this->gloves)(10);
        $this->travelTo(new DateTimeImmutable('2027-01-13 09:00', new DateTimeZone('Africa/Johannesburg')));
        VendorMember::create(['vendor_id' => $this->other->id, 'account_id' => $this->mover->account_id, 'name' => 'Lindiwe', 'phone' => '+27820000071', 'role' => VendorMember::STAFF, 'status' => 'active', 'invited_at' => now()]);
        ($this->offer)($order)->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, 'You work for this vendor'));
        expect(OrderOffer::query()->count())->toBe(0);
    });

    it('keeps the limit of the practice manager, and takes a no with a reason', function (): void {
        ($this->inside)(function (): void {
            $account = Account::forPhone(Phone::from(CLINIC_MANAGER));
            StaffMember::create(['account_id' => $account->id, 'name' => 'Pieter Botha', 'phone' => $account->phone, 'roles' => ['practice-manager'], 'status' => 'active']);
        });
        DB::table('workplaces')->insert(['account_id' => Account::forPhone(Phone::from(CLINIC_MANAGER))->id, 'centre_id' => $this->centre->id, 'created_at' => now()]);
        $order = ($this->gloves)(10);
        ($this->tooLate)();
        ($this->offer)($order);
        ($this->answer)($order, ['total' => 115_000, 'way' => 'later'], 'yes', CLINIC_MANAGER)->assertSessionHas('message.text', 'This is above your limit. The owner has to say yes.');
        expect(Order::query()->count())->toBe(1)->and($order->refresh()->stage)->toBe('sent');
        ($this->answer)($order, ['reason' => ''], 'no')->assertSessionHasErrors('reason');
        ($this->answer)($order, ['reason' => 'We wait for the first one'], 'no')->assertSessionHas('message.kind', 'done');
        expect(OrderOffer::query()->sole())->stage->toBe('no')->answer->toBe('We wait for the first one')->and($order->refresh()->stage)->toBe('sent');
    });

    it('works in the care app', function (): void {
        $order = ($this->gloves)(10);
        ($this->tooLate)();
        ($this->offer)($order);
        $t = Account::forPhone(Phone::from(BUYER_CLINIC))->createToken('phone');
        $t->accessToken->forceFill(['second_step_at' => now()])->save();
        app('auth')->forgetGuards();
        app()->forgetScopedInstances();
        $path = "/api/v1/centres/{$this->centre->id}/store/orders/{$order->id}";
        $id = $this->withToken($t->plainTextToken)->getJson($path)->assertOk()->assertJsonPath('order.offer.vendor', 'Khanya Supplies')->json('order.offer.id');
        app()->forgetScopedInstances();
        $this->postJson("{$path}/offers/{$id}/yes", ['total' => 115_000, 'way' => 'delivery'])->assertOk()->assertJsonPath('order.vendor', 'Khanya Supplies')->assertJsonPath('order.instead.of', 'before');
    });
});
