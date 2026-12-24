<?php

declare(strict_types=1);

use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\HqMessage;
use App\Shop\Licence;
use App\Shop\Product;
use App\Shop\Vendor;
use App\Shop\VendorMember;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

const MERCHANT = '0831111111';
const RIVAL = '0832222222';
const GATEKEEPER = '0820000001';
const CLINIC = '0821111111';

const COMPANY = ['name' => 'Ubuntu Medical', 'company' => 'Ubuntu Medical Supplies (Pty) Ltd', 'company_number' => '2019/123456/07', 'vat_number' => '4123456789', 'town' => 'Durban', 'phone' => '0315550100', 'person' => 'Zanele Mthembu'];
const GLOVES = ['name' => 'Nitrile gloves, powder free', 'brand' => 'Handi', 'code' => 'NG-M-100', 'group' => 'gloves', 'about' => 'Blue nitrile gloves for examination. No powder and no latex.', 'words' => 'surgical hand protection', 'unit' => 'box of 100', 'kind' => 'a-simple', 'radiation' => false, 'sterile' => false, 'setup' => false, 'warranty' => 0, 'facts' => [['title' => 'Size', 'value' => 'Medium'], ['title' => '', 'value' => '']], 'price' => '115', 'stock' => 'here', 'days' => 2];

function inShop(TestCase $test, string $phone, Vendor $vendor): TestCase
{
    return at($test, $phone)->withSession(['vendor_id' => $vendor->id]);
}

function drawing(int $wide = 800, int $high = 600): UploadedFile
{
    $image = imagecreatetruecolor($wide, $high);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 220, random_int(0, 255)));
    ob_start();
    imagejpeg($image);

    return UploadedFile::fake()->createWithContent('photo.jpg', (string) ob_get_clean());
}

beforeEach(function (): void {
    Storage::fake('local');
    $this->travelTo(new DateTimeImmutable('2027-01-05 12:00', new DateTimeZone('Africa/Johannesburg')));
    $this->hq = hqMember('hq-vendor-manager', GATEKEEPER);
    $this->sell = function (string $phone = MERCHANT, array $change = []): Vendor {
        at($this, $phone)->post('/sell', [...COMPANY, ...$change])->assertRedirect('/vendor');

        return VendorMember::query()->where('account_id', Account::forPhone(Phone::from($phone))->id)->latest('id')->firstOrFail()->vendor;
    };
    $this->openShop = function (string $phone = MERCHANT, array $change = []): Vendor {
        $vendor = ($this->sell)($phone, $change);
        at($this, GATEKEEPER)->put("/hq/store/vendors/{$vendor->id}/checks", ['checks' => ['company', 'person', 'agreement']]);
        $this->post("/hq/store/vendors/{$vendor->id}/answer", ['answer' => 'approve'])->assertSessionHas('message.kind', 'done');

        return $vendor->refresh();
    };
    $this->draft = function (Vendor $vendor, array $change = [], string $phone = MERCHANT, bool $photo = true): Product {
        inShop($this, $phone, $vendor)->post('/vendor/products', [...GLOVES, ...$change])->assertSessionHasNoErrors();
        $product = $vendor->products()->orderByDesc('id')->firstOrFail();
        $photo && $this->post("/vendor/products/{$product->id}/photos", ['picture' => drawing()])->assertSessionHas('message.kind', 'done');

        return $product->refresh();
    };
    $this->answer = function (Product $product, bool $yes = true, string $reason = 'Photo is not clear') {
        $seen = at($this, GATEKEEPER)->get("/hq/store/products/{$product->id}")->assertOk()->viewData('page')['props']['product']['seen'];

        return $this->post("/hq/store/products/{$product->id}/answer", ['yes' => $yes, 'reason' => $yes ? null : $reason, 'seen' => $seen]);
    };
    $this->live = function (Vendor $vendor, array $change = [], string $phone = MERCHANT): Product {
        $product = ($this->draft)($vendor, $change, $phone);
        inShop($this, $phone, $vendor)->post("/vendor/products/{$product->id}/send")->assertSessionHas('message.kind', 'done');
        ($this->answer)($product)->assertSessionHas('message.kind', 'done');

        return $product->refresh();
    };
    $this->licence = function (Vendor $vendor, string $ends, string $kind = 'device', bool $yes = true, string $phone = MERCHANT): Licence {
        inShop($this, $phone, $vendor)->post('/vendor/licences', ['kind' => $kind, 'number' => '00012345MD', 'ends' => $ends, 'picture' => drawing()])->assertSessionHas('message.kind', 'done');
        $licence = $vendor->licences()->orderByDesc('id')->firstOrFail();
        $yes && at($this, GATEKEEPER)->post("/hq/store/licences/{$licence->id}/answer", ['yes' => true])->assertSessionHas('message.kind', 'done');

        return $licence->refresh();
    };
    $this->look = fn (string $ask = ''): array => at($this, CLINIC, $this->centre ??= openCentre('Sunrise', CLINIC))->withSession(['centre_is_new' => true])->get("/centre/store{$ask}")->assertOk()->viewData('page')['props'];
});

it('opens a shop only after three checks, and says no with a reason that can be repaired', function (): void {
    $vendor = ($this->sell)();
    expect($vendor->stage)->toBe('new');
    at($this, MERCHANT)->post('/sell', COMPANY)->assertSessionHas('message.kind', 'stopped');
    at($this, MERCHANT)->post('/sell', [...COMPANY, 'company_number' => '12'])->assertSessionHasErrors('company_number');

    at($this, GATEKEEPER)->post("/hq/store/vendors/{$vendor->id}/answer", ['answer' => 'approve'])->assertSessionHas('message.kind', 'stopped');
    $this->post("/hq/store/vendors/{$vendor->id}/answer", ['answer' => 'refuse'])->assertSessionHasErrors('reason');
    $this->post("/hq/store/vendors/{$vendor->id}/answer", ['answer' => 'refuse', 'reason' => 'The number is of another company'])->assertSessionHas('message.kind', 'done');
    expect(HqMessage::query()->where('about', "vendor:{$vendor->id}")->count())->toBe(1);

    $change = [...COMPANY, 'company_number' => '2020/654321/07', 'about' => 'We bring it to you.', 'return_days' => 10];
    inShop($this, MERCHANT, $vendor)->put('/vendor/company', $change)->assertSessionHas('message.title', 'We look at it again');
    expect($vendor->refresh())->stage->toBe('new')->reason->toBeNull();

    at($this, GATEKEEPER)->put("/hq/store/vendors/{$vendor->id}/checks", ['checks' => ['company']]);
    // The number changed after it was ticked: tick it again.
    inShop($this, MERCHANT, $vendor)->put('/vendor/company', [...$change, 'company_number' => '2020/654322/07']);
    expect($vendor->refresh()->checks)->toBe([]);
    at($this, GATEKEEPER)->put("/hq/store/vendors/{$vendor->id}/checks", ['checks' => ['company', 'person', 'agreement']]);
    $this->post("/hq/store/vendors/{$vendor->id}/answer", ['answer' => 'approve'])->assertSessionHas('message.kind', 'done');

    // From now on it stays the company that was checked.
    inShop($this, MERCHANT, $vendor)->put('/vendor/company', [...$change, 'company_number' => '2020/654322/07', 'name' => 'Other name'])->assertSessionHas('message.kind', 'stopped');
    $this->put('/vendor/company', [...$change, 'company_number' => '2020/654322/07', 'about' => 'New words'])->assertSessionHas('message.kind', 'done');
    expect($vendor->refresh()->about)->toBe('New words');
});

it('shows nothing before a yes of HQ, and then finds it by the start of any word', function (): void {
    $vendor = ($this->openShop)();
    $product = ($this->draft)($vendor, photo: false);
    inShop($this, MERCHANT, $vendor)->post("/vendor/products/{$product->id}/send")->assertSessionHas('message.kind', 'stopped');
    $this->post("/vendor/products/{$product->id}/photos", ['picture' => drawing()]);
    $this->post("/vendor/products/{$product->id}/send")->assertSessionHas('message.kind', 'done');
    expect(($this->look)()['found'])->toBe(0);
    at($this, CLINIC, $this->centre)->get("/centre/store/{$product->id}")->assertNotFound();

    ($this->answer)($product)->assertSessionHas('message.kind', 'done');
    expect(($this->look)('?find=glov+nit')['found'])->toBe(1)->and(($this->look)('?find=ubuntu')['found'])->toBe(1)->and(($this->look)('?find=surgical+hand')['found'])->toBe(1)
        ->and(($this->look)('?find=thermometer')['found'])->toBe(0)->and(($this->look)('?group=needles')['found'])->toBe(0)->and(($this->look)("?find=':*+|+(")['found'])->toBe(1);
    $page = at($this, CLINIC, $this->centre)->get("/centre/store/{$product->id}")->assertOk()->viewData('page')['props']['product'];
    expect($page)->price->toBe(11_500)->vat->toBe(1_500)->facts->toBe([['title' => 'Size', 'value' => 'Medium']])->vendor->toBe(['id' => $vendor->id, 'name' => 'Ubuntu Medical']);
    $this->get($page['photo'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    // How often, not who.
    expect(DB::table('product_views')->where('product_id', $product->id)->value('views'))->toBe(1)->and(DB::getSchemaBuilder()->getColumnListing('product_views'))->toBe(['product_id', 'day', 'views']);
});

it('keeps the approved words in the store while a change waits', function (): void {
    $vendor = ($this->openShop)();
    $product = ($this->live)($vendor);
    inShop($this, MERCHANT, $vendor)->put("/vendor/products/{$product->id}", [...GLOVES, 'name' => 'Cures everything gloves'])->assertSessionHas('message.kind', 'done');
    expect(($this->look)()['products'][0]['name'])->toBe('Nitrile gloves, powder free')->and(($this->look)('?find=cures')['found'])->toBe(0);
    inShop($this, MERCHANT, $vendor)->post("/vendor/products/{$product->id}/send");
    // While HQ reads, nobody changes the words.
    $this->put("/vendor/products/{$product->id}", GLOVES)->assertSessionHas('message.kind', 'stopped');
    expect(($this->look)()['products'][0]['name'])->toBe('Nitrile gloves, powder free');
    ($this->answer)($product, false)->assertSessionHas('message.kind', 'done');
    expect($product->refresh())->stage->toBe('refused')->reason->toBe('Photo is not clear');
    expect(($this->look)()['found'])->toBe(1);

    // Back to the approved words: nothing to ask for.
    inShop($this, MERCHANT, $vendor)->put("/vendor/products/{$product->id}", GLOVES);
    expect($product->refresh()->stage)->toBe('approved');

    // Price and stock at once, and the old price stays in the log.
    $this->put("/vendor/products/{$product->id}/offer", ['price' => '129,90', 'stock' => 'order', 'days' => 9])->assertSessionHas('message.kind', 'done');
    expect(($this->look)()['products'][0])->price->toBe(12_990)->stock->toBe('order');
    expect(DB::table('vendor_activities')->where('action', 'product.price')->value('details'))->toContain('11500')->toContain('12990');
    inShop($this, MERCHANT, $vendor)->post("/vendor/products/{$product->id}/turn", ['off' => true]);
    expect(($this->look)()['found'])->toBe(0);
});

it('does not approve words that HQ did not read', function (): void {
    $vendor = ($this->openShop)();
    $product = ($this->draft)($vendor);
    inShop($this, MERCHANT, $vendor)->post("/vendor/products/{$product->id}/send");
    at($this, GATEKEEPER)->post("/hq/store/products/{$product->id}/answer", ['yes' => true, 'seen' => 'something else'])->assertSessionHas('message.kind', 'stopped');
    expect($product->refresh()->shown)->toBeNull();
});

it('sells a device only with a licence, and hides it the day after the last day', function (): void {
    $vendor = ($this->openShop)();
    $monitor = ['name' => 'Blood pressure monitor', 'group' => 'checks', 'kind' => 'b'];
    $product = ($this->draft)($vendor, $monitor);
    inShop($this, MERCHANT, $vendor)->post("/vendor/products/{$product->id}/send")->assertSessionHas('message.kind', 'stopped');
    $licence = ($this->licence)($vendor, '2027-02-10', yes: false);
    inShop($this, MERCHANT, $vendor)->post("/vendor/products/{$product->id}/send")->assertSessionHas('message.kind', 'done');
    // First the licence, then the product.
    ($this->answer)($product)->assertSessionHas('message.kind', 'stopped');
    at($this, GATEKEEPER)->post("/hq/store/licences/{$licence->id}/answer", ['yes' => true]);
    ($this->answer)($product)->assertSessionHas('message.kind', 'done');
    expect(($this->look)()['found'])->toBe(1);

    $this->travelTo(new DateTimeImmutable('2027-02-10 23:30', new DateTimeZone('Africa/Johannesburg')));
    expect(($this->look)()['found'])->toBe(1);
    $this->travelTo(new DateTimeImmutable('2027-02-11 00:10', new DateTimeZone('Africa/Johannesburg')));
    expect(($this->look)()['found'])->toBe(0);
    expect(inShop($this, MERCHANT, $vendor)->get('/vendor/products')->viewData('page')['props']['products'][0]['state'])->toBe('licence');
    ($this->licence)($vendor, '2032-02-10');
    expect(($this->look)()['found'])->toBe(1);
});

it('reminds once per step before a licence ends, and not when a newer one is there', function (): void {
    $vendor = ($this->openShop)();
    ($this->licence)($vendor, '2027-04-01');
    $count = fn (): int => HqMessage::query()->where('template', 'licence_ends')->count();
    foreach (['2027-01-20' => 0, '2027-02-01' => 1, '2027-02-02' => 1, '2027-03-03' => 2, '2027-03-28' => 3, '2027-03-31' => 3] as $day => $sent) {
        $this->travelTo(new DateTimeImmutable("{$day} 09:00", new DateTimeZone('Africa/Johannesburg')));
        $this->artisan('licences:remind')->assertSuccessful();
        expect($count())->toBe($sent, $day);
    }

    ($this->licence)($vendor, '2027-04-20');
    ($this->licence)($vendor, '2032-04-01');
    $this->artisan('licences:remind');
    expect($count())->toBe(3);
});

it('closes a paused shop at once', function (): void {
    $vendor = ($this->openShop)();
    ($this->live)($vendor);
    at($this, GATEKEEPER)->post("/hq/store/vendors/{$vendor->id}/answer", ['answer' => 'pause', 'reason' => 'Three complaints'])->assertSessionHas('message.kind', 'done');
    expect(($this->look)()['found'])->toBe(0);
    at($this, GATEKEEPER)->post("/hq/store/vendors/{$vendor->id}/answer", ['answer' => 'open']);
    expect(($this->look)()['found'])->toBe(1);
});

it('keeps vendors apart, and their licences private', function (): void {
    $vendor = ($this->openShop)();
    $product = ($this->draft)($vendor);
    $licence = ($this->licence)($vendor, '2030-01-01', yes: false);
    $other = ($this->sell)(RIVAL, ['name' => 'Rival', 'company_number' => '2018/111111/07']);
    inShop($this, RIVAL, $other)->get("/vendor/products/{$product->id}")->assertNotFound();
    $this->put("/vendor/products/{$product->id}", GLOVES)->assertNotFound();
    $this->put("/vendor/products/{$product->id}/offer", ['price' => '1', 'stock' => 'here', 'days' => 1])->assertNotFound();
    $this->get("/vendor/licences/{$licence->id}/picture")->assertNotFound();
    // Somebody else's shop in the session opens nothing.
    inShop($this, RIVAL, $vendor)->get('/vendor')->assertRedirect('/start');
    at($this, CLINIC, openCentre('Hill', CLINIC))->get('/hq/store')->assertNotFound();
    inShop($this, MERCHANT, $vendor)->get("/vendor/licences/{$licence->id}/picture")->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    // On the disk it is locked.
    expect(getimagesizefromstring((string) Storage::disk('local')->get($licence->path())))->toBeFalse();
});

it('lets nobody at HQ answer for their own company', function (): void {
    $vendor = ($this->sell)(GATEKEEPER);
    at($this, GATEKEEPER)->put("/hq/store/vendors/{$vendor->id}/checks", ['checks' => ['company']])->assertSessionHas('message.kind', 'stopped');
    expect($vendor->refresh()->checks)->toBe([]);
    hqMember('hq-sales', '0820000002');
    at($this, '0820000002')->get('/hq/store')->assertForbidden();
});

it('has a team with an admin, and ends access at once', function (): void {
    $vendor = ($this->openShop)();
    inShop($this, MERCHANT, $vendor)->post('/vendor/team', ['name' => 'Sam', 'phone' => RIVAL, 'admin' => false])->assertSessionHas('message.kind', 'done');
    inShop($this, RIVAL, $vendor)->get('/vendor')->assertOk();
    $this->get('/vendor/team')->assertForbidden();
    $this->post('/vendor/licences', [])->assertForbidden();
    $this->get('/vendor/products/new')->assertOk();
    $sam = $vendor->members()->where('role', VendorMember::STAFF)->sole();
    $boss = $vendor->members()->where('role', VendorMember::ADMIN)->sole();
    inShop($this, MERCHANT, $vendor)->post("/vendor/team/{$boss->id}/stop")->assertSessionHas('message.kind', 'stopped');
    $this->post("/vendor/team/{$sam->id}/stop")->assertSessionHas('message.kind', 'done');
    inShop($this, RIVAL, $vendor)->get('/vendor')->assertRedirect('/start');

    // An invitation ends after seven days, and can be given again.
    inShop($this, MERCHANT, $vendor)->post('/vendor/team', ['name' => 'Sam', 'phone' => RIVAL, 'admin' => true]);
    $this->travel(8)->days();
    inShop($this, RIVAL, $vendor)->get('/vendor')->assertRedirect('/start');
    expect($vendor->members()->count())->toBe(2);
});

it('cleans up photos that nobody uses, and keeps the first one first', function (): void {
    $vendor = ($this->openShop)();
    $product = ($this->live)($vendor);
    $old = $product->shown['photos'][0];
    inShop($this, MERCHANT, $vendor)->post("/vendor/products/{$product->id}/photos", ['picture' => drawing()]);
    $new = $product->refresh()->wanted['photos'][1];
    $this->put("/vendor/products/{$product->id}/photos/{$new}");
    expect($product->refresh()->wanted['photos'])->toBe([$new, $old]);
    $this->delete("/vendor/products/{$product->id}/photos/{$old}");
    // Centres still see the old one.
    $this->get("/shop/photos/{$old}.jpg")->assertOk();
    $this->post("/vendor/products/{$product->id}/send");
    ($this->answer)($product)->assertSessionHas('message.kind', 'done');
    $this->get("/shop/photos/{$old}.jpg")->assertNotFound();
    $this->get("/shop/photos/{$new}.jpg")->assertOk();
    inShop($this, MERCHANT, $vendor)->post("/vendor/products/{$product->id}/photos", ['picture' => UploadedFile::fake()->createWithContent('a.jpg', '<?php echo 1;')])->assertSessionHas('message.kind', 'stopped');
});

it('shows the store to people who buy and care, also in the app', function (): void {
    $vendor = ($this->openShop)();
    ($this->live)($vendor);
    ($this->live)($vendor, ['name' => 'Exam bed', 'group' => 'furniture', 'price' => '4 500', 'stock' => 'order', 'days' => 14]);
    $cheap = ($this->look)('?sort=low');
    expect(array_column($cheap['products'], 'name'))->toBe(['Nitrile gloves, powder free', 'Exam bed'])->and($cheap['groups'])->toBe([['key' => 'gloves', 'count' => 1], ['key' => 'furniture', 'count' => 1]]);
    expect(($this->look)('?here=1')['found'])->toBe(1)->and(($this->look)("?vendor={$vendor->id}")['vendor']['name'])->toBe('Ubuntu Medical');

    $token = Account::forPhone(Phone::from(CLINIC))->createToken('Phone', ['app'], now()->addDay());
    $token->accessToken->forceFill(['second_step_at' => now()])->save();
    app('auth')->forgetGuards();
    $this->withToken($token->plainTextToken)->getJson("/api/v1/centres/{$this->centre->id}/store?find=bed")->assertOk()->assertJsonPath('products.0.name', 'Exam bed');
});
