<?php

declare(strict_types=1);

use App\Centres\Centre;
use App\Country\Country;
use App\Identity\HqMember;
use App\Joining\JoinRequest;
use App\Packages\Invoice;
use App\Packages\InvoicePayment;
use App\Packages\Invoices;
use App\Partners\Partner;
use App\Partners\PartnerCentre;
use App\Partners\PartnerFees;
use App\Partners\PartnerPaper;
use App\Partners\PartnerPerson;
use App\Partners\PartnerTalk;
use App\Partners\PartnerTerm;
use App\Shop\Branch;
use App\Shop\BranchAim;
use App\Shop\Vendor;
use App\Updates\Update;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const PAR_LEAD = '0821980001';
const PAR_OTHER = '0821980002';
const PAR_HELPER = '0821980003';
const PAR_OWNER = '0821980004';
const PAR_SALES = '0820000001';
const PAR_MONEY = '0820000002';
const PAR_BOSS = '0820000003';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-10-06 09:00', new DateTimeZone('Africa/Johannesburg')));

    foreach (['partners', 'branch-aims'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    hqMember('hq-sales', PAR_SALES);
    hqMember('hq-finance', PAR_MONEY);
    hqMember('hq-super-admin', PAR_BOSS);
    $this->hq = fn (string $who = PAR_SALES): object => at($this, $who)->from('/hq/partners');
    $this->add = function (string $name = 'Bright Path', string $phone = PAR_LEAD): Partner {
        ($this->hq)()->post('/hq/partners', ['name' => $name, 'town' => 'Benoni', 'person' => 'Thandi Molefe', 'phone' => $phone])->assertSessionHas('message.kind', 'done');

        return Partner::query()->where('name', $name)->sole();
    };
    $this->partner = ($this->add)();
    $this->said = ['from' => '2027-10', 'percent' => '7,5', 'once' => '500', 'months' => '3', 'target' => '4', 'words' => 'Shows the program and helps with the set-up.'];
    $this->in = fn (string $who = PAR_LEAD, ?Partner $p = null): object => at($this, $who)->withSession(['partner_id' => ($p ?? $this->partner)->id])->from('/partner');
    $this->agree = function (array $more = []): PartnerTerm {
        $url = "/hq/partners/{$this->partner->id}/terms";
        ($this->hq)()->post($url, [...$this->said, ...$more])->assertSessionHas('message.kind', 'done');
        $t = PartnerTerm::query()->whereNull('yes_at')->whereNull('off_at')->sole();
        ($this->hq)(PAR_MONEY)->post("{$url}/{$t->id}/agree")->assertSessionHas('message.kind', 'done');
        ($this->in)()->post("/partner/money/{$t->id}", ['yes' => true, 'fair' => true])->assertSessionHas('message.kind', 'done');

        return $t->refresh();
    };
    $this->ask = function (string $phone = PAR_OWNER, ?string $by = null, string $name = 'Hillside'): ?JoinRequest {
        app()->forgetScopedInstances();
        $this->post('/join', ['package' => 'centre', 'centre_name' => $name, 'town' => 'Springs', 'contact_name' => 'Dr Zulu', 'phone' => $phone, 'by' => $by ?? $this->partner->code])->assertRedirect('/join');

        return JoinRequest::query()->where('centre_name', $name)->first();
    };
    $this->open = function (string $phone = PAR_OWNER, string $name = 'Hillside'): Centre {
        $r = ($this->ask)($phone, null, $name);
        $r->update(['checks' => JoinRequest::CHECKS]);
        ($this->hq)(PAR_BOSS)->post("/hq/requests/{$r->id}/approve", ['name' => $name])->assertSessionHas('message.kind', 'done');

        return Centre::query()->where('name', $name)->sole();
    };
    $this->bill = fn (Centre $c, string $month, int $total = 115_000): Invoice => Invoice::create(['number' => (int) Invoice::query()->max('number') + 1, 'for_centre_id' => $c->id, 'month' => $month, 'day' => $month, 'due_day' => $month, 'total_cents' => $total, 'vat_cents' => intdiv($total * 3, 23),
        'details' => ['from' => ['name' => 'Us', 'address' => '', 'vat' => null, 'bank' => ''], 'to' => ['name' => $c->name, 'address' => null, 'vat' => null], 'lines' => [], 'vatRate' => 15]]);
    $this->pay = fn (Invoice $i, ?int $cents = null) => InvoicePayment::create(['invoice_id' => $i->id, 'amount_cents' => $cents ?? $i->total_cents, 'day' => '2027-10-06', 'key' => (string) str()->uuid7(), 'written_by' => 'Bookkeeper']);
    $this->fees = fn (): array => app(PartnerFees::class)->open($this->partner);
    $this->props = fn (object $answer): array => $answer->assertOk()->viewData('page')['props'];
});

it('needs two people of HQ and then the partner before anything counts', function (): void {
    $url = "/hq/partners/{$this->partner->id}/terms";
    ($this->hq)(PAR_BOSS)->post($url, $this->said)->assertSessionHas('message.kind', 'done');
    $t = PartnerTerm::query()->sole();
    expect($t->state())->toBe('hq')->and($t->percent)->toBe(7.5)->and($t->once_cents)->toBe(50_000);
    ($this->hq)(PAR_BOSS)->post("{$url}/{$t->id}/agree")->assertSessionHas('message.kind', 'stopped');
    ($this->hq)(PAR_SALES)->post("{$url}/{$t->id}/agree")->assertForbidden();
    ($this->in)()->post("/partner/money/{$t->id}", ['yes' => true, 'fair' => true])->assertSessionHas('message.kind', 'stopped');
    ($this->hq)(PAR_MONEY)->post("{$url}/{$t->id}/agree")->assertSessionHas('message.kind', 'done');
    ($this->in)()->post("/partner/money/{$t->id}", ['yes' => true])->assertSessionHasErrors('fair');
    ($this->in)()->post("/partner/money/{$t->id}", ['yes' => true, 'fair' => true])->assertSessionHas('message.kind', 'done');
    ($this->in)()->post("/partner/money/{$t->id}", ['yes' => false, 'why' => 'Too little'])->assertSessionHas('message.kind', 'stopped');
    expect($t->refresh()->state())->toBe('yes');
    ($this->hq)()->post($url, [...$this->said, 'from' => '2027-09'])->assertSessionHas('message.kind', 'stopped');
    // The database keeps it too: nobody writes what was agreed anew.
    expect(fn () => DB::transaction(fn () => DB::table('partner_terms')->update(['percent' => 50])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DB::table('partner_terms')->insert(['id' => (string) str()->uuid7(), 'partner_id' => $this->partner->id, 'from_month' => '2027-10-01', 'percent' => 1, 'once_cents' => 0, 'months' => 1, 'target' => 0, 'words' => 'x', 'made_id' => $t->made_id, 'made_by' => 'x', 'created_at' => now(), 'yes_at' => now()])))->toThrow(QueryException::class);
});

it('tells the practice who gets a fee, and leaves the company out when it wants', function (): void {
    expect(($this->props)($this->get("/join?by={$this->partner->code}"))['partner'])->toBe(['name' => 'Bright Path', 'code' => $this->partner->code])
        ->and(($this->props)($this->get('/join?by=NOBODY22'))['partner'])->toBeNull()->and(($this->props)($this->get('/join'))['partner'])->toBeNull();
    expect(($this->ask)()->partner_id)->toBe($this->partner->id)->and(($this->ask)('0821980009', '', 'Alone')->partner_id)->toBeNull()->and(($this->ask)('0821980008', 'WRONG222', 'Wrong')->partner_id)->toBeNull();
    $page = ($this->props)(($this->in)()->get('/partner'))['page'];
    expect(array_column($page['asked'], 'name'))->toBe(['Hillside'])->and(json_encode($page))->not->toContain('Zulu')->not->toContain('1980004');
});

it('counts a centre for the partner when HQ has opened it, but not the own practice', function (): void {
    $centre = ($this->open)();
    expect(PartnerCentre::query()->sole()->for_centre_id)->toBe($centre->id);
    ($this->open)(PAR_LEAD, 'Own place');
    expect(PartnerCentre::query()->count())->toBe(1);
    $r = JoinRequest::query()->where('centre_name', 'Own place')->sole();
    expect(($this->props)(($this->hq)(PAR_BOSS)->get("/hq/requests/{$r->id}"))['request']['partner'])->toBe(['name' => 'Bright Path', 'own' => true]);
});

it('shows how far a centre is only after a yes of its owner', function (): void {
    $centre = ($this->open)();
    $row = fn (): array => ($this->props)(($this->in)()->get('/partner'))['page']['centres'][0];
    expect($row()['far'])->toBeNull()->and($row()['name'])->toBe('Hillside');
    at($this, PAR_OWNER, $centre)->from('/centre/package')->post('/centre/package/partner', ['yes' => true])->assertSessionHas('message.kind', 'done');
    expect($row()['far'])->toHaveKeys(['done', 'of', 'step'])->and(($this->props)(at($this, PAR_OWNER, $centre)->get('/centre/package'))['partner'])->toMatchArray(['name' => 'Bright Path', 'shares' => true]);
    at($this, PAR_OWNER, $centre)->from('/centre/package')->post('/centre/package/partner', ['yes' => false])->assertSessionHas('message.kind', 'done');
    expect($row()['far'])->toBeNull();
});

it('counts a fee only out of what a centre has paid, to the cent', function (): void {
    $this->travelTo(new DateTimeImmutable('2027-10-06 09:00', new DateTimeZone('Africa/Johannesburg')));
    ($this->agree)();
    $centre = ($this->open)();
    $one = ($this->bill)($centre, '2027-11-01', 115_001);
    expect(($this->fees)())->toMatchArray(['ready' => [], 'total' => 0, 'waits' => 50_000 + 7_500]);
    ($this->pay)($one, 100_000);
    expect(($this->fees)()['total'])->toBe(0);
    ($this->pay)($one, 15_001);
    // 115 001 less 15 000 VAT is 100 001. 7,5% of it is 7 500, and 500 once.
    expect(($this->fees)()['total'])->toBe(57_500)->and(($this->fees)()['waits'])->toBe(0);

    foreach (['2027-12-01', '2028-01-01', '2028-02-01'] as $month) {
        ($this->pay)(($this->bill)($centre, $month));
    }

    // Three months are agreed. The fourth brings nothing, and once is once.
    expect(array_column(($this->fees)()['ready'], 'cents'))->toBe([57_500, 7_500, 7_500]);
});

it('writes a paper once, and takes a cancelled invoice off the next one', function (): void {
    ($this->agree)(['once' => '0', 'months' => '12']);
    $centre = ($this->open)();
    $one = ($this->bill)($centre, '2027-10-01');
    ($this->pay)($one);
    $url = "/hq/partners/{$this->partner->id}/papers";
    ($this->hq)(PAR_SALES)->post($url, ['seen' => 7_500])->assertForbidden();
    ($this->hq)(PAR_MONEY)->post($url, ['seen' => 7_400])->assertSessionHas('message.kind', 'stopped');
    ($this->hq)(PAR_MONEY)->post($url, ['seen' => 7_500])->assertSessionHas('message.kind', 'done');
    ($this->hq)(PAR_MONEY)->post($url, ['seen' => 0])->assertSessionHas('message.kind', 'stopped');
    $paper = PartnerPaper::query()->sole();
    ($this->hq)(PAR_MONEY)->post("{$url}/{$paper->id}/paid", ['on' => '2027-10-06'])->assertSessionHas('message.kind', 'stopped');
    ($this->hq)(PAR_BOSS)->post("{$url}/{$paper->id}/paid", ['on' => '2027-10-07'])->assertSessionHasErrors('on');
    ($this->hq)(PAR_BOSS)->post("{$url}/{$paper->id}/paid", ['on' => '2027-10-06'])->assertSessionHas('message.kind', 'done');
    app(Invoices::class)->credit($one->refresh(), 'Wrong price', Country::here(), HqMember::query()->firstOrFail());
    expect(($this->fees)()['total'])->toBe(-7_500);
    ($this->hq)(PAR_MONEY)->post($url, ['seen' => -7_500])->assertSessionHas('message.kind', 'stopped');
    ($this->pay)(($this->bill)($centre, '2027-10-01', 460_000));
    // 7,5% of 4 000, less what was paid for the wrong one.
    expect(($this->fees)()['total'])->toBe(30_000 - 7_500)
        ->and(fn () => DB::transaction(fn () => DB::table('partner_papers')->update(['total_cents' => 1])))->toThrow(QueryException::class);
});

it('ends the fee of one centre with the month, and never touches the centre', function (): void {
    ($this->agree)(['once' => '0', 'months' => '12']);
    $centre = ($this->open)();
    ($this->pay)(($this->bill)($centre, '2027-10-01'));
    ($this->hq)()->post("/hq/partners/{$this->partner->id}/centres/{$centre->id}/end", ['why' => 'Agreed on the phone'])->assertSessionHas('message.kind', 'done');
    ($this->pay)(($this->bill)($centre, '2027-11-01'));
    expect(($this->fees)()['total'])->toBe(7_500)->and($centre->refresh()->status)->toBe('active')->and(($this->props)(at($this, PAR_OWNER, $centre)->get('/centre/package'))['partner'])->toBeNull();
});

it('keeps partners apart from each other and from the centres', function (): void {
    $other = ($this->add)('Second Way', PAR_OTHER);
    $t = ($this->agree)();
    ($this->in)()->post('/partner/talks', ['name' => 'Corner Clinic', 'town' => 'Nigel'])->assertSessionHas('message.kind', 'done');
    $talk = PartnerTalk::query()->sole()->id;
    $person = PartnerPerson::query()->where('partner_id', $this->partner->id)->sole()->id;
    // The number of the other company in the session does not help.
    ($this->in)(PAR_OTHER, $this->partner)->get('/partner')->assertRedirect('/start');
    $mine = fn (): object => ($this->in)(PAR_OTHER, $other);
    expect(($this->props)($mine()->get('/partner/talks'))['page']['talks'])->toBe([])->and(($this->props)($mine()->get('/partner/money'))['page']['terms'])->toBe([]);
    $mine()->put("/partner/talks/{$talk}", ['state' => 'no'])->assertNotFound();
    $mine()->delete("/partner/talks/{$talk}")->assertNotFound();
    $mine()->post("/partner/money/{$t->id}", ['yes' => true, 'fair' => true])->assertNotFound();
    $mine()->post("/partner/people/{$person}/stop")->assertNotFound();
    $mine()->get('/hq/partners')->assertNotFound();
    // HQ sees how many talks, not which practices.
    expect(json_encode(($this->props)(($this->hq)()->get("/hq/partners/{$this->partner->id}"))['page']))->not->toContain('Corner Clinic');
});

it('hides money and team from a helper, and stops access at once', function (): void {
    ($this->in)()->post('/partner/people', ['name' => 'Sipho Dube', 'phone' => PAR_HELPER, 'role' => 'helper'])->assertSessionHas('message.kind', 'done');
    ($this->in)(PAR_HELPER)->get('/partner')->assertOk();
    ($this->in)(PAR_HELPER)->get('/partner/talks')->assertOk();
    ($this->in)(PAR_HELPER)->get('/partner/money')->assertForbidden();
    ($this->in)(PAR_HELPER)->get('/partner/people')->assertForbidden();
    $helper = PartnerPerson::query()->where('role', 'helper')->sole();
    ($this->in)()->post("/partner/people/{$helper->id}/stop")->assertSessionHas('message.kind', 'done');
    ($this->in)(PAR_HELPER)->get('/partner')->assertRedirect('/start');
    ($this->in)()->post('/partner/people/'.PartnerPerson::query()->where('role', 'lead')->sole()->id.'/stop')->assertSessionHas('message.kind', 'stopped');
    $this->travel(8)->days();
    ($this->in)()->post('/partner/people', ['name' => 'Late Comer', 'phone' => '0821980007', 'role' => 'helper']);
    $this->travel(8)->days();
    ($this->in)('0821980007')->get('/partner')->assertRedirect('/start');
});

it('closes the link of a partner that is ended, and leaves what was agreed to read', function (): void {
    ($this->agree)();
    ($this->hq)()->post("/hq/partners/{$this->partner->id}/end", ['why' => 'They stopped working'])->assertSessionHas('message.kind', 'done');
    expect(($this->props)($this->get("/join?by={$this->partner->code}"))['partner'])->toBeNull()->and(($this->ask)()->partner_id)->toBeNull();
    ($this->in)()->get('/partner/money')->assertOk();
    ($this->in)()->post('/partner/talks', ['name' => 'Corner Clinic', 'town' => 'Nigel'])->assertForbidden();
    ($this->hq)()->post("/hq/partners/{$this->partner->id}/terms", $this->said)->assertSessionHas('message.kind', 'stopped');
});

it('is not there before the switch, for nobody', function (): void {
    Update::query()->delete();
    app()->forgetScopedInstances();
    ($this->hq)()->get('/hq/partners')->assertNotFound();
    ($this->in)()->get('/partner')->assertRedirect('/start');
    expect(($this->props)($this->get("/join?by={$this->partner->code}"))['partner'])->toBeNull();
});

it('is only for HQ people who look after partners or invoices', function (): void {
    hqMember('hq-support', '0820000004');
    ($this->hq)('0820000004')->get('/hq/partners')->assertForbidden();
    ($this->hq)(PAR_MONEY)->get('/hq/partners')->assertOk();
    ($this->hq)(PAR_MONEY)->post('/hq/partners', ['name' => 'X Co', 'town' => 'Benoni', 'person' => 'A B', 'phone' => '0821980010'])->assertForbidden();
});

it('gives a branch its own target and earnings', function (): void {
    $this->artisan('demo:shop', ['phone' => '0821980021', 'name' => 'Ubuntu', '--branches' => '0821980022'])->assertSuccessful();
    $vendor = Vendor::query()->where('name', 'Ubuntu')->sole();
    [$mine, $theirs] = [Branch::query()->where('town', 'Soweto')->sole(), Branch::query()->where('town', 'Durban')->sole()];
    $as = fn (string $who): object => at($this, $who)->withSession(['vendor_id' => $vendor->id])->from('/vendor/branches');
    $as('0821980022')->post("/vendor/branches/{$mine->id}/aims", ['from' => '2027-10', 'target' => '20', 'fee' => '35'])->assertForbidden();
    $as('0821980021')->post("/vendor/branches/{$mine->id}/aims", ['from' => '2027-09', 'target' => '20', 'fee' => '35'])->assertSessionHas('message.kind', 'stopped');
    $as('0821980021')->post("/vendor/branches/{$mine->id}/aims", ['from' => '2027-10', 'target' => '20', 'fee' => '35,50'])->assertSessionHas('message.kind', 'done');
    $centre = openCentre('Buyer', '0821980023');
    $order = fn (string $at, string $stage): bool => DB::table('orders')->insert(['id' => (string) str()->uuid7(), ...orderRow($centre->id, $vendor->id), 'branch_id' => $mine->id, 'stage' => $stage, 'received_at' => $stage === 'received' ? $at : null]);
    $order('2027-10-02 10:00+02', 'received');
    $order('2027-10-03 10:00+02', 'received');
    $order('2027-09-20 10:00+02', 'received');
    $order('', 'on_way');
    $page = ($this->props)($as('0821980022')->get("/vendor/branches/{$mine->id}/aims"))['page'];
    expect(end($page['months']))->toMatchArray(['orders' => 2, 'target' => 20, 'earned' => 7_100])->and($page['months'][4])->toMatchArray(['orders' => 1, 'earned' => null])->and($page['waiting'])->toBe(1);
    $as('0821980022')->get("/vendor/branches/{$theirs->id}/aims")->assertNotFound();
    expect(fn () => DB::transaction(fn () => BranchAim::query()->update(['fee_cents' => 1])))->toThrow(QueryException::class);
});

it('fills a made-up partner for a test system', function (): void {
    $this->artisan('demo:partner', ['phone' => '0821980031', 'name' => 'Demo Way'])->assertSuccessful();
    $p = Partner::query()->where('name', 'Demo Way')->sole();
    expect(PartnerCentre::query()->where('partner_id', $p->id)->count())->toBe(4)->and(app(PartnerFees::class)->open($p)['total'])->toBeGreaterThan(0);

    foreach (['/partner', '/partner/talks', '/partner/money', '/partner/people'] as $page) {
        ($this->in)('0821980031', $p)->get($page)->assertOk();
    }
});

function orderRow(string $centre, string $vendor): array
{
    static $n = 900000;
    $n++;
    $request = (string) str()->uuid7();

    return ['number' => $n, 'for_centre_id' => $centre, 'vendor_id' => $vendor, 'request_id' => $request, 'centre_name' => 'Buyer', 'delivery' => encrypt('{}', false), 'total_cents' => 10_000, 'pay_way' => 'later', 'pay_state' => 'open', 'return_days' => 14, 'pay_days' => 30, 'store_days' => 2, 'answer_by' => now(), 'tried' => '[]', 'told' => '[]', 'created_at' => now(), 'updated_at' => now()];
}
