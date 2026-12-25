<?php

declare(strict_types=1);

use App\Buying\Order;
use App\Buying\OrderPick;
use App\Buying\OrderReturn;
use App\Delivery\Barcode;
use App\Delivery\CrewMember;
use App\Delivery\Delivery;
use App\Delivery\SetupJob;
use App\Identity\Account;
use App\Identity\AppToken;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Messages\HqMessage;
use App\Safety\NoticeDesk;
use App\Shop\Branch;
use App\Shop\BranchStock;
use App\Shop\Product;
use App\Shop\VendorMember;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

const FIELD_HEAD = '0831234581';
const FIELD_BRANCH = '0831234582';
const FIELD_CREW = '0831234583';
const FIELD_OTHER = '0831234584';
const FIELD_CLINIC = '0821234581';

beforeEach(function (): void {
    Storage::fake('local');
    // A Tuesday.
    $this->travelTo(new DateTimeImmutable('2027-01-05 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Sunrise', FIELD_CLINIC);
    at($this, FIELD_CLINIC, $this->centre)->withSession(['centre_is_new' => true])->get('/centre');
    $this->artisan('demo:shop', ['phone' => FIELD_HEAD, 'name' => 'Ubuntu Medical', '--branches' => FIELD_BRANCH])->assertSuccessful();
    $this->vendor = VendorMember::query()->where('account_id', Account::forPhone(Phone::from(FIELD_HEAD))->id)->sole()->vendor;
    $this->soweto = $this->vendor->branches()->where('town', 'Soweto')->sole();
    $this->turn = function (string $state = 'running'): void {
        Update::query()->updateOrCreate(['key' => 'delivery-app'], ['state' => $state, 'percent' => 0, 'first' => [$this->vendor->id], 'started_at' => now(), 'step_at' => now()]);
        app()->forgetScopedInstances();
    };
    ($this->turn)();
    $this->sells = fn (string $phone = FIELD_HEAD) => at($this, $phone)->withSession(['vendor_id' => $this->vendor->id]);
    $this->clinic = fn () => at($this, FIELD_CLINIC, $this->centre);
    $this->props = fn ($response): array => $response->assertOk()->viewData('page')['props'];
    $this->product = fn (string $find): Product => $this->vendor->products()->where('name', 'ilike', "%{$find}%")->sole();
    $this->buy = function (array $goods, string $way = 'later'): Order {
        foreach ($goods as $find => $amount) {
            ($this->clinic)()->put('/centre/store/basket', ['product' => ($this->product)($find)->id, 'amount' => $amount]);
        }

        ($this->clinic)()->post('/centre/store/basket', ['why' => '', 'address' => '12 Vilakazi Street, Soweto', 'person' => 'Nomsa Dlamini', 'phone' => '0821234568', 'note' => 'Back door'])->assertSessionHasNoErrors();
        $id = app(CentreContext::class)->run($this->centre->id, fn (): string => (string) DB::table('buy_requests')->where('state', 'waiting')->value('id'));
        $page = ($this->props)(($this->clinic)()->get("/centre/store/requests/{$id}"))['request'];
        ($this->clinic)()->post("/centre/store/requests/{$id}/yes", ['total' => $page['total'], 'ways' => array_fill_keys(array_column(array_column($page['vendors'], 'vendor'), 'id'), $way)])->assertSessionHas('message.kind', 'done');
        $order = Order::ofCentre($this->centre->id)->latest('number')->firstOrFail();
        // Machines are not counted by the branches, so head office hands them on.
        $order->branch_id === null && ($this->sells)()->post("/vendor/orders/{$order->id}/hand", ['branch' => $this->soweto->id])->assertSessionHas('message.kind', 'done');
        ($this->sells)()->post("/vendor/orders/{$order->id}/accept", ['deliver_by' => '2027-01-07'])->assertSessionHas('message.kind', 'done');

        return $order->refresh();
    };
    $this->hire = function (string $phone, array $duties, ?Branch $branch = null): CrewMember {
        ($this->sells)()->post('/vendor/deliveries/crew', ['name' => 'Thandi Nkosi', 'phone' => $phone, 'branch' => ($branch ?? $this->soweto)->id, 'duties' => $duties])->assertSessionHasNoErrors()->assertSessionHas('message.kind', 'done');

        return CrewMember::query()->where('account_id', Account::forPhone(Phone::from($phone))->id)->sole();
    };
    $this->me = ($this->hire)(FIELD_CREW, ['warehouse', 'driver', 'technician']);
    $this->onPhone = function (string $phone, string $method, string $path, array $data = []) {
        app()->forgetScopedInstances();
        app('auth')->forgetGuards();
        $token = Account::forPhone(Phone::from($phone))->createToken('phone', ['app'], now()->addDays(AppToken::DAYS))->plainTextToken;

        return $this->withToken($token)->json($method, "/api/v1{$path}", $data);
    };
    $this->crew = fn (string $method, string $path, array $data = [], string $phone = FIELD_CREW) => ($this->onPhone)($phone, $method, '/crew/'.CrewMember::query()->where('account_id', Account::forPhone(Phone::from($phone))->id)->sole()->id.$path, $data);
    $this->pack = function (Order $o, array $serials = [], array $more = []): void {
        $items = ($this->crew)('POST', "/picks/{$o->id}")->assertOk()->json('pick.items');

        foreach ($items as $item) {
            foreach ($item['machine'] ? $serials : [$item['batch']] as $code) {
                ($this->crew)('POST', "/picks/{$o->id}/scan", ['item' => $item['id'], 'code' => $code])->assertOk();
            }
        }

        ($this->crew)('POST', "/picks/{$o->id}/pack", ['boxes' => 2, ...$more])->assertOk();
    };
    $this->drive = function (Order $o, array $more = []): Delivery {
        ($this->crew)('POST', '/route/load', ['label' => "BW{$o->number}/1", ...$more])->assertOk();
        ($this->crew)('POST', '/route/leave')->assertOk()->assertJsonPath('left', 1);

        return Delivery::query()->where('order_id', $o->id)->sole();
    };
    $this->give = fn (Delivery $d, array $more = []) => ($this->crew)('POST', "/stops/{$d->id}/done", ['key' => (string) str()->uuid(), 'name' => 'Sister Dlamini', 'code' => $d->code, ...$more]);
    $this->photo = function (): UploadedFile {
        $file = tempnam(sys_get_temp_dir(), 'photo').'.png';
        imagepng(imagecreatetruecolor(300, 200), $file);

        return new UploadedFile($file, 'x.png', 'image/png', null, true);
    };
});

it('reads the codes that stand on medical boxes', function (): void {
    $gs = "\x1d";
    expect(Barcode::read(']d2010614141123456217270630'."10GL-2207{$gs}21SN99"))->batch->toBe('GL-2207')->serial->toBe('SN99')->endsOn->toBe('2027-06-30')
        ->and(Barcode::read('(01)06141411234562(17)270200(10)AB 7'))->batch->toBe('AB 7')->endsOn->toBe('2027-02-28')
        ->and(Barcode::read(' GL-2207 '))->batch->toBeNull()->batchOrTyped()->toBe('GL-2207')
        // Looks like a product number, but does not add up: somebody typed a batch.
        ->and(Barcode::read('0112345678901234'))->batchOrTyped()->toBe('0112345678901234')
        // Only a product number is no batch.
        ->and(Barcode::read('0106141411234562'))->batchOrTyped()->toBe('');
});

it('brings an order from the shelf to the door, with the code of the centre', function (): void {
    $order = ($this->buy)(['gloves' => 20]);
    expect($order->branch_id)->toBe($this->soweto->id);
    $list = ($this->crew)('GET', '/picks')->assertOk()->json('orders');
    expect($list)->toHaveCount(1)->and($list[0]['centre'])->toBe('Sunrise');
    $items = ($this->crew)('POST', "/picks/{$order->id}")->json('pick.items');
    // 14 end first, so they go first.
    expect(array_column($items, 'batch'))->toBe(['GL-2207', 'GL-2301'])->and(array_column($items, 'amount'))->toBe([14, 6]);
    $scan = fn (string $item, ?string $code, ?int $n = null) => ($this->crew)('POST', "/picks/{$order->id}/scan", ['item' => $item, 'code' => $code, 'amount' => $n]);
    $scan($items[0]['id'], 'GL-2301')->assertStatus(409)->assertJsonPath('message.text', 'This is batch GL-2301. Take GL-2207: it ends first.');
    $scan($items[0]['id'], '')->assertStatus(409);
    $scan($items[0]['id'], 'gl 2207', 15)->assertStatus(409);
    ($this->crew)('POST', "/picks/{$order->id}/pack", ['boxes' => 1])->assertStatus(409)->assertJsonPath('message.text', 'Something is still missing on the list.');
    $scan($items[0]['id'], 'gl 2207', 10)->assertOk()->assertJsonPath('pick.items.0.found', 10);
    $scan($items[0]['id'], 'GL-2207')->assertOk()->assertJsonPath('pick.items.0.found', 14);
    $scan($items[1]['id'], 'GL-2301')->assertOk();
    ($this->crew)('POST', "/picks/{$order->id}/pack", ['boxes' => 2])->assertOk()->assertJsonPath('pick.stage', 'packed')->assertJsonPath('pick.label', "BW{$order->number}");
    expect($order->refresh()->stage)->toBe('accepted');

    $delivery = ($this->drive)($order);
    expect($order->refresh())->stage->toBe('on_way')->carrier->toBe('Thandi, own driver')->and($order->lines()->sole()->batch)->toBe('GL-2207, GL-2301')
        ->and($delivery->code)->toMatch('/^\d{6}$/');
    // The code goes to whoever ordered and to the phone at the door. Never to the driver or the vendor.
    $told = app(CentreContext::class)->run($this->centre->id, fn (): array => CentreMessage::query()->where('template', 'order_code')->get()->map(fn ($m): ?string => $m->values['code'] ?? null)->all());
    expect($told)->toBe([$delivery->code, $delivery->code]);
    $route = ($this->crew)('GET', '/route')->assertOk();
    expect($route->json('route.stops.0.address'))->toBe('12 Vilakazi Street, Soweto')->and($route->getContent())->not->toContain($delivery->code)->not->toContain('price')->not->toContain('total')
        ->and($route->json('route.stops.0.collect'))->toBeNull();
    expect(json_encode(($this->props)(($this->sells)()->get("/vendor/orders/{$order->id}"))))->not->toContain($delivery->code);
    $trip = ($this->props)(($this->clinic)()->get("/centre/store/orders/{$order->id}"))['order']['trip'];
    expect($trip)->code->toBe($delivery->code)->driver->toBe('Thandi')->and($trip)->not->toHaveKeys(['spot', 'temps', 'problem']);

    ($this->give)($delivery, ['lat' => -26.2381234, 'long' => 27.9081234, 'within' => 12])->assertOk()->assertJsonPath('route.done.0.proof', 'code');
    expect($order->refresh())->stage->toBe('received')->pay_state->toBe('open')
        ->and($delivery->refresh())->stage->toBe('done')->receiver->toBe('Sister Dlamini')->code->toBeNull()
        ->and($delivery->spot['lat'])->toBe(-26.23812)
        ->and(DB::table('deliveries')->value('receiver'))->not->toContain('Dlamini')
        ->and(($this->props)(($this->sells)()->get("/vendor/orders/{$order->id}"))['order']['trip']['spot'])->not->toBeNull()
        ->and(($this->props)(($this->clinic)()->get("/centre/store/orders/{$order->id}"))['order']['trip']['receiver'])->toBe('Sister Dlamini');
});

it('counts a step once, also when the phone sends it again much later', function (): void {
    $order = ($this->buy)(['gloves' => 5]);
    ($this->pack)($order);
    $delivery = ($this->drive)($order);
    $key = (string) str()->uuid();
    $this->travel(5)->hours();
    $said = ['key' => $key, 'late' => true, 'at' => now()->subHours(4)->toIso8601String()];
    ($this->give)($delivery, $said)->assertOk();
    ($this->give)($delivery, [...$said, 'name' => 'Somebody else'])->assertOk();
    expect($delivery->refresh()->receiver)->toBe('Sister Dlamini')->and($delivery->ended_at->diffInMinutes($delivery->heard_at))->toBe(240.0)
        ->and(DB::table('crew_steps')->count())->toBe(1);
    // Another step for the same stop does not count.
    ($this->give)($delivery)->assertStatus(409);
    // A clock that is wrong: never before the van left, never in the future.
    $other = ($this->buy)(['gloves' => 1]);
    ($this->pack)($other);
    $second = ($this->drive)($other);
    ($this->give)($second, ['late' => true, 'at' => '2020-01-01T10:00:00Z'])->assertOk();
    expect($second->refresh()->ended_at->equalTo($second->left_at))->toBeTrue();
    expect(fn () => DB::table('crew_steps')->update(['kind' => 'x']))->toThrow(QueryException::class);
});

it('stops a wrong code, and lets the centre say yes when there is none', function (): void {
    $order = ($this->buy)(['gloves' => 5]);
    ($this->pack)($order);
    $delivery = ($this->drive)($order);
    $wrong = $delivery->code === '111111' ? '222222' : '111111';

    foreach (range(1, 4) as $try) {
        ($this->give)($delivery, ['code' => $wrong])->assertStatus(409)->assertJsonPath('message.text', 'This is not the code. Ask again, or go on without it.');
    }

    ($this->give)($delivery, ['code' => $wrong])->assertStatus(409)->assertJsonPath('message.text', 'Too many tries. Go on without the code, and take a photo. The centre says yes later.');
    // Now even the right one is closed.
    ($this->give)($delivery)->assertStatus(409);
    ($this->give)($delivery, ['code' => ''])->assertStatus(409)->assertJsonPath('message.text', 'Without the code we need a photo of the goods at their place.');
    ($this->give)($delivery, ['code' => '', 'picture' => ($this->photo)()])->assertOk();
    expect($order->refresh()->stage)->toBe('on_way')->and($delivery->refresh()->proof)->toBe('wait');
    ($this->clinic)()->get("/centre/store/orders/{$order->id}/proof")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    expect(Storage::disk('local')->get("deliveries/{$delivery->id}"))->not->toContain('JFIF');

    ($this->clinic)()->post("/centre/store/orders/{$order->id}/not-here")->assertSessionHas('message.kind', 'done');
    expect($delivery->refresh()->problem)->toBe('The centre says that it is not there')->and(($this->props)(($this->sells)()->get('/vendor/deliveries'))['numbers']['look'])->toBe(1);
    ($this->clinic)()->post("/centre/store/orders/{$order->id}/received")->assertSessionHas('message.kind', 'done');
    expect($order->refresh()->stage)->toBe('received')->and($delivery->refresh())->proof->toBe('centre')->problem->toBeNull();
});

it('keeps what has happened without internet, but does not trust a wrong code', function (): void {
    $order = ($this->buy)(['gloves' => 5]);
    ($this->pack)($order);
    $delivery = ($this->drive)($order);
    ($this->give)($delivery, ['code' => $delivery->code === '111111' ? '222222' : '111111', 'late' => true, 'picture' => ($this->photo)()])->assertOk();
    expect($delivery->refresh())->stage->toBe('done')->proof->toBe('wait')->problem->toContain('The code was wrong')->and($order->refresh()->stage)->toBe('on_way');
});

it('writes down at the door what is missing or broken', function (): void {
    $order = ($this->buy)(['gloves' => 10, 'thermometer' => 3]);
    ($this->pack)($order);
    $delivery = ($this->drive)($order);
    $items = $delivery->items()->with('line')->get()->keyBy(fn ($i) => $i->line->name);
    $gloves = $items['Nitrile gloves, powder free'];
    $warm = $items['Digital thermometer, fast'];
    ($this->give)($delivery, ['given' => [$gloves->id => 8]])->assertStatus(409)->assertJsonPath('message.text', 'Say what is wrong with Nitrile gloves, powder free: missing or broken.');
    ($this->give)($delivery, ['given' => [$gloves->id => 0, $warm->id => 0], 'faults' => [$gloves->id => 'missing', $warm->id => 'missing']])->assertStatus(409);
    ($this->give)($delivery, ['given' => [$gloves->id => 8, $warm->id => 2], 'faults' => [$gloves->id => 'missing', $warm->id => 'broken']])->assertOk();
    $back = OrderReturn::query()->where('order_id', $order->id)->orderBy('reason')->get();
    expect($back)->toHaveCount(2)->and($back[0])->reason->toBe('broken')->wants->toBe('new')->amount_cents->toBe(14_900)->and($back[1]->lines[0]['amount'])->toBe(2)
        ->and(($this->props)(($this->clinic)()->get("/centre/store/orders/{$order->id}"))['order']['trip']['short'])->toHaveCount(2);
});

it('takes the money at the door for the vendor, and the office counts the cash', function (): void {
    $order = ($this->buy)(['gloves' => 2], 'delivery');
    ($this->pack)($order);
    $delivery = ($this->drive)($order);
    expect(($this->crew)('GET', '/route')->json('route.stops.0.collect'))->toBe($order->total_cents);
    ($this->give)($delivery)->assertStatus(409)->assertJsonPath('message.text', 'Say how they paid.');
    ($this->give)($delivery, ['paid' => 'later'])->assertStatus(409);
    ($this->give)($delivery, ['paid' => 'cash'])->assertOk()->assertJsonPath('route.cash', $order->total_cents);
    expect($order->refresh())->pay_state->toBe('paid')->stage->toBe('received');
    ($this->sells)(FIELD_BRANCH)->post("/vendor/deliveries/crew/{$this->me->id}/cash", ['total' => 1])->assertSessionHas('message.kind', 'stopped');
    ($this->sells)(FIELD_BRANCH)->post("/vendor/deliveries/crew/{$this->me->id}/cash", ['total' => $order->total_cents])->assertSessionHas('message.kind', 'done');
    expect(($this->crew)('GET', '/route')->json('route.cash'))->toBe(0);
});

it('comes back when nobody is there, and goes out again with a new code', function (): void {
    $order = ($this->buy)(['gloves' => 2]);
    ($this->pack)($order);
    $delivery = ($this->drive)($order);
    $first = $delivery->code;
    ($this->crew)('POST', "/stops/{$delivery->id}/back", ['key' => (string) str()->uuid(), 'why' => 'nobody', 'words' => 'Gate was closed'])->assertOk()->assertJsonPath('route.done.0.given', false);
    expect($delivery->refresh())->stage->toBe('back')->code->toBeNull()->and($order->refresh()->stage)->toBe('on_way');
    $page = ($this->props)(($this->sells)(FIELD_BRANCH)->get('/vendor/deliveries'));
    expect($page['problems'][0])->words->toBe('Came back: nobody was there')->more->toBe('Gate was closed')->and($page['whys'][0]['name'])->toBe('Nobody was there');
    ($this->sells)(FIELD_BRANCH)->post("/vendor/deliveries/orders/{$order->id}/plan", ['driver' => $this->me->id, 'day' => '2027-01-06'])->assertSessionHas('message.kind', 'done');
    $delivery = ($this->drive)($order);
    expect($delivery->trips)->toBe(2)->and($delivery->code)->not->toBe($first);
    ($this->give)($delivery)->assertOk();
    expect(($this->props)(($this->sells)()->get('/vendor/deliveries'))['rates'])->toBe(['given' => 1, 'first' => 0, 'code' => 1]);
});

it('gives the box back to the warehouse when a batch is called back', function (): void {
    $order = ($this->buy)(['gloves' => 20]);
    ($this->pack)($order);
    app(NoticeDesk::class)->recall(($this->product)('gloves'), 'GL-2207', 'Holes', 'Stop', $this->vendor->members()->first());
    ($this->crew)('POST', '/route/load', ['label' => (string) $order->number])->assertStatus(409)->assertJsonPath('message.text', 'Nitrile gloves, powder free, batch GL-2207, was called back. Give the box to the warehouse.');
    expect(Delivery::query()->sole()->stage)->toBe('pick');
    $items = ($this->crew)('POST', "/picks/{$order->id}")->json('pick.items');
    expect(array_column($items, 'batch'))->toBe(['GL-2301'])->and($items[0]['amount'])->toBe(20);
    ($this->crew)('POST', "/picks/{$order->id}/scan", ['item' => $items[0]['id'], 'code' => 'GL-2207'])->assertStatus(409)->assertJsonPath('message.text', 'This batch was called back. Put it aside, not into the box.');

    // On the road already: the driver reads it, and hands nothing over.
    ($this->pack)($order);
    $delivery = ($this->drive)($order);
    app(NoticeDesk::class)->recall(($this->product)('gloves'), 'GL-2301', 'Holes', 'Stop', $this->vendor->members()->first());
    expect(($this->crew)('GET', '/route')->json('route.stops.0.stop'))->toBe('A batch in it was called back. Bring it back.');
    ($this->give)($delivery)->assertStatus(409);
    // Without internet nobody could know. Then a person of the vendor has to call.
    ($this->give)($delivery, ['late' => true])->assertOk();
    expect($delivery->refresh()->problem)->toContain('called back');
});

it('corrects the book when the shelf is empty, and calls the office when nothing helps', function (): void {
    $order = ($this->buy)(['gloves' => 20]);
    $items = ($this->crew)('POST', "/picks/{$order->id}")->json('pick.items');
    ($this->crew)('POST', "/picks/{$order->id}/short", ['item' => $items[0]['id'], 'there' => 4])->assertOk();
    $items = ($this->crew)('POST', "/picks/{$order->id}")->json('pick.items');
    expect(array_column($items, 'amount'))->toBe([4, 16])->and((int) OrderPick::query()->where('order_id', $order->id)->sum('amount'))->toBe(20);
    $moves = DB::table('stock_moves')->where('kind', 'count')->latest('id')->first();
    expect($moves->amount)->toBe(-10)->and($moves->actor)->toBe('Thandi Nkosi');
    ($this->crew)('POST', "/picks/{$order->id}/short", ['item' => $items[1]['id'], 'there' => 3])->assertStatus(409);
    expect(Delivery::query()->sole()->problem)->toContain('Only 7')->and(HqMessage::query()->where('template', 'order_news')->get()->contains(fn ($m): bool => str_contains($m->values['news'] ?? '', 'cannot pack')))->toBeTrue()
        ->and((int) BranchStock::query()->where('batch', 'GL-2301')->where('branch_id', $this->soweto->id)->value('count'))->toBe(44);
});

it('keeps cold goods cold', function (): void {
    ($this->sells)()->put('/vendor/products/'.($this->product)('thermometer')->id.'/offer', ['price' => '149', 'stock' => 'here', 'days' => 2, 'cold' => true])->assertSessionHasNoErrors();
    $order = ($this->buy)(['thermometer' => 1]);
    $item = ($this->crew)('POST', "/picks/{$order->id}")->assertJsonPath('pick.cold', true)->json('pick.items.0');
    ($this->crew)('POST', "/picks/{$order->id}/scan", ['item' => $item['id'], 'code' => 'TH-55'])->assertOk();
    ($this->crew)('POST', "/picks/{$order->id}/pack", ['boxes' => 1])->assertStatus(409);
    ($this->crew)('POST', "/picks/{$order->id}/pack", ['boxes' => 1, 'degrees' => '9,5'])->assertStatus(409)->assertJsonPath('message.text', 'It has to be 2 to 8 °C in the box. Stop, and call your manager.');
    ($this->crew)('POST', "/picks/{$order->id}/pack", ['boxes' => 1, 'degrees' => '4,5'])->assertOk();
    ($this->crew)('POST', '/route/load', ['label' => (string) $order->number])->assertStatus(409);
    $delivery = ($this->drive)($order, ['degrees' => '5']);
    ($this->give)($delivery, ['degrees' => '12'])->assertStatus(409);
    ($this->give)($delivery, ['degrees' => '6.5'])->assertOk();
    expect(($this->props)(($this->sells)()->get("/vendor/orders/{$order->id}"))['order']['trip']['temps'])->toEqual([4.5, 5, 6.5]);
});

it('shows each person only the own work, and no page of the website', function (): void {
    ($this->hire)(FIELD_OTHER, ['driver']);
    $order = ($this->buy)(['gloves' => 5]);
    ($this->pack)($order);
    $delivery = ($this->drive)($order);
    expect(($this->crew)('GET', '/route', [], FIELD_OTHER)->assertOk()->json('route.stops'))->toBe([]);
    ($this->crew)('POST', "/stops/{$delivery->id}/done", ['key' => (string) str()->uuid(), 'name' => 'X', 'code' => $delivery->code], FIELD_OTHER)->assertNotFound();
    ($this->crew)('GET', '/picks', [], FIELD_OTHER)->assertNotFound();
    ($this->crew)('GET', '/jobs', [], FIELD_OTHER)->assertNotFound();
    // Somebody else with the address of this crew.
    ($this->onPhone)(FIELD_OTHER, 'GET', "/crew/{$this->me->id}/home")->assertNotFound();
    at($this, FIELD_CREW)->withSession(['vendor_id' => $this->vendor->id])->get('/vendor')->assertRedirect();
    // Another branch does not find the order.
    $durban = $this->vendor->branches()->where('town', 'Durban')->sole();
    $far = ($this->hire)('0831234585', ['warehouse', 'driver'], $durban);
    ($this->crew)('POST', "/picks/{$order->id}", [], '0831234585')->assertNotFound();
    // Stopped: closed at once.
    ($this->sells)()->post("/vendor/deliveries/crew/{$this->me->id}/stop")->assertSessionHas('message.kind', 'done');
    ($this->crew)('GET', '/home')->assertNotFound();
    expect(($this->onPhone)(FIELD_CREW, 'GET', '/crew')->json('places'))->toBe([])->and($delivery->refresh()->problem)->not->toBeNull()
        ->and(($this->sells)(FIELD_BRANCH)->post("/vendor/deliveries/crew/{$far->id}/stop")->status())->toBe(404);
});

it('gives nobody the order of another person, and notices a cancelled one', function (): void {
    ($this->hire)(FIELD_OTHER, ['driver']);
    [$a, $b] = [($this->buy)(['gloves' => 1]), ($this->buy)(['gloves' => 1])];
    ($this->pack)($a);
    ($this->pack)($b);
    ($this->sells)()->post("/vendor/deliveries/orders/{$a->id}/plan", ['driver' => $this->me->id, 'day' => '2027-01-05'])->assertSessionHas('message.kind', 'done');
    ($this->crew)('POST', '/route/load', ['label' => (string) $a->number], FIELD_OTHER)->assertStatus(409)->assertJsonPath('message.text', 'This one belongs to Thandi.');
    ($this->crew)('POST', '/route/load', ['label' => (string) $a->number])->assertOk();
    ($this->crew)('POST', '/route/load', ['label' => (string) $b->number])->assertOk();
    // A courier cannot take what is in the van.
    ($this->sells)()->post("/vendor/orders/{$a->id}/send", ['carrier' => 'Fast'])->assertSessionHas('message.kind', 'stopped');
    ($this->sells)()->post("/vendor/orders/{$b->id}/stop", ['reason' => 'Sold twice'])->assertSessionHas('message.kind', 'done');
    ($this->crew)('POST', '/route/leave')->assertOk()->assertJsonPath('left', 1)->assertJsonPath('stay.0', "Order {$b->number} was cancelled. Leave it here.");
    ($this->sells)()->post("/vendor/orders/{$a->id}/stop", ['reason' => 'Mistake'])->assertSessionHas('message.kind', 'done');
    expect(($this->crew)('GET', '/route')->json('route.stops.0.stop'))->toBe('This order was cancelled. Bring it back.');
});

it('sets a machine up, and the centre signs the certificate', function (): void {
    $order = ($this->buy)(['steriliser' => 2]);
    $items = ($this->crew)('POST', "/picks/{$order->id}")->json('pick.items');
    ($this->crew)('POST', "/picks/{$order->id}/scan", ['item' => $items[0]['id'], 'code' => 'VAP-001'])->assertOk()->assertJsonPath('pick.items.0.found', 1);
    ($this->crew)('POST', "/picks/{$order->id}/scan", ['item' => $items[0]['id'], 'code' => 'vap 001'])->assertStatus(409)->assertJsonPath('message.text', 'You have this one already. Take the next machine.');
    ($this->crew)('POST', "/picks/{$order->id}/scan", ['item' => $items[0]['id'], 'code' => 'VAP-002'])->assertOk();
    ($this->crew)('POST', "/picks/{$order->id}/pack", ['boxes' => 2])->assertOk();
    ($this->give)(($this->drive)($order))->assertOk();
    $jobs = SetupJob::query()->orderBy('number')->get();
    expect($jobs->pluck('sent_serial')->all())->toBe(['VAP-001', 'VAP-002']);
    $job = $jobs[0];

    foreach ($jobs as $j) {
        ($this->sells)(FIELD_BRANCH)->post("/vendor/deliveries/machines/{$j->id}/plan", ['technician' => $this->me->id, 'day' => '2027-01-06'])->assertSessionHas('message.kind', 'done');
    }

    $list = ($this->crew)('GET', '/jobs')->assertOk();
    $job->refresh();
    expect($list->json('jobs'))->toHaveCount(2)->and($list->getContent())->not->toContain((string) $job->code)
        ->and(($this->props)(($this->clinic)()->get("/centre/store/orders/{$order->id}"))['order']['machines'][0]['code'])->toBe($job->code);
    $good = ['whole' => 'ok', 'power' => 'ok', 'works' => 'ok', 'alarms' => 'not', 'measures' => 'ok', 'manual' => 'ok', 'shown' => 'ok'];
    $finish = fn (SetupJob $j, array $more = []) => ($this->crew)('POST', "/jobs/{$j->id}/done", ['key' => (string) str()->uuid(), 'serial' => $j->sent_serial, 'checks' => $good, 'reading' => '134 and 134,2 °C', 'name' => 'Sister Dlamini', 'next_on' => '2028-01-06', ...$more]);
    $finish($job, ['checks' => [...$good, 'works' => 'not']])->assertStatus(409)->assertJsonPath('message.text', 'This one is always needed: It works.');
    $finish($job, ['reading' => ''])->assertStatus(409);
    $finish($job, ['serial' => 'VAP-009'])->assertStatus(409);
    $finish($job, ['checks' => [...$good, 'power' => 'no']])->assertStatus(409)->assertJsonPath('message.text', 'Say what is wrong, so the next person knows.');
    $finish($job, ['checks' => [...$good, 'power' => 'no'], 'words' => 'No earth on the plug'])->assertOk();
    expect($job->refresh())->stage->toBe('unsafe')->proof->toBeNull();
    ($this->clinic)()->get("/centre/store/orders/{$order->id}/machines/{$job->id}")->assertNotFound();

    // A new visit has a new code.
    ($this->sells)()->post("/vendor/deliveries/machines/{$job->id}/plan", ['technician' => $this->me->id, 'day' => '2027-01-07'])->assertSessionHas('message.kind', 'done');
    $finish($job, ['code' => $job->refresh()->code])->assertOk();
    $c = ($this->props)(($this->clinic)()->get("/centre/store/orders/{$order->id}/machines/{$job->id}"))['c'];
    expect($c)->serial->toBe('VAP-001')->signer->toBe('Sister Dlamini')->how->toBe('code')->next->toBe('2028-01-06')->worker->toBe('Thandi Nkosi');

    // Without the code the centre signs on its own page.
    $finish($jobs[1])->assertOk();
    expect(($this->props)(($this->clinic)()->get("/centre/store/orders/{$order->id}/machines/{$jobs[1]->id}"))['c']['signer'])->toBeNull();
    ($this->clinic)()->post("/centre/store/orders/{$order->id}/machines/{$jobs[1]->id}/sign")->assertSessionHas('message.kind', 'done');
    ($this->clinic)()->post("/centre/store/orders/{$order->id}/machines/{$jobs[1]->id}/sign")->assertSessionHas('message.kind', 'stopped');
    expect(($this->props)(($this->sells)(FIELD_BRANCH)->get("/vendor/deliveries/machines/{$jobs[1]->id}"))['c']['how'])->toBe('centre');
});

it('is not there without the update, and what is on the road can still be finished', function (): void {
    $order = ($this->buy)(['gloves' => 5]);
    ($this->turn)('back');
    ($this->sells)()->get('/vendor/deliveries')->assertNotFound();
    expect(($this->onPhone)(FIELD_CREW, 'GET', '/crew')->json('places'))->toBe([])->and(($this->props)(($this->sells)()->get("/vendor/orders/{$order->id}"))['order']['trip'])->toBeNull();
    ($this->crew)('GET', '/home')->assertNotFound();
    // The old way works as before.
    ($this->sells)()->post("/vendor/orders/{$order->id}/send", ['carrier' => 'Fast'])->assertSessionHas('message.kind', 'done');

    ($this->turn)();
    $second = ($this->buy)(['gloves' => 5]);
    ($this->pack)($second);
    $delivery = ($this->drive)($second);
    ($this->turn)('back');
    ($this->crew)('GET', '/picks')->assertNotFound();
    ($this->crew)('GET', '/route')->assertOk()->assertJsonPath('route.toLoad', []);
    ($this->give)($delivery)->assertOk();
    ($this->crew)('GET', '/route')->assertNotFound();
});

it('is an update for vendors, and centres hear nothing of it', function (): void {
    Update::query()->where('key', 'delivery-app')->update(['percent' => 100]);
    app()->forgetScopedInstances();
    expect(app(Updates::class)->has('delivery-app', $this->vendor))->toBeTrue()->and(app(Updates::class)->has('delivery-app', $this->centre))->toBeFalse()->and(app(Updates::class)->has('day-list', $this->vendor))->toBeFalse();
    Update::query()->where('key', 'delivery-app')->delete();
    hqMember('hq-super-admin', '0820000081');
    $hq = fn () => at($this, '0820000081');
    $page = ($this->props)($hq()->get('/hq/updates/delivery-app'));
    expect(array_column($page['centres'], 'name'))->toContain('Ubuntu Medical')->not->toContain('Sunrise')->and($page['update']['who'])->toBe('vendor');
    $hq()->post('/hq/updates/delivery-app/start', ['centres' => [$this->centre->id]])->assertSessionHas('message.kind', 'stopped');
    $hq()->post('/hq/updates/delivery-app/start', ['centres' => [$this->vendor->id]])->assertSessionHas('message.kind', 'done');
    ($this->sells)()->put('/vendor/pace', ['pace' => 'last'])->assertSessionHas('message.kind', 'done');
    expect($this->vendor->refresh()->news_pace)->toBe('last');
});

it('forgets places and photos in time', function (): void {
    $order = ($this->buy)(['gloves' => 1]);
    ($this->pack)($order);
    $delivery = ($this->drive)($order);
    ($this->give)($delivery, ['lat' => -26.2, 'long' => 27.9, 'picture' => ($this->photo)()])->assertOk();
    $this->travel(91)->days();
    $this->artisan('deliveries:forget')->assertSuccessful();
    expect($delivery->refresh())->spot->toBeNull()->photo->toBeTrue();
    $this->travel(280)->days();
    $this->artisan('deliveries:forget')->assertSuccessful();
    expect($delivery->refresh()->photo)->toBeFalse()->and(Storage::disk('local')->exists("deliveries/{$delivery->id}"))->toBeFalse();
});

it('fills a demo with every stage', function (): void {
    $this->artisan('demo:shop', ['phone' => '0831234591', 'name' => 'Khanya', '--branches' => '0831234592', '--crew' => '0831234593', '--centre' => FIELD_CLINIC])->assertSuccessful();
    $khanya = VendorMember::query()->where('account_id', Account::forPhone(Phone::from('0831234591'))->id)->sole()->vendor;
    expect(Delivery::query()->where('vendor_id', $khanya->id)->pluck('stage')->unique()->sort()->values()->all())->toBe(['back', 'done', 'on_way', 'packed']);
});
