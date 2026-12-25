<?php

declare(strict_types=1);

use App\Bills\Bill;
use App\Bills\Payment;
use App\Booking\CareLink;
use App\Calls\Call;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Diary\Visit;
use App\Identity\Account;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Prices\Service;
use App\Prices\VatSettings;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\VisitPackages\PackageOffer;
use App\VisitPackages\PackageUse;
use App\VisitPackages\PatientPackage;
use Illuminate\Support\Facades\DB;

const SOLO_DOCTOR = '0824242424';
const PACKAGE_BUYER = '0845454545';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-02-09 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('demo:centre', ['phone' => SOLO_DOCTOR, 'name' => 'Sunrise', '--online' => true]);
    $this->centre = Centre::query()->sole();
    $this->inside = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    Update::query()->create(['key' => 'visit-packages', 'state' => 'running', 'percent' => 0, 'first' => [$this->centre->id], 'started_at' => now(), 'step_at' => now()]);
    $this->as = fn (string $phone = SOLO_DOCTOR) => at($this, $phone, $this->centre);
    ($this->as)()->withSession(['centre_is_new' => true])->get('/centre')->assertOk();
    $this->props = fn ($r): array => $r->assertOk()->viewData('page')['props'];
    [$this->johan, $this->service] = ($this->inside)(fn (): array => [Patient::query()->where('file_number', 3)->sole(), Service::query()->where('name', 'Doctor visit')->sole()]);
    $this->make = fn (int $visits = 5, string $name = '5 visits') => ($this->as)()->post('/centre/visit-packages', ['name' => $name, 'service' => $this->service->id, 'visits' => $visits]);
    $this->sell = function (int $expected = 260_000): PatientPackage {
        $offer = ($this->inside)(fn (): ?PackageOffer => PackageOffer::query()->first());

        if ($offer === null) {
            ($this->make)();
            $offer = ($this->inside)(fn (): PackageOffer => PackageOffer::query()->sole());
        }

        ($this->as)()->post("/centre/patients/{$this->johan->id}/packages", ['offer' => $offer->id, 'expected' => $expected, 'key' => (string) str()->uuid(), 'told' => true])->assertSessionHas('message.kind', 'done');

        return ($this->inside)(fn (): PatientPackage => PatientPackage::query()->latest('id')->firstOrFail());
    };
    $this->pay = fn (PatientPackage $p, string $amount = '2600', string $way = 'card') => ($this->as)()->post("/centre/bills/{$p->bill_id}/payments", ['key' => (string) str()->uuid(), 'way' => $way, 'amount' => $amount])->assertSessionHas('message.kind', 'done');
    // A visit of Johan, done. Each on another day, so none stands over another one.
    $this->day = 0;
    $this->visit = fn (string $state = 'done'): Visit => ($this->inside)(function () use ($state): Visit {
        $at = now()->subDays(20 + $this->day++);

        return Visit::create(['patient_id' => $this->johan->id, 'staff_member_id' => StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->isOwner())->id, 'service_id' => $this->service->id, 'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(15), 'state' => $state, 'key' => (string) str()->uuid()]);
    });
    $this->take = fn (Visit $v) => ($this->as)()->post("/centre/visits/{$v->id}/package");
    $this->left = fn (PatientPackage $p): int => ($this->inside)(fn (): int => PatientPackage::query()->findOrFail($p->id)->left());
    $this->open = fn (PatientPackage $p): int => ($this->inside)(fn (): int => Bill::query()->findOrFail($p->bill_id)->open());
});

it('sells visits at the normal price, never without a number', function (): void {
    ($this->make)(1)->assertSessionHasErrors('visits');
    ($this->make)(13)->assertSessionHasErrors('visits');
    ($this->make)()->assertSessionHas('message.kind', 'done');
    ($this->make)()->assertSessionHas('message.kind', 'stopped');
    $test = ($this->inside)(fn (): string => Service::query()->where('kind', 'test')->firstOrFail()->id);
    ($this->as)()->post('/centre/visit-packages', ['name' => 'Tests', 'service' => $test, 'visits' => 5])->assertSessionHas('message.kind', 'stopped');
    expect(($this->props)(($this->as)()->get('/centre/visit-packages'))['offers'][0])->toMatchArray(['visits' => 5, 'price' => 52_000, 'total' => 260_000]);
    $offer = ($this->inside)(fn (): string => PackageOffer::query()->sole()->id);
    $buy = fn (array $change = []) => ($this->as)()->post("/centre/patients/{$this->johan->id}/packages", ['offer' => $offer, 'expected' => 260_000, 'key' => '11111111-1111-4111-8111-111111111111', 'told' => true, ...$change]);
    $buy(['told' => false])->assertSessionHasErrors('told');
    $buy(['expected' => 200_000])->assertSessionHas('message.kind', 'stopped');
    $buy()->assertSessionHas('message.kind', 'done');
    // A second tap makes no second package.
    $buy()->assertSessionHas('message.kind', 'done');
    expect(($this->inside)(fn (): int => PatientPackage::query()->count()))->toBe(1);
});

it('counts only visits that took place and are paid for', function (): void {
    $p = ($this->sell)();
    ($this->take)($v = ($this->visit)())->assertSessionHas('message.kind', 'stopped');
    ($this->pay)($p, '1000');
    ($this->take)($v)->assertSessionHas('message.kind', 'stopped');
    ($this->pay)($p, '1600');

    foreach (['booked', 'cancelled', 'missed'] as $state) {
        ($this->take)(($this->visit)($state))->assertSessionHas('message.kind', 'stopped');
    }

    $broken = ($this->visit)();
    ($this->inside)(fn () => Call::create(['visit_id' => $broken->id, 'ended' => 'broken', 'ended_at' => now()]));
    ($this->take)($broken)->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, 'line did not work'));
    expect(($this->left)($p))->toBe(5);
    ($this->take)($v)->assertSessionHas('message.title', 'Taken from the package');
    ($this->take)($v)->assertSessionHas('message.kind', 'stopped');
    $page = ($this->props)(($this->as)()->get("/centre/visits/{$v->id}"));
    expect(($this->left)($p))->toBe(4)->and($page['package'])->toMatchArray(['taken' => true, 'left' => 4])->and($page['visit']['bill'])->toBe($p->bill_id);

    foreach (range(1, 4) as $i) {
        ($this->take)(($this->visit)())->assertSessionHas('message.kind', 'done');
    }

    ($this->take)(($this->visit)())->assertSessionHas('message.kind', 'stopped');
    expect(($this->left)($p))->toBe(0);
});

it('takes a visit from the package in the care app too', function (): void {
    $p = ($this->sell)();
    ($this->pay)($p);
    $v = ($this->visit)();
    $t = Account::forPhone(Phone::from(SOLO_DOCTOR))->createToken('phone');
    $t->accessToken->forceFill(['second_step_at' => now(), 'door_open' => true])->save();
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();
    $this->withToken($t->plainTextToken)->postJson("/api/v1/centres/{$this->centre->id}/visits/{$v->id}/package")->assertOk()->assertJsonPath('package.left', 4);
});

it('puts a visit back after a mistake, and keeps the line', function (): void {
    $p = ($this->sell)();
    ($this->pay)($p);
    ($this->take)($v = ($this->visit)());
    ($this->as)()->post("/centre/visits/{$v->id}/package/undo", ['why' => ''])->assertSessionHasErrors('why');
    ($this->as)()->post("/centre/visits/{$v->id}/package/undo", ['why' => 'Wrong patient'])->assertSessionHas('message.kind', 'done');
    expect(($this->left)($p))->toBe(5)->and(($this->inside)(fn (): int => PackageUse::query()->count()))->toBe(1)->and(($this->inside)(fn () => Visit::query()->findOrFail($v->id)->bill_id))->toBeNull();
    ($this->take)($v)->assertSessionHas('message.kind', 'done');
});

it('gives back exactly what is left, also years later', function (): void {
    $p = ($this->sell)();
    ($this->pay)($p);
    ($this->take)(($this->visit)());
    ($this->take)(($this->visit)());
    $this->travel(5)->years();
    ($this->as)()->withSession(['centre_is_new' => true])->get('/centre');
    expect(($this->left)($p))->toBe(3)->and(($this->props)(($this->as)()->get('/centre/visit-packages')))->numbers->toMatchArray(['left' => 3, 'owed' => 156_000])->packages->{0}->old->toBeTrue();
    // Not through the back door of the bill.
    ($this->as)()->post("/centre/bills/{$p->bill_id}/cancel", ['reason' => 'x'])->assertSessionHas('message.kind', 'stopped');
    ($this->as)()->post("/centre/visit-packages/{$p->id}/end", ['why' => 'Moves to Durban'])->assertSessionHas('message.kind', 'done');
    expect(($this->open)($p))->toBe(-156_000)->and(($this->left)($p))->toBe(0);
    $bill = ($this->props)(($this->as)()->get("/centre/bills/{$p->bill_id}"))['bill'];
    expect($bill['state'])->toBe('give_back')->and($bill['creditNote'])->toMatchArray(['amount' => 156_000, 'whole' => false]);
    $back = fn (string $amount, string $way = 'bank_transfer') => ($this->as)()->post("/centre/bills/{$p->bill_id}/hand-back", ['key' => (string) str()->uuid(), 'way' => $way, 'amount' => $amount]);
    $back('1561')->assertSessionHas('message.kind', 'stopped');
    $back('1560', 'medical_aid')->assertSessionHas('message.kind', 'stopped');
    $back('1000')->assertSessionHas('message.kind', 'done');
    $back('560')->assertSessionHas('message.kind', 'done');
    $back('1')->assertSessionHas('message.kind', 'stopped');
    expect(($this->open)($p))->toBe(0)->and(($this->props)(($this->as)()->get("/centre/bills/{$p->bill_id}"))['bill']['state'])->toBe('paid');
    // The same money cannot go back a second time by undoing the payment.
    $first = ($this->inside)(fn (): string => Payment::query()->where('bill_id', $p->bill_id)->where('amount_cents', '>', 0)->sole()->id);
    ($this->as)()->post("/centre/bills/{$p->bill_id}/payments/{$first}/undo", ['reason' => 'Again'])->assertSessionHas('message.kind', 'stopped');
    expect(($this->open)($p))->toBe(0);
    ($this->take)(($this->visit)())->assertSessionHas('message.kind', 'stopped');
    ($this->as)()->post("/centre/visit-packages/{$p->id}/end", ['why' => 'Again'])->assertSessionHas('message.kind', 'stopped');
});

it('ends an unpaid package without money', function (): void {
    $p = ($this->sell)();
    ($this->as)()->post("/centre/visit-packages/{$p->id}/end", ['why' => 'Not wanted'])->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, 'nothing has to go back'));
    expect(($this->open)($p))->toBe(0);
});

it('takes the VAT back too, to the cent', function (): void {
    ($this->inside)(function (): void {
        VatSettings::current()->fill(['registered' => true, 'number' => '4123456789'])->save();
        DB::table('bill_settings')->updateOrInsert(['centre_id' => $this->centre->id], ['address' => '12 Vilakazi Street', 'created_at' => now(), 'updated_at' => now()]);
    });
    $p = ($this->sell)();
    ($this->pay)($p);
    ($this->take)(($this->visit)());
    ($this->as)()->post("/centre/visit-packages/{$p->id}/end", ['why' => 'Not needed any more']);
    [$bill, $note] = ($this->inside)(fn (): array => [Bill::query()->findOrFail($p->bill_id), Bill::query()->where('corrects_id', $p->bill_id)->sole()]);
    expect($bill->vat_cents)->toBe(33_913)->and($note->total_cents)->toBe(-208_000)->and($note->vat_cents)->toBe(-27_130);
});

it('keeps the price of the day it was bought', function (): void {
    $p = ($this->sell)();
    ($this->pay)($p);
    ($this->inside)(fn () => DB::table('service_prices')->where('service_id', $this->service->id)->update(['amount_cents' => 60_000]));
    expect(($this->props)(($this->as)()->get('/centre/visit-packages'))['numbers']['owed'])->toBe(260_000);
});

it('sells nothing after it is taken back, but what was bought still counts', function (): void {
    $p = ($this->sell)();
    ($this->pay)($p);
    Update::query()->update(['state' => 'back']);
    ($this->make)(3, 'More')->assertNotFound();
    $offer = ($this->inside)(fn (): string => PackageOffer::query()->sole()->id);
    ($this->as)()->post("/centre/patients/{$this->johan->id}/packages", ['offer' => $offer, 'expected' => 260_000, 'key' => (string) str()->uuid(), 'told' => true])->assertNotFound();
    expect(($this->props)(($this->as)()->get('/centre/visit-packages'))['sells'])->toBeFalse();
    ($this->take)(($this->visit)())->assertSessionHas('message.kind', 'done');
    ($this->as)()->post("/centre/visit-packages/{$p->id}/end", ['why' => 'We stop'])->assertSessionHas('message.kind', 'done');
});

it('does not exist where nobody has it', function (): void {
    Update::query()->delete();
    ($this->as)()->get('/centre/visit-packages')->assertNotFound();
    expect(($this->props)(($this->as)()->get("/centre/patients/{$this->johan->id}"))['packages'])->toBeNull()->and(($this->props)(($this->as)()->get('/centre'))['owed'])->toBeNull();
});

it('waits for the written yes of a lawyer', function (): void {
    Update::query()->delete();
    $boss = hqMember('hq-super-admin', '0820000009');
    $start = fn (bool $law) => at($this, '0820000009')->post('/hq/updates/visit-packages/start', ['centres' => [$this->centre->id], 'law' => $law]);
    $start(false)->assertSessionHas('message.text', fn (string $t): bool => str_contains($t, 'lawyer'));
    expect(Update::query()->count())->toBe(0);
    $start(true)->assertSessionHas('message.kind', 'done');
    expect((string) DB::table('update_events')->value('text'))->toContain('the lawyer has said yes')->and($boss->exists)->toBeTrue();
});

describe('the patient', function (): void {
    beforeEach(function (): void {
        ($this->make)();
        $this->offer = ($this->inside)(fn (): string => PackageOffer::query()->sole()->id);
        $account = Account::forPhone(Phone::from(PACKAGE_BUYER));
        $this->person = $account->people()->create(['first_name' => 'Johan', 'last_name' => 'Botha', 'birth_date' => '1961-11-02', 'relation' => 'self']);
        $this->link = CareLink::create(['person_id' => $this->person->id, 'for_centre_id' => $this->centre->id, 'patient_id' => $this->johan->id, 'checked_at' => now(), 'sees_all' => true]);
        $this->buy = fn (array $change = []) => at($this, PACKAGE_BUYER)->post("/me/packages/{$this->link->id}/buy/{$this->offer}", ['expected' => 260_000, 'key' => (string) str()->uuid(), 'agree' => true, ...$change]);
    });

    it('buys, pays the centre, sees each visit and asks for the rest', function (): void {
        expect(($this->props)(at($this, PACKAGE_BUYER)->get('/me/packages'))['offers'][0])->toMatchArray(['centre' => 'Sunrise', 'total' => 260_000]);
        ($this->buy)(['agree' => false])->assertSessionHasErrors('agree');
        $page = (string) ($this->buy)()->headers->get('Location');
        expect($page)->toContain('/pay/');
        ($this->buy)()->assertSessionHas('message.kind', 'stopped');
        $p = ($this->inside)(fn (): PatientPackage => PatientPackage::query()->sole());
        // Nobody of the team made this bill, and the paper says so.
        expect(($this->inside)(fn (): string => (string) Bill::query()->findOrFail($p->bill_id)->details['madeBy']))->toBe('A patient, online');
        ($this->pay)($p);
        ($this->take)(($this->visit)());
        $mine = ($this->props)(at($this, PACKAGE_BUYER)->get('/me/packages'))['mine'][0];
        expect($mine)->toMatchArray(['state' => 'open', 'left' => 4, 'back' => 208_000])->and($mine['uses'])->toHaveCount(1);
        at($this, PACKAGE_BUYER)->post("/me/packages/{$this->link->id}/{$p->id}/back")->assertSessionHas('message.kind', 'done');
        expect(($this->props)(($this->as)()->get('/centre'))['owed'])->toBe(1)->and(($this->props)(($this->as)()->get('/centre/visit-packages'))['numbers']['asked'])->toBe(1);
    });

    it('sees before an online visit that it is paid', function (): void {
        $p = ($this->sell)();
        ($this->pay)($p);
        $video = ($this->inside)(function () use ($p): Visit {
            $service = Service::query()->where('kind', 'video')->firstOrFail();
            PatientPackage::query()->whereKey($p->id)->update(['service_id' => $service->id]);
            Visit::query()->update(['state' => 'cancelled']);

            return Visit::create(['patient_id' => $this->johan->id, 'staff_member_id' => StaffMember::query()->firstOrFail()->id, 'service_id' => $service->id, 'starts_at' => now(), 'ends_at' => now()->addMinutes(15), 'state' => 'booked', 'key' => (string) str()->uuid(), 'link_id' => $this->link->id]);
        });
        expect(($this->props)(at($this, PACKAGE_BUYER)->get("/me/visits/{$this->link->id}/{$video->id}/online"))['room']['paidAhead'])->toBe('5 visits');
    });

    it('sees nothing of a file that is not fully open, nor of somebody else', function (): void {
        $p = ($this->sell)();
        $this->link->update(['sees_all' => false]);
        expect(($this->props)(at($this, PACKAGE_BUYER)->get('/me/packages')))->toMatchArray(['mine' => [], 'offers' => []]);
        ($this->buy)()->assertNotFound();
        $this->link->update(['sees_all' => true]);
        at($this, '0846464646')->post("/me/packages/{$this->link->id}/{$p->id}/back")->assertNotFound();
        $other = Account::forPhone(Phone::from('0846464646'));
        $other->people()->create(['first_name' => 'A', 'last_name' => 'B', 'birth_date' => '1980-01-01', 'relation' => 'self']);
        at($this, '0846464646')->post("/me/packages/{$this->link->id}/{$p->id}/back")->assertNotFound();
    });

    it('does the same in the app', function (): void {
        $t = Account::forPhone(Phone::from(PACKAGE_BUYER))->createToken('phone');
        $t->accessToken->forceFill(['door_open' => true])->save();
        app('auth')->forgetGuards();
        app()->forgetScopedInstances();
        $this->withToken($t->plainTextToken)->getJson('/api/v1/me/packages')->assertOk()->assertJsonPath('offers.0.visits', 5);
        app()->forgetScopedInstances();
        $page = $this->postJson("/api/v1/me/packages/{$this->link->id}/buy/{$this->offer}", ['expected' => 260_000, 'key' => (string) str()->uuid(), 'agree' => true])->assertOk()->json('page');
        expect($page)->toContain('/pay/');
    });
});
