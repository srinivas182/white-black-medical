<?php

declare(strict_types=1);

use App\Buying\Order;
use App\Buying\OrderReturn;
use App\Centres\StaffMember;
use App\Delivery\CrewMember;
use App\Delivery\SetupJob;
use App\Identity\Account;
use App\Identity\AppToken;
use App\Identity\Phone;
use App\Machines\CentreMachine;
use App\Messages\CentreMessage;
use App\Messages\HqMessage;
use App\Quotes\Quote;
use App\Service\Loan;
use App\Service\LoanMachine;
use App\Service\ServiceJob;
use App\Shop\BranchStock;
use App\Shop\Product;
use App\Shop\VendorMember;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

const SALE_HEAD = '0831234681';
const SALE_BRANCH = '0831234682';
const SALE_CREW = '0831234683';
const SALE_AGENT = '0831234684';
const SALE_RETURNS = '0831234685';
const SALE_AGENT_TWO = '0831234686';
const SALE_CLINIC = '0821234681';
const SALE_NURSE = '0821234682';
const SALE_OTHER = '0821234683';

beforeEach(function (): void {
    Storage::fake('local');
    // A Tuesday.
    $this->travelTo(new DateTimeImmutable('2027-01-05 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Sunrise', SALE_CLINIC);
    at($this, SALE_CLINIC, $this->centre)->withSession(['centre_is_new' => true])->get('/centre');
    $this->artisan('demo:shop', ['phone' => SALE_HEAD, 'name' => 'Ubuntu Medical', '--branches' => SALE_BRANCH])->assertSuccessful();
    $this->vendor = VendorMember::query()->where('account_id', Account::forPhone(Phone::from(SALE_HEAD))->id)->sole()->vendor;
    $this->soweto = $this->vendor->branches()->where('town', 'Soweto')->sole();
    $this->turn = function (string $state = 'done', array $keys = ['delivery-app', 'after-sale', 'machines', 'quotes']): void {
        foreach ($keys as $key) {
            Update::query()->updateOrCreate(['key' => $key], ['state' => $state, 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        }

        app()->forgetScopedInstances();
    };
    ($this->turn)();
    $this->sells = fn (string $phone = SALE_HEAD) => at($this, $phone)->withSession(['vendor_id' => $this->vendor->id]);
    $this->clinic = fn (string $phone = SALE_CLINIC) => at($this, $phone, $this->centre);
    $this->props = fn ($response): array => $response->assertOk()->viewData('page')['props'];
    $this->inside = fn (Closure $work) => app(CentreContext::class)->run($this->centre->id, $work);
    $this->product = fn (string $find): Product => $this->vendor->products()->where('name', 'ilike', "%{$find}%")->sole();
    $this->hire = function (string $phone, array $duties): CrewMember {
        ($this->sells)()->post('/vendor/deliveries/crew', ['name' => 'Thandi Nkosi', 'phone' => $phone, 'branch' => $this->soweto->id, 'duties' => $duties])->assertSessionHasNoErrors();

        return CrewMember::query()->where('account_id', Account::forPhone(Phone::from($phone))->id)->sole();
    };
    $this->person = function (string $phone, string $role, string $name): VendorMember {
        ($this->sells)()->post('/vendor/team', ['name' => $name, 'phone' => $phone, 'role' => $role])->assertSessionHasNoErrors()->assertSessionHas('message.kind', 'done');

        return VendorMember::query()->where('account_id', Account::forPhone(Phone::from($phone))->id)->sole();
    };
    $this->me = ($this->hire)(SALE_CREW, ['driver', 'technician']);
    $this->crew = function (string $method, string $path, array $data = []) {
        app()->forgetScopedInstances();
        app('auth')->forgetGuards();
        $token = Account::forPhone(Phone::from(SALE_CREW))->createToken('phone', ['app'], now()->addDays(AppToken::DAYS))->plainTextToken;

        return $this->withToken($token)->json($method, "/api/v1/crew/{$this->me->id}{$path}", $data);
    };
    $this->photo = function (): UploadedFile {
        $file = tempnam(sys_get_temp_dir(), 'photo').'.png';
        imagepng(imagecreatetruecolor(300, 200), $file);

        return new UploadedFile($file, 'x.png', 'image/png', null, true);
    };
    $this->join = fn (string $role) => ($this->inside)(function () use ($role): void {
        $account = Account::forPhone(Phone::from(SALE_NURSE));
        StaffMember::create(['account_id' => $account->id, 'name' => 'Thandi Radebe', 'phone' => $account->phone, 'roles' => [$role], 'status' => 'active']);
    });
    $this->door = ['address' => '12 Vilakazi Street, Soweto', 'person' => 'Nomsa Dlamini', 'phone' => '0821234568', 'note' => ''];
    $this->add = function (array $more = []): CentreMachine {
        ($this->clinic)()->post('/centre/machines', ['name' => 'Steriliser 18 litres', 'serial' => 'VP-1001', 'place' => 'Room 2', 'service_months' => 12, 'service' => '2027-02-01', 'check_months' => 0, 'vendor' => $this->vendor->id, ...$more])->assertSessionHasNoErrors()->assertSessionHas('message.kind', 'done');

        return ($this->inside)(fn () => CentreMachine::query()->latest('created_at')->orderByDesc('id')->firstOrFail());
    };
    $this->ask = function (CentreMachine $m, array $more = []): ServiceJob {
        ($this->clinic)()->post("/centre/machines/{$m->id}/ask", ['kind' => 'repair', 'words' => 'It does not get hot', 'stop' => true, ...$this->door, ...$more])->assertSessionHasNoErrors()->assertSessionHas('message.kind', 'done');

        return ServiceJob::query()->latest('number')->firstOrFail();
    };
    $this->ready = function (CentreMachine $m, array $more = []): ServiceJob {
        $job = ($this->ask)($m, $more);
        ($this->sells)()->post("/vendor/service/{$job->id}/price", ['free' => true, 'words' => 'In the warranty'])->assertSessionHas('message.kind', 'done');
        ($this->sells)()->post("/vendor/service/{$job->id}/plan", ['who' => $this->me->id, 'day' => '2027-01-06'])->assertSessionHas('message.kind', 'done');

        return $job->refresh();
    };
    $this->checks = ['whole' => 'ok', 'power' => 'ok', 'works' => 'ok', 'alarms' => 'not', 'measures' => 'not', 'manual' => 'ok', 'shown' => 'ok'];
    $this->finish = fn (ServiceJob $job, array $more = []) => ($this->crew)('POST', "/service/{$job->id}/done", ['key' => (string) str()->uuid(), 'serial' => 'VP-1001', 'checks' => $this->checks, 'words' => 'New heater put in', 'name' => 'Nomsa', 'next_on' => '2028-01-06', 'code' => $job->code, ...$more]);
});

it('keeps the machines of a centre, and anybody can stop one', function (): void {
    $m = ($this->add)();
    ($this->clinic)()->post('/centre/machines', ['name' => 'Another', 'serial' => 'vp 1001', 'service_months' => 12, 'check_months' => 0])->assertSessionHas('message.kind', 'stopped');
    // A machine that needs no service has no day for it.
    $bed = ($this->add)(['name' => 'Bed', 'serial' => '', 'service_months' => 0]);
    expect($bed->service_on)->toBeNull();

    $board = ($this->props)(($this->clinic)()->get('/centre/machines'))['board'];
    expect($board['numbers'])->toBe(['all' => 2, 'out' => 0, 'late' => 0, 'soon' => 1])->and($board['machines'][0]['name'])->toBe('Steriliser 18 litres')->and($board['months']['values'][1])->toBe(1);

    ($this->join)('nurse');
    ($this->clinic)(SALE_NURSE)->post("/centre/machines/{$m->id}/out", ['why' => 'nonsense'])->assertSessionHasErrors('why');
    ($this->clinic)(SALE_NURSE)->post("/centre/machines/{$m->id}/out", ['why' => 'wrong', 'words' => 'Shows 20 degrees'])->assertSessionHas('message.kind', 'done');
    // To let it work again is for whoever keeps the machines.
    ($this->clinic)(SALE_NURSE)->post("/centre/machines/{$m->id}/use", ['reason' => 'Fine'])->assertForbidden();
    ($this->clinic)(SALE_NURSE)->post("/centre/machines/{$m->id}/ask", ['kind' => 'repair', 'words' => 'Broken', ...$this->door])->assertForbidden();
    ($this->clinic)()->post("/centre/machines/{$m->id}/use", [])->assertSessionHasErrors('reason');
    ($this->clinic)()->post("/centre/machines/{$m->id}/use", ['reason' => 'The plug was loose'])->assertSessionHas('message.kind', 'done');
    $file = ($this->props)(($this->clinic)()->get("/centre/machines/{$m->id}"))['machine'];
    expect($file['stage'])->toBe('use')->and(array_column($file['lines'], 'kind'))->toBe(['use', 'out', 'added']);

    // X-rays: a word of the centre is not enough.
    $xray = ($this->add)(['name' => 'X-ray', 'serial' => 'XR-1', 'radiation' => true, 'vendor' => null, 'helper' => 'Ray Tests']);
    ($this->clinic)()->post("/centre/machines/{$xray->id}/out", ['why' => 'fell']);
    ($this->clinic)()->post("/centre/machines/{$xray->id}/use", ['reason' => 'Looks fine'])->assertSessionHas('message.kind', 'stopped');
    ($this->clinic)()->post("/centre/machines/{$xray->id}/visit", ['kind' => 'check', 'day' => '2027-01-04', 'who' => 'P. Botha, Ray Tests', 'good' => true, 'next' => '2028-01-04'])->assertSessionHas('message.kind', 'done');
    expect(($this->inside)(fn () => CentreMachine::query()->findOrFail($xray->id)->only(['stage', 'check_on'])))->toBe(['stage' => 'use', 'check_on' => '2028-01-04']);

    // Data of patients does not leave with it.
    $scan = ($this->add)(['name' => 'Scanner', 'serial' => 'SC-1', 'data' => true]);
    ($this->clinic)()->post("/centre/machines/{$scan->id}/gone", ['reason' => 'Sold'])->assertSessionHas('message.kind', 'stopped');
    ($this->clinic)()->post("/centre/machines/{$scan->id}/gone", ['reason' => 'Sold', 'erased' => true])->assertSessionHas('message.kind', 'done');

    // Another centre does not find any of it, and nobody changes a line.
    $other = openCentre('Other', SALE_OTHER);
    at($this, SALE_OTHER, $other)->get("/centre/machines/{$m->id}")->assertNotFound();
    expect(fn () => ($this->inside)(fn () => DB::table('machine_lines')->update(['words' => 'x'])))->toThrow(QueryException::class);
});

it('repairs a machine: a price, a yes within the limit, a technician and a signed report', function (): void {
    $m = ($this->add)();
    $job = ($this->ask)($m);
    expect($job->stage)->toBe('asked')->and($job->branch_id)->toBe($this->soweto->id)->and(($this->inside)(fn () => CentreMachine::query()->findOrFail($m->id)->stage))->toBe('out');
    // One question for one machine.
    ($this->clinic)()->post("/centre/machines/{$m->id}/ask", ['kind' => 'service', 'words' => 'Again', ...$this->door])->assertSessionHas('message.kind', 'stopped');

    $page = ($this->props)(($this->sells)(SALE_BRANCH)->get('/vendor/service'));
    expect($page['numbers']['answer'])->toBe(1)->and(json_encode($page))->not->toContain('asked_by')->not->toContain((string) $job->asked_by);
    ($this->sells)()->post("/vendor/service/{$job->id}/price", ['free' => false, 'price' => 'abc', 'words' => 'Heater'])->assertSessionHasErrors('price');
    ($this->sells)()->post("/vendor/service/{$job->id}/price", ['free' => false, 'price' => '1 450,00', 'words' => 'Heater and one hour'])->assertSessionHas('message.kind', 'done');
    // 15% VAT inside.
    expect($job->refresh()->vat_cents)->toBe(18_913)->and($job->stage)->toBe('priced');

    ($this->join)('practice-manager');
    ($this->clinic)(SALE_NURSE)->post("/centre/machines/work/{$job->id}/yes", ['price' => 145_000])->assertSessionHas('message.kind', 'stopped');
    ($this->clinic)()->post("/centre/machines/work/{$job->id}/yes", ['price' => 100_000])->assertSessionHas('message.kind', 'stopped');
    ($this->clinic)()->post("/centre/machines/work/{$job->id}/yes", ['price' => 145_000])->assertSessionHas('message.kind', 'done');
    ($this->sells)()->post("/vendor/service/{$job->id}/plan", ['who' => $this->me->id, 'day' => '2027-01-06'])->assertSessionHas('message.kind', 'done');
    $code = $job->refresh()->code;
    expect(($this->props)(($this->clinic)()->get("/centre/machines/{$m->id}"))['machine']['jobs'][0]['code'])->toBe($code)
        ->and(json_encode(($this->props)(($this->sells)()->get('/vendor/service'))))->not->toContain($code);

    // The app: no price stands there, and the setup list does not mix with it.
    $jobs = ($this->crew)('GET', '/jobs')->assertOk()->json();
    expect($jobs['jobs'])->toBe([])->and($jobs['work'][0]['kind'])->toBe('repair')->and(json_encode($jobs))->not->toContain('145000');
    ($this->finish)($job, ['serial' => 'VP-9999'])->assertStatus(409);
    ($this->finish)($job, ['checks' => [...$this->checks, 'works' => 'not']])->assertStatus(409);
    ($this->finish)($job, ['words' => ''])->assertStatus(422);
    ($this->finish)($job, ['code' => $code === '000000' ? '111111' : '000000'])->assertStatus(409);

    // Not safe: closed at once, and the word of the centre does not open it.
    ($this->finish)($job, ['checks' => [...$this->checks, 'power' => 'no'], 'words' => 'The cable is burnt', 'key' => '11111111-1111-4111-8111-111111111111'])->assertOk()->assertJsonPath('work', []);
    ($this->clinic)()->post("/centre/machines/{$m->id}/use", ['reason' => 'We need it'])->assertSessionHas('message.kind', 'stopped');
    ($this->sells)()->post("/vendor/service/{$job->id}/plan", ['who' => $this->me->id, 'day' => '2027-01-07'])->assertSessionHas('message.kind', 'done');
    ($this->clinic)()->post("/centre/machines/{$m->id}/use", ['reason' => 'We need it'])->assertSessionHas('message.kind', 'stopped');

    $key = (string) str()->uuid();
    $job->refresh();
    ($this->finish)($job, ['key' => $key, 'picture' => ($this->photo)()])->assertOk();
    // Sent twice, counted once.
    ($this->finish)($job, ['key' => $key])->assertOk();
    $job->refresh();
    expect($job->stage)->toBe('done')->and($job->isSigned())->toBeTrue()->and($job->photo)->toBeTrue()
        ->and(($this->inside)(fn () => CentreMachine::query()->findOrFail($m->id)->only(['stage', 'service_on'])))->toBe(['stage' => 'use', 'service_on' => '2028-01-06']);
    expect(($this->props)(($this->clinic)()->get("/centre/machines/work/{$job->id}"))['c']['signer'])->toBe('Nomsa');
    ($this->clinic)()->get("/centre/machines/work/{$job->id}/photo")->assertOk()->assertHeader('Content-Type', 'image/jpeg');

    // Broken again within three months: both sides see it.
    $again = ($this->ask)($m);
    expect(($this->props)(($this->clinic)()->get("/centre/machines/{$m->id}"))['machine']['jobs'][0])->toMatchArray(['id' => $again->id, 'again' => true]);
    ($this->clinic)()->post("/centre/machines/work/{$again->id}/cancel")->assertSessionHas('message.kind', 'done');
    // Messages hold a fixed sentence, never a reason or a price.
    expect(HqMessage::query()->where('template', 'work_news')->count())->toBeGreaterThan(2)->and(json_encode(HqMessage::query()->get()->pluck('values')))->not->toContain('heater');
});

it('sends a machine to the workshop only without patient data, and the price can change there', function (): void {
    $m = ($this->add)(['data' => true]);
    $job = ($this->ready)($m);
    ($this->finish)($job, ['away' => '1', 'checks' => []])->assertStatus(409);
    ($this->finish)($job, ['away' => '1', 'checks' => [], 'erased' => '1'])->assertStatus(409);
    ($this->finish)($job, ['away' => '1', 'checks' => [], 'erased' => '1', 'picture' => ($this->photo)()])->assertStatus(409);
    ($this->finish)($job, ['away' => '1', 'checks' => [], 'erased' => '1', 'clean' => '1', 'picture' => ($this->photo)(), 'words' => 'Board is dead'])->assertOk();
    expect($job->refresh()->stage)->toBe('away')->and(($this->inside)(fn () => CentreMachine::query()->findOrFail($m->id)->stage))->toBe('away');
    ($this->clinic)()->post("/centre/machines/work/{$job->id}/cancel")->assertSessionHas('message.kind', 'stopped');
    ($this->clinic)()->post("/centre/machines/{$m->id}/visit", ['kind' => 'repair', 'day' => '2027-01-05', 'who' => 'Somebody', 'good' => true])->assertSessionHas('message.kind', 'stopped');

    ($this->sells)()->post("/vendor/service/{$job->id}/price", ['free' => false, 'price' => '9000', 'words' => 'New board'])->assertSessionHas('message.kind', 'done');
    // The centre says no: it still comes home.
    ($this->clinic)()->post("/centre/machines/work/{$job->id}/no", ['reason' => 'Too much'])->assertSessionHas('message.kind', 'done');
    expect($job->refresh()->only(['stage', 'price_cents']))->toBe(['stage' => 'away', 'price_cents' => null]);
    ($this->sells)()->post("/vendor/service/{$job->id}/refuse", ['reason' => 'We keep it'])->assertSessionHas('message.kind', 'stopped');
    ($this->sells)()->post("/vendor/service/{$job->id}/plan", ['who' => $this->me->id, 'day' => '2027-01-08'])->assertSessionHas('message.kind', 'done');
    ($this->finish)($job->refresh())->assertOk();
    expect($job->refresh()->away_at)->toBeNull()->and($job->stage)->toBe('done');

    // X-rays do not travel like this.
    $xray = ($this->add)(['name' => 'X-ray', 'serial' => 'XR-2', 'radiation' => true]);
    $work = ($this->ready)($xray);
    ($this->finish)($work, ['serial' => 'XR-2', 'away' => '1', 'clean' => '1', 'picture' => ($this->photo)()])->assertStatus(409);
});

it('lends a machine with its state, a photo, a limit and a day', function (): void {
    $m = ($this->add)();
    $job = ($this->ready)($m);
    $facts = ['name' => 'Steriliser 12 litres', 'serial' => 'LN-1', 'value' => '18000', 'good' => '2027-03-01', 'data' => true, 'branch' => $this->soweto->id];
    ($this->sells)()->post('/vendor/service/own', $facts)->assertSessionHas('message.kind', 'done');
    ($this->sells)()->post('/vendor/service/own', [...$facts, 'serial' => 'ln 1'])->assertSessionHas('message.kind', 'stopped');
    $own = LoanMachine::query()->sole();
    // Its own service comes first.
    ($this->sells)()->post("/vendor/service/{$job->id}/offer", ['machine' => $own->id, 'due' => '2027-03-05'])->assertSessionHas('message.kind', 'stopped');
    ($this->sells)()->post("/vendor/service/{$job->id}/offer", ['machine' => $own->id, 'due' => '2027-01-20'])->assertSessionHas('message.kind', 'done');
    ($this->sells)()->post("/vendor/service/{$job->id}/offer", ['machine' => $own->id, 'due' => '2027-01-20'])->assertSessionHas('message.kind', 'stopped');
    $loan = Loan::query()->sole();
    expect($loan->terms)->toContain('No rent is paid')->and($loan->value_cents)->toBe(1_800_000);

    ($this->join)('practice-manager');
    ($this->clinic)()->post("/centre/machines/loans/{$loan->id}/yes")->assertSessionHasErrors('read');
    ($this->clinic)(SALE_NURSE)->post("/centre/machines/loans/{$loan->id}/yes", ['read' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->clinic)()->post("/centre/machines/loans/{$loan->id}/yes", ['read' => true])->assertSessionHas('message.kind', 'done');
    ($this->sells)()->post("/vendor/service/loans/{$loan->id}/plan", ['who' => $this->me->id, 'day' => '2027-01-06'])->assertSessionHas('message.kind', 'done');

    $errand = ($this->crew)('GET', '/errands')->assertOk()->json('errands.0');
    expect($errand)->toMatchArray(['kind' => 'loan_out', 'serial' => 'LN-1'])->not->toHaveKey('value');
    $carry = fn (array $more) => ($this->crew)('POST', "/errands/{$loan->id}/done", ['key' => (string) str()->uuid(), 'kind' => 'loan_out', 'state' => 'good', 'serial' => 'LN-1', 'name' => 'Nomsa', 'code' => $loan->refresh()->code, 'picture' => ($this->photo)(), ...$more]);
    $carry(['serial' => 'LN-2'])->assertStatus(409);
    $carry(['state' => 'broken'])->assertStatus(409);
    $carry(['picture' => null])->assertStatus(409);
    $carry([])->assertOk()->assertJsonPath('errands', []);
    expect($loan->refresh()->stage)->toBe('out')->and($loan->out_proof)->toBe('code');
    $lent = ($this->inside)(fn () => CentreMachine::query()->where('loan_id', $loan->id)->sole());
    expect($lent->name)->toBe('Steriliser 12 litres');
    // The centre cannot change it or throw it away, and the work does not end while it is there.
    ($this->clinic)()->post("/centre/machines/{$lent->id}/gone", ['reason' => 'Lost', 'erased' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->clinic)()->post("/centre/machines/work/{$job->id}/cancel")->assertSessionHas('message.kind', 'stopped');

    // Too late: both hear it once.
    $this->travelTo(new DateTimeImmutable('2027-01-21 09:15', new DateTimeZone('Africa/Johannesburg')));
    $before = HqMessage::query()->count();
    $this->artisan('machines:watch')->assertSuccessful();
    $this->artisan('machines:watch')->assertSuccessful();
    expect(HqMessage::query()->count())->toBe($before + 1)->and(HqMessage::query()->latest('created_at')->orderByDesc('id')->firstOrFail()->values['news'])->toContain('should have come back');

    ($this->sells)()->post("/vendor/service/loans/{$loan->id}/plan", ['who' => $this->me->id, 'day' => '2027-01-22']);
    $carry(['kind' => 'loan_back', 'state' => 'broken'])->assertStatus(409);
    $key = (string) str()->uuid();
    $carry(['kind' => 'loan_back', 'state' => 'broken', 'erased' => '1'])->assertStatus(409);
    $carry(['kind' => 'loan_back', 'state' => 'broken', 'erased' => '1', 'clean' => '1', 'words' => 'The door is bent', 'code' => null, 'key' => $key])->assertOk();
    $carry(['kind' => 'loan_back', 'state' => 'good', 'erased' => '1', 'clean' => '1', 'code' => null, 'key' => $key])->assertOk();
    expect($loan->refresh()->only(['stage', 'back_state', 'back_proof', 'erased']))->toBe(['stage' => 'back', 'back_state' => 'broken', 'back_proof' => 'wait', 'erased' => true])->and($own->refresh()->stage)->toBe('repair')
        ->and(($this->inside)(fn () => CentreMachine::query()->findOrFail($lent->id)->stage))->toBe('gone');
    ($this->clinic)()->post("/centre/machines/loans/{$loan->id}/sign")->assertSessionHas('message.kind', 'done');
    ($this->clinic)()->get("/centre/machines/loans/{$loan->id}/back/photo")->assertOk();
});

it('fetches goods that go back, looks at them, and writes the credit note', function (): void {
    ($this->clinic)()->put('/centre/store/basket', ['product' => ($this->product)('Nitrile')->id, 'amount' => 5]);
    ($this->clinic)()->post('/centre/store/basket', ['why' => '', ...$this->door])->assertSessionHasNoErrors();
    $buy = ($this->inside)(fn (): string => (string) DB::table('buy_requests')->value('id'));
    ($this->clinic)()->post("/centre/store/requests/{$buy}/yes", ['total' => 57_500, 'ways' => [$this->vendor->id => 'later']]);
    $order = Order::query()->sole();
    ($this->sells)()->post("/vendor/orders/{$order->id}/accept", ['deliver_by' => '2027-01-07'])->assertSessionHas('message.kind', 'done');
    ($this->sells)()->post("/vendor/orders/{$order->id}/send", [])->assertSessionHas('message.kind', 'done');
    ($this->clinic)()->post("/centre/store/orders/{$order->id}/received");
    $stock = fn (): int => (int) BranchStock::query()->where(['branch_id' => $order->refresh()->branch_id, 'product_id' => ($this->product)('Nitrile')->id])->sum('count');
    $line = $order->lines()->sole()->id;
    $back = function (string $reason, int $amount) use ($order, $line): OrderReturn {
        ($this->clinic)()->post("/centre/store/orders/{$order->id}/back", ['reason' => $reason, 'words' => 'Look please', 'wants' => 'money', 'amounts' => [$line => $amount]])->assertSessionHasNoErrors();

        return OrderReturn::query()->latest('created_at')->orderByDesc('id')->firstOrFail();
    };
    ($this->person)(SALE_RETURNS, VendorMember::RETURNS, 'Lerato Molefe');
    $officer = fn () => ($this->sells)(SALE_RETURNS);
    $officer()->get('/vendor')->assertRedirect('/vendor/service');
    foreach (['orders', 'money', 'products', 'team', 'quotes', "orders/{$order->id}", 'deliveries', 'company'] as $closed) {
        $officer()->get("/vendor/{$closed}")->assertForbidden();
    }

    $r = $back('unopened', 2);
    $page = ($this->props)($officer()->get('/vendor/returns'));
    expect($page['numbers']['answer'])->toBe(1)->and($page['returns'][0]['number'])->toBe($order->number);
    $officer()->post("/vendor/returns/{$r->id}/plan", ['who' => $this->me->id, 'day' => '2027-01-06'])->assertSessionHas('message.kind', 'stopped');
    $officer()->post("/vendor/returns/{$r->id}/answer", ['yes' => true, 'words' => 'We fetch it'])->assertSessionHas('message.kind', 'done');
    $officer()->post("/vendor/returns/{$r->id}/plan", ['who' => $this->me->id, 'day' => '2027-01-06'])->assertSessionHas('message.kind', 'done');
    $code = $r->refresh()->code;
    expect(($this->props)(($this->clinic)()->get("/centre/store/orders/{$order->id}"))['order']['returns'][0]['way']['code'])->toBe($code)
        ->and(json_encode(($this->props)($officer()->get('/vendor/returns'))))->not->toContain($code);
    ($this->crew)('GET', '/errands')->assertJsonPath('errands.0.kind', 'return')->assertJsonPath('errands.0.items.0.amount', 2);
    ($this->crew)('POST', "/errands/{$r->id}/done", ['key' => (string) str()->uuid(), 'kind' => 'return', 'state' => 'broken', 'name' => 'Nomsa', 'code' => $code])->assertStatus(409);
    ($this->crew)('POST', "/errands/{$r->id}/done", ['key' => (string) str()->uuid(), 'kind' => 'return', 'state' => 'good', 'name' => 'Nomsa', 'code' => $code, 'picture' => ($this->photo)()])->assertOk();
    ($this->clinic)()->get("/centre/store/orders/{$order->id}/back/{$r->id}/photo")->assertOk();
    $had = $stock();
    $officer()->post("/vendor/returns/{$r->id}/look", ['found' => 'as_said', 'to' => 'shelf'])->assertSessionHas('message.kind', 'stopped');
    $officer()->post("/vendor/returns/{$r->id}/look", ['found' => 'fine', 'to' => 'shelf'])->assertSessionHas('message.kind', 'done');
    expect($stock())->toBe($had + 2);
    // The money is said by the person with the bank.
    $officer()->post("/vendor/returns/{$r->id}/settle")->assertSessionHas('message.kind', 'stopped');
    ($this->sells)()->post("/vendor/returns/{$r->id}/settle", ['note' => 'CN-77'])->assertSessionHas('message.kind', 'done');
    expect(($this->props)(($this->clinic)()->get("/centre/store/orders/{$order->id}"))['order']['returns'][0]['way']['note'])->toBe('CN-77');

    // Not as the centre said: it ends in a no that the centre can bring to HQ.
    $f = $back('fault', 1);
    $officer()->post("/vendor/returns/{$f->id}/answer", ['yes' => true, 'words' => 'Send it']);
    $officer()->post("/vendor/returns/{$f->id}/here")->assertSessionHas('message.kind', 'done');
    $officer()->post("/vendor/returns/{$f->id}/look", ['found' => 'not_as_said', 'to' => 'destroy'])->assertSessionHas('message.kind', 'stopped');
    $officer()->post("/vendor/returns/{$f->id}/look", ['found' => 'not_as_said', 'words' => 'Cut with a knife', 'to' => 'destroy'])->assertSessionHas('message.kind', 'done');
    expect($f->refresh()->stage)->toBe('no');
    ($this->clinic)()->post("/centre/store/orders/{$order->id}/back/{$f->id}/hq", ['reason' => 'It came like this'])->assertSessionHas('message.kind', 'done');
    // Something that never came cannot be fetched.
    $missing = $back('missing', 1);
    $officer()->post("/vendor/returns/{$missing->id}/answer", ['yes' => true, 'words' => 'Sorry']);
    $officer()->post("/vendor/returns/{$missing->id}/plan", ['who' => $this->me->id, 'day' => '2027-01-06'])->assertSessionHas('message.kind', 'stopped');
});

it('writes a price for one centre, and the yes makes the order', function (): void {
    [$gloves, $monitor] = [($this->product)('Nitrile'), ($this->product)('Blood pressure')];
    ($this->person)(SALE_AGENT, VendorMember::SALES, 'Pieter Botha');
    ($this->person)(SALE_AGENT_TWO, VendorMember::SALES, 'Ayanda Zulu');
    $agent = fn (string $phone = SALE_AGENT) => ($this->sells)($phone);
    $agent()->get('/vendor')->assertRedirect('/vendor/quotes');
    $agent(SALE_AGENT_TWO)->get('/vendor/quotes')->assertOk();
    foreach (['orders', 'money', 'products', 'service', 'returns', 'team', 'deliveries', 'licences'] as $closed) {
        $agent()->get("/vendor/{$closed}")->assertForbidden();
    }

    ($this->clinic)()->post('/centre/quotes', ['need' => 'Gloves for one year', 'vendors' => [], ...$this->door])->assertSessionHasErrors('vendors');
    ($this->clinic)()->post('/centre/quotes', ['need' => 'Gloves for one year', 'vendors' => [$this->vendor->id], 'amounts' => [$gloves->id => 20], ...$this->door])->assertSessionHasNoErrors()->assertSessionHas('message.kind', 'done');
    $q = Quote::query()->sole();
    $seen = ($this->props)($agent()->get("/vendor/quotes/{$q->id}"))['quote'];
    expect($seen['delivery'])->toBe(['address' => '12 Vilakazi Street, Soweto'])->and(json_encode($seen))->not->toContain($q->asked_by)->not->toContain('Nomsa');

    $answer = fn (array $lines, array $more = []) => ['lines' => $lines, 'days' => 4, 'until' => '2027-01-19', 'words' => 'With delivery', ...$more];
    $line = fn (Product $p, int $amount, string $price): array => ['product' => $p->id, 'amount' => $amount, 'price' => $price];
    $agent()->post("/vendor/quotes/{$q->id}/answer", $answer([$line($gloves, 20, '120')]))->assertSessionHas('message.kind', 'stopped');
    $agent()->post("/vendor/quotes/{$q->id}/answer", $answer([$line($gloves, 20, 'x')]))->assertSessionHasErrors('lines.0.price');
    // R115 in the store. More than 10 percent off: head office decides, and the centre does not see it yet.
    $agent()->post("/vendor/quotes/{$q->id}/answer", $answer([$line($gloves, 20, '100'), $line($monitor, 1, '890')]))->assertSessionHas('message.title', 'Head office looks at it');
    $ask = ($this->props)(($this->clinic)()->get("/centre/quotes/{$q->ask_id}"))['ask']['quotes'][0];
    expect($ask['stage'])->toBe('asked')->and($ask['total'])->toBeNull()->and($ask['lines'])->toBe([]);
    // Taken by one agent: another one does not see it.
    $agent(SALE_AGENT_TWO)->get("/vendor/quotes/{$q->id}")->assertNotFound();
    $agent()->post("/vendor/quotes/{$q->id}/release", ['version' => 1])->assertSessionHas('message.kind', 'stopped');
    ($this->sells)()->post("/vendor/quotes/{$q->id}/release", ['version' => 1])->assertSessionHas('message.kind', 'done');
    $total = 20 * 10_000 + 89_000;
    expect($q->refresh()->only(['stage', 'total_cents', 'version']))->toBe(['stage' => 'sent', 'total_cents' => $total, 'version' => 1]);

    ($this->join)('nurse');
    ($this->clinic)(SALE_NURSE)->post("/centre/quotes/one/{$q->id}/yes", ['version' => 1, 'total' => $total, 'way' => 'later'])->assertForbidden();
    ($this->clinic)(SALE_NURSE)->post("/centre/quotes/one/{$q->id}/ask")->assertSessionHas('message.kind', 'done');
    ($this->clinic)()->post("/centre/quotes/one/{$q->id}/yes", ['version' => 1, 'total' => $total - 1, 'way' => 'later'])->assertSessionHas('message.kind', 'stopped');
    // The vendor writes a new version: a yes to the old one does not count.
    $agent()->post("/vendor/quotes/{$q->id}/answer", $answer([$line($gloves, 20, '104')]))->assertSessionHas('message.title', 'The price is out');
    ($this->clinic)()->post("/centre/quotes/one/{$q->id}/yes", ['version' => 1, 'total' => $total, 'way' => 'later'])->assertSessionHas('message.kind', 'stopped');
    // The price of the store changes. The promise stays.
    $gloves->update(['price_cents' => 13_000]);
    ($this->clinic)()->post("/centre/quotes/one/{$q->id}/yes", ['version' => 2, 'total' => 208_000, 'way' => 'later'])->assertSessionHas('message.kind', 'done');
    $order = Order::query()->sole();
    expect($order->only(['total_cents', 'stage', 'deliver_by', 'store_days']))->toBe(['total_cents' => 208_000, 'stage' => 'accepted', 'deliver_by' => '2027-01-09', 'store_days' => 4])
        ->and($order->lines()->sole()->price_cents)->toBe(10_400)->and($q->refresh()->stage)->toBe('accepted');
    ($this->clinic)()->post("/centre/quotes/one/{$q->id}/yes", ['version' => 2, 'total' => 208_000, 'way' => 'later'])->assertSessionHas('message.kind', 'stopped');
    // A sales agent hears nothing of orders.
    $phones = VendorMember::query()->where('role', VendorMember::SALES)->get()->map(fn ($v) => $v->phone)->all();
    expect(HqMessage::query()->where('template', 'order_new')->get()->filter(fn ($sent) => in_array($sent->phone, $phones, true)))->toHaveCount(0);
});

it('compares more vendors, and ends what is over', function (): void {
    $this->artisan('demo:shop', ['phone' => '0831234690', 'name' => 'Cape Clinic Goods'])->assertSuccessful();
    $two = VendorMember::query()->where('account_id', Account::forPhone(Phone::from('0831234690'))->id)->sole()->vendor;
    ($this->clinic)()->post('/centre/quotes', ['need' => 'A steriliser', 'vendors' => [$this->vendor->id, $two->id], ...$this->door])->assertSessionHasNoErrors();
    $of = fn ($vendor): Quote => Quote::query()->where('vendor_id', $vendor->id)->sole();
    $product = fn ($vendor): Product => $vendor->products()->where('name', 'ilike', '%Steriliser%')->sole();
    ($this->sells)()->post("/vendor/quotes/{$of($this->vendor)->id}/answer", ['lines' => [['product' => $product($this->vendor)->id, 'amount' => 1, 'price' => '28000']], 'days' => 20, 'until' => '2027-01-08'])->assertSessionHas('message.kind', 'done');
    at($this, '0831234690')->withSession(['vendor_id' => $two->id])->post("/vendor/quotes/{$of($two)->id}/answer", ['lines' => [['product' => $product($two)->id, 'amount' => 1, 'price' => '27000']], 'days' => 30, 'until' => '2027-01-30'])->assertSessionHas('message.kind', 'done');
    // One vendor cannot open what belongs to the other one, or sell its products.
    ($this->sells)()->get("/vendor/quotes/{$of($two)->id}")->assertNotFound();
    ($this->sells)()->post("/vendor/quotes/{$of($this->vendor)->id}/answer", ['lines' => [['product' => $product($two)->id, 'amount' => 1, 'price' => '1']], 'days' => 1, 'until' => '2027-01-30'])->assertSessionHas('message.kind', 'stopped');
    $quotes = collect(($this->props)(($this->clinic)()->get("/centre/quotes/{$of($two)->ask_id}"))['ask']['quotes'])->keyBy('vendor.name');
    expect($quotes['Cape Clinic Goods'])->toMatchArray(['cheapest' => true, 'fastest' => false])->and($quotes['Ubuntu Medical'])->toMatchArray(['cheapest' => false, 'fastest' => true]);

    $this->travelTo(new DateTimeImmutable('2027-01-09 09:15', new DateTimeZone('Africa/Johannesburg')));
    ($this->clinic)()->post("/centre/quotes/one/{$of($this->vendor)->id}/yes", ['version' => 1, 'total' => 2_800_000, 'way' => 'first'])->assertSessionHas('message.kind', 'stopped');
    $this->artisan('machines:watch')->assertSuccessful();
    expect($of($this->vendor)->stage)->toBe('ended');
    ($this->clinic)()->post("/centre/quotes/one/{$of($two)->id}/yes", ['version' => 1, 'total' => 2_700_000, 'way' => 'first'])->assertSessionHas('message.kind', 'done');
    expect($of($two)->stage)->toBe('accepted');
});

it('takes over what technicians set up, and reminds once for many machines', function (): void {
    ($this->turn)('back', ['machines']);
    ($this->clinic)()->get('/centre/machines')->assertNotFound();
    ($this->turn)();
    ($this->add)(['service' => '2027-02-01']);
    ($this->add)(['name' => 'Scale', 'serial' => 'S1', 'service' => '2027-02-03', 'check_months' => 12, 'check' => '2027-01-20']);
    $before = ($this->inside)(fn () => CentreMessage::query()->where('template', 'machine_due')->count());
    $this->artisan('machines:watch')->assertSuccessful();
    $this->artisan('machines:watch')->assertSuccessful();
    $sent = ($this->inside)(fn () => CentreMessage::query()->where('template', 'machine_due')->get());
    expect($sent)->toHaveCount($before + 1)->and(($this->inside)(fn () => $sent->last()->values['day']))->toBe('20 January 2027');
    $this->travelTo(new DateTimeImmutable('2027-01-14 09:15', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('machines:watch')->assertSuccessful();
    expect(($this->inside)(fn () => CentreMessage::query()->where('template', 'machine_due')->count()))->toBe($before + 2);
});

it('closes the new work when HQ takes it back, but what has begun goes on', function (): void {
    $m = ($this->add)();
    $job = ($this->ready)($m);
    ($this->turn)('back', ['after-sale']);
    ($this->sells)()->get('/vendor/service')->assertNotFound();
    ($this->sells)()->post('/vendor/team', ['name' => 'X Y', 'phone' => '0831234699', 'role' => VendorMember::SALES])->assertNotFound();
    ($this->clinic)()->post("/centre/machines/{$m->id}/ask", ['kind' => 'service', 'words' => 'Again', ...$this->door])->assertSessionHas('message.kind', 'stopped');
    ($this->finish)($job)->assertOk();
    expect($job->refresh()->stage)->toBe('done')->and(SetupJob::query()->count())->toBe(0);
});

it('puts a machine on the list by itself, or later with one tap', function (): void {
    ($this->turn)('back', ['machines']);
    $this->artisan('demo:shop', ['phone' => '0831234691', 'name' => 'Machine Shop', '--branches' => '0831234692', '--crew' => '0831234693', '--centre' => SALE_CLINIC])->assertSuccessful();
    // The demo turns the delivery app on for its own vendor only.
    ($this->turn)('done', ['delivery-app', 'after-sale']);
    $jobs = SetupJob::query()->orderBy('number')->get();
    $me = CrewMember::query()->where('vendor_id', $jobs[0]->vendor_id)->sole();
    $finish = function (SetupJob $job) use ($me): void {
        $job->update(['technician_id' => $me->id, 'stage' => 'planned']);
        app()->forgetScopedInstances();
        app('auth')->forgetGuards();
        $token = Account::forPhone(Phone::from('0831234693'))->createToken('phone', ['app'], now()->addDays(AppToken::DAYS))->plainTextToken;
        $this->withToken($token)->json('POST', "/api/v1/crew/{$me->id}/jobs/{$job->id}/done", ['key' => (string) str()->uuid(), 'serial' => $job->sent_serial, 'checks' => $this->checks, 'name' => 'Nomsa', 'next_on' => '2028-01-06'])->assertOk();
    };
    $finish($jobs[0]);
    expect(($this->inside)(fn () => CentreMachine::query()->count()))->toBe(0);
    ($this->turn)('done', ['machines']);
    expect(($this->props)(($this->clinic)()->get('/centre/machines'))['board']['found'])->toBe(1);
    ($this->clinic)()->post('/centre/machines/take-over')->assertSessionHas('message.title', 'One machine added');
    $finish($jobs[1]);
    $all = ($this->inside)(fn () => CentreMachine::query()->orderBy('serial')->get());
    expect($all)->toHaveCount(2)->and($all[0]->only(['serial', 'service_on', 'warranty_until']))->toBe(['serial' => $jobs[0]->sent_serial, 'service_on' => '2028-01-06', 'warranty_until' => '2029-01-05']);
});
