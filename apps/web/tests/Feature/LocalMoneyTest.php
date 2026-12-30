<?php

declare(strict_types=1);

use App\Bills\BillDraft;
use App\Bills\BillMaker;
use App\Bills\BillSettings;
use App\Bills\Payment;
use App\Bills\PayWay;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Country\CountryKit;
use App\Finance\Matcher;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Prices\Service;
use App\Prices\ServicePrice;
use App\Prices\VatSettings;
use App\Shop\Vendor;
use App\Shop\VendorMember;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use Illuminate\Support\Facades\DB;

const LM_OWNER = '0821960001';
const LM_MANAGER = '0821960002';
const LM_DESK = '0821960003';
const LM_NURSE = '0821960004';
const LM_HQ = '0820000001';
const LM_LAND = '0820000002';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-10-04 09:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', LM_OWNER);

    foreach (['local-money', 'patient-money', CountryKit::UPDATE] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    HqMember::query()->where('role', 'hq-super-admin')->exists() || hqMember('hq-super-admin', LM_HQ);
    hqMember('hq-country-manager', LM_LAND);
    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[LM_MANAGER, 'Pieter', 'practice-manager'], [LM_DESK, 'Bella', 'receptionist'], [LM_NURSE, 'Grace', 'nurse']] as [$phone, $name, $role]) {
            app(Team::class)->invite(Phone::from($phone), $name, [$role], $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        VatSettings::current()->fill(['registered' => true, 'number' => '4123456789'])->save();
        BillSettings::current()->fill(['address' => '1 Demo Street'])->save();
        $this->service = Service::create(['name' => 'Doctor visit', 'kind' => 'visit', 'minutes' => 15, 'vat_kind' => 'standard', 'offered' => true]);
        ServicePrice::create(['service_id' => $this->service->id, 'payer' => 'cash', 'amount_cents' => 50_000, 'starts_on' => '2027-01-01']);
        $this->patient = app(PatientBook::class)->register(new PatientDetails('Zanele', 'Dube', '1991-04-17', 'female', 'none', null, '0821234567', 'cash', null, 'yes'), [], 40, $owner)->id;
    });
    $this->key = fn (): string => (string) str()->uuid();
    $this->hq = fn (string $path, array $said = [], string $by = LM_HQ) => at($this, $by)->from('/hq/countries/ZA/money')->post("/hq/countries/ZA/money{$path}", $said);
    $this->land = fn (string $by = LM_HQ): array => at($this, $by)->get('/hq/countries/ZA/money')->assertOk()->viewData('page')['props']['page'];
    $this->bill = fn (int $many = 1): string => ($this->in)(fn (): string => app(BillMaker::class)->make(new BillDraft($this->patient, 'cash', null, [['service' => $this->service->id, 'quantity' => $many]], '', '', '', 50_000 * $many, ($this->key)(), null), $this->centre, StaffMember::query()->get()->firstWhere('name', 'Bella'))->id);
    $this->way = function (): string {
        ($this->hq)('/ways', ['title' => 'Testpay', 'number_name' => 'Shop number', 'number_hint' => '12345', 'code_name' => 'Code of the message', 'source' => 'Made up for this test'])->assertSessionHas('message.kind', 'done');
        $id = DB::table('country_ways')->whereNull('checked_at')->value('id');
        ($this->hq)("/ways/{$id}/check", ['expert' => 'Made-up Person', 'is' => 'Shop owner', 'on' => '2027-10-01'], LM_LAND)->assertSessionHas('message.kind', 'done');

        return $id;
    };
    $this->number = fn (string $way, string $number = '55555', string $by = LM_OWNER) => at($this, $by, $this->centre)->from('/centre/local-money')->post("/centre/local-money/{$way}/number", ['number' => $number, 'name' => 'Hillside']);
    $this->page = fn (string $by = LM_OWNER): array => at($this, $by, $this->centre)->get('/centre/local-money')->assertOk()->viewData('page')['props']['page'];
    $this->pay = fn (string $bill, string $way, array $said = []) => at($this, LM_DESK, $this->centre)->from("/centre/bills/{$bill}")->post("/centre/bills/{$bill}/local-payments", ['way' => $way, 'code' => 'QWE-123 45', 'amount' => '500', 'seen' => true, 'key' => ($this->key)(), ...$said]);
    $this->props = fn (string $path, string $by = LM_DESK): array => at($this, $by, $this->centre)->get($path)->assertOk()->viewData('page')['props'];
});

it('changes a tax only from a day to come, after a second person has looked', function (): void {
    ($this->hq)('/tax', ['from' => '2027-10-04', 'rate' => '15,5', 'source' => 'Made-up law'])->assertSessionHas('message.kind', 'stopped');
    ($this->hq)('/tax', ['from' => '2027-11-01', 'rate' => '15', 'source' => 'Made-up law'])->assertSessionHas('message.kind', 'stopped');
    ($this->hq)('/tax', ['from' => '2027-11-01', 'rate' => '51', 'source' => ''])->assertSessionHasErrors(['rate', 'source']);
    ($this->hq)('/tax', ['from' => '2027-11-01', 'rate' => '15,5', 'source' => 'Made-up law'])->assertSessionHas('message.kind', 'done');
    ($this->hq)('/tax', ['from' => '2027-11-01', 'rate' => '16', 'source' => 'Made-up law'])->assertSessionHas('message.kind', 'stopped');
    $id = DB::table('tax_changes')->value('id');
    expect(Country::of('ZA')->vatRateOn('2027-11-01'))->toBe(1500)->and(($this->page)()['next'])->toBeNull();
    ($this->hq)("/tax/{$id}/check")->assertSessionHas('message.kind', 'stopped');
    ($this->hq)("/tax/{$id}/check", [], LM_LAND)->assertSessionHas('message.kind', 'done');
    expect(($this->page)())->toMatchArray(['rate' => 1500, 'next' => ['rate' => 1550, 'from' => '2027-11-01'], 'standard' => 1])
        ->and(($this->props)('/centre/prices', LM_OWNER)['nextTax'])->toBe(['rate' => 1550, 'from' => '2027-11-01']);
    $before = ($this->bill)();
    $this->travelTo(new DateTimeImmutable('2027-11-01 09:00', new DateTimeZone('Africa/Johannesburg')));
    $after = ($this->bill)();
    // The price stays, the tax inside it changes. A bill of before is never touched.
    expect(($this->props)("/centre/bills/{$before}")['bill'])->toMatchArray(['total' => 50_000, 'vat' => 6522])->and(($this->props)("/centre/bills/{$after}")['bill'])->toMatchArray(['total' => 50_000, 'vat' => 6710]);
    ($this->hq)("/tax/{$id}/off")->assertSessionHas('message.kind', 'stopped');
    expect(($this->land)()['changes'][0]['state'])->toBe('counts');
});

it('takes a tax back before its day, and never lets a late one begin', function (): void {
    ($this->hq)('/tax', ['from' => '2027-10-06', 'rate' => '15.5', 'source' => 'Made-up law']);
    $id = DB::table('tax_changes')->value('id');
    ($this->hq)("/tax/{$id}/check", [], LM_LAND);
    ($this->hq)("/tax/{$id}/off")->assertSessionHas('message.kind', 'done');
    ($this->hq)('/tax', ['from' => '2027-10-06', 'rate' => '16', 'source' => 'Made-up law'])->assertSessionHas('message.kind', 'done');
    $this->travelTo(new DateTimeImmutable('2027-10-06 08:00', new DateTimeZone('Africa/Johannesburg')));
    $late = DB::table('tax_changes')->whereNull('off_at')->value('id');
    ($this->hq)("/tax/{$late}/check", [], LM_LAND)->assertSessionHas('message.kind', 'stopped');
    app()->forgetScopedInstances();
    expect(Country::of('ZA')->vatRateOn('2027-10-06'))->toBe(1500)->and(($this->land)()['changes'][0]['state'])->toBe('late');
});

it('shows a way to pay only after two people, and only with the own number of the centre', function (): void {
    ($this->hq)('/ways', ['title' => 'Testpay', 'number_name' => 'Shop number', 'number_hint' => '12345', 'code_name' => 'Code', 'source' => 'Made up']);
    $id = DB::table('country_ways')->value('id');
    ($this->hq)("/ways/{$id}/check", ['expert' => 'Made-up Person', 'is' => 'Shop owner', 'on' => '2027-10-01'])->assertSessionHas('message.kind', 'stopped');
    expect(($this->page)()['ways'])->toBe([]);
    ($this->number)($id)->assertNotFound();
    ($this->hq)("/ways/{$id}/check", ['expert' => 'Made-up Person', 'is' => 'Shop owner', 'on' => '2027-10-01'], LM_LAND)->assertSessionHas('message.kind', 'done');
    $bill = ($this->bill)();
    expect(($this->props)("/centre/bills/{$bill}")['ways'])->toBe([]);
    ($this->pay)($bill, $id)->assertSessionHas('message.kind', 'stopped');
    ($this->number)($id, '55555', LM_DESK)->assertForbidden();
    ($this->number)($id)->assertSessionHas('message.kind', 'done');
    expect(($this->props)("/centre/bills/{$bill}")['ways'][0])->toMatchArray(['title' => 'Testpay', 'number' => '55555', 'name' => 'Hillside'])->and(($this->props)("/centre/bills/{$bill}/paper")['ways'])->toHaveCount(1);
    expect((string) DB::table('centre_ways')->value('body'))->not->toContain('55555');
    ($this->hq)("/ways/{$id}/off");
    expect(($this->props)("/centre/bills/{$bill}")['ways'])->toBe([]);
});

it('needs a second person and 24 hours for another number, also after the old one was taken off', function (): void {
    $way = ($this->way)();
    ($this->number)($way);
    $count = fn (): int => ($this->in)(fn (): int => CentreMessage::query()->where('template', 'money_change')->count());
    $sent = $count();
    ($this->number)($way, '66666')->assertSessionHas('message.kind', 'done');
    expect($count())->toBeGreaterThan($sent);
    $row = ($this->page)()['ways'][0];
    expect($row['now']['number'])->toBe('55555')->and($row['coming'])->toMatchArray(['number' => '66666', 'state' => 'waiting', 'mayAgree' => false]);
    $new = $row['coming']['id'];
    $answer = fn (string $id, string $step, string $by) => at($this, $by, $this->centre)->from('/centre/local-money')->post("/centre/local-money/numbers/{$id}/{$step}");
    $answer($new, 'yes', LM_OWNER)->assertSessionHas('message.kind', 'stopped');
    $answer($new, 'yes', LM_DESK)->assertForbidden();
    $answer($new, 'yes', LM_MANAGER)->assertSessionHas('message.kind', 'done');
    $this->travel(23)->hours();
    expect(($this->page)()['ways'][0]['now']['number'])->toBe('55555');
    $this->travel(2)->hours();
    $now = ($this->page)()['ways'][0];
    expect($now['now']['number'])->toBe('66666')->and($now['coming'])->toBeNull();
    $answer($now['now']['id'], 'stop', LM_OWNER)->assertSessionHas('message.kind', 'done');
    expect(($this->page)()['ways'][0]['now'])->toBeNull();
    // Taking it off and typing another one is not a way around the second person.
    ($this->number)($way, '77777');
    expect(($this->page)()['ways'][0])->toMatchArray(['now' => null])->and(($this->page)()['ways'][0]['coming']['state'])->toBe('waiting');
});

it('writes down a payment with its code, and never takes the same code twice', function (): void {
    $way = ($this->way)();
    ($this->number)($way);
    $bill = ($this->bill)();
    ($this->pay)($bill, $way, ['seen' => false])->assertSessionHasErrors('seen');
    ($this->pay)($bill, $way, ['code' => 'A-1'])->assertSessionHasErrors('code');
    ($this->pay)($bill, $way, ['key' => $key = ($this->key)()])->assertSessionHas('message.kind', 'done');
    ($this->pay)($bill, $way, ['key' => $key]);
    $file = ($this->props)("/centre/bills/{$bill}")['bill'];
    expect($file['open'])->toBe(0)->and($file['payments'])->toHaveCount(1)->and($file['payments'][0])->toMatchArray(['way' => 'bank_transfer', 'local' => ['title' => 'Testpay', 'code' => 'QWE12345']]);
    expect((string) DB::table('local_payments')->value('code'))->not->toContain('QWE');
    $other = ($this->bill)();
    ($this->pay)($other, $way, ['code' => 'qwe 12345'])->assertSessionHasErrors('code');
    expect(($this->props)("/centre/bills/{$other}")['bill']['open'])->toBe(50_000);
    // Typed on the wrong bill: undone there, then it is free again.
    at($this, LM_MANAGER, $this->centre)->post("/centre/bills/{$bill}/payments/{$file['payments'][0]['id']}/undo", ['reason' => 'Wrong bill'])->assertSessionHas('message.kind', 'done');
    ($this->pay)($other, $way, ['code' => 'qwe 12345'])->assertSessionHas('message.kind', 'done');
    ($this->in)(function (): void {
        // The bank never shows it, so nobody looks for it there.
        expect(Payment::query()->where('way', PayWay::BankTransfer)->whereNotIn('id', Matcher::never())->count())->toBe(0);
    });
});

it('compares a day with the list of the service, and asks for words when it is not the same', function (): void {
    $way = ($this->way)();
    ($this->number)($way);
    ($this->pay)(($this->bill)(), $way);
    expect(($this->page)()['ways'][0]['days'])->toBe([]);
    $this->travel(1)->days();
    $compare = fn (array $said, string $by = LM_DESK) => at($this, $by, $this->centre)->from('/centre/local-money')->post("/centre/local-money/{$way}/days", ['day' => '2027-10-04', ...$said]);
    $compare(['there' => '400'])->assertSessionHasErrors('words');
    $compare(['there' => '400', 'words' => 'One is missing, we look'])->assertSessionHas('message.kind', 'stopped');
    expect(($this->page)()['ways'][0]['days'][0])->toMatchArray(['here' => 50_000, 'there' => 40_000, 'by' => 'Bella', 'count' => 1]);
    $compare(['there' => '500'])->assertSessionHas('message.kind', 'done');
    expect(($this->page)()['ways'][0]['days'][0])->toMatchArray(['there' => 50_000, 'words' => null])->and(($this->page)()['chart']['series'][0]['values'][12])->toBe(50_000);
    $compare(['there' => '500', 'day' => '2027-10-05'])->assertSessionHasErrors('day');
    $compare(['there' => '500'], LM_NURSE)->assertForbidden();
});

it('shows what is missing for the first vendor of a country, and opens nothing', function (): void {
    $vendor = Vendor::create(['country' => 'ZA', 'name' => 'Ubuntu Medical', 'company' => 'Ubuntu (Pty) Ltd', 'company_number' => '2019/123456/07', 'town' => 'Durban', 'phone' => '0315550100']);
    VendorMember::create(['vendor_id' => $vendor->id, 'account_id' => HqMember::query()->where('role', 'hq-country-manager')->sole()->account_id, 'name' => 'Both', 'phone' => LM_LAND, 'role' => VendorMember::ADMIN, 'status' => 'active', 'invited_at' => now()]);
    ($this->hq)('/vendor', ['vendor' => $vendor->id], LM_LAND)->assertSessionHas('message.kind', 'stopped');
    ($this->hq)('/vendor', ['vendor' => $vendor->id])->assertSessionHas('message.kind', 'done');
    ($this->hq)('/vendor', ['vendor' => $vendor->id])->assertSessionHas('message.kind', 'stopped');
    $shown = ($this->land)()['vendor'];
    expect(array_column($shown['facts'], 'ok', 'key'))->toBe(['rules' => true, 'open' => false, 'licence' => true, 'place' => false, 'product' => false, 'pay' => false, 'trial' => false])->and($vendor->refresh()->stage)->toBe('new');
    ($this->hq)('/vendor/repair', ['words' => '', 'person' => 'Zanele', 'on' => '2027-10-01'])->assertSessionHasErrors('words');
    ($this->hq)('/vendor/repair', ['words' => 'An engineer in Durban', 'person' => 'Zanele Mthembu', 'on' => '2027-10-01'])->assertSessionHas('message.kind', 'done');
    ($this->hq)('/vendor/nothing', ['words' => 'An engineer', 'person' => 'Zanele', 'on' => '2027-10-01'])->assertNotFound();
    $own = at($this, LM_LAND)->withSession(['vendor_id' => $vendor->id])->get('/vendor')->assertOk()->viewData('page')['props']['first'];
    expect(collect($own['asks'])->firstWhere('key', 'repair')['last']['words'])->toBe('An engineer in Durban');
    ($this->hq)('/vendor', ['vendor' => null]);
    expect(($this->land)()['vendor'])->toBeNull();
});

it('is closed without the function, and shows the patient the number of the centre', function (): void {
    $way = ($this->way)();
    ($this->number)($way);
    Update::query()->where('key', 'local-money')->delete();
    app()->forgetScopedInstances();
    at($this, LM_OWNER, $this->centre)->get('/centre/local-money')->assertNotFound();
    $bill = ($this->bill)();
    expect(($this->props)("/centre/bills/{$bill}")['ways'])->toBe([]);
    ($this->pay)($bill, $way)->assertNotFound();
    at($this, LM_DESK)->get('/hq/countries/ZA/money')->assertNotFound();
});
