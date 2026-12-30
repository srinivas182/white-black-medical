<?php

declare(strict_types=1);

use App\Bills\Bill;
use App\Bills\BillDraft;
use App\Bills\BillMaker;
use App\Booking\CareLink;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Claims\Claim;
use App\Identity\Account;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\OwnPart\OwnPartRules;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Prices\Service;
use App\Prices\ServicePrice;
use App\StayFinal\StayFinal;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Wards\AdmissionDesk;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\Stay;
use App\Wards\StayItem;
use App\Wards\StayList;
use App\Wards\StayListPrice;
use App\Wards\Ward;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const FINAL_OWNER = '0821970001';
const FINAL_CASES = '0821970002';
const FINAL_BILLS = '0821970003';
const FINAL_NURSE = '0821970004';
const FINAL_PATIENT = '0821970005';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-09-20 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', FINAL_OWNER, 'hospital');

    foreach (['wards', 'stay-ahead', 'admissions', 'stay-prices', 'stay-cases', 'stay-final', 'patient-money', 'match-payments', 'finance', 'claims'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    ($this->in)(function (): void {
        $owner = StaffMember::query()->sole();

        foreach ([[FINAL_CASES, 'Carl', ['case-manager']], [FINAL_BILLS, 'Bella', ['billing-and-claims']], [FINAL_NURSE, 'Grace', ['ward-nurse']]] as [$phone, $name, $roles]) {
            app(Team::class)->invite(Phone::from($phone), $name, $roles, $owner);
        }

        StaffMember::query()->update(['status' => 'active']);
        [$this->wardA, $this->wardB] = [Ward::create(['name' => 'Ward A'])->id, Ward::create(['name' => 'Ward B'])->id];
        [$bedA, $bedB] = [Bed::create(['ward_id' => $this->wardA, 'name' => '1'])->id, Bed::create(['ward_id' => $this->wardB, 'name' => '1'])->id];
        $this->patient = app(PatientBook::class)->register(new PatientDetails('Nomvula', 'Sibiya', '1983-02-25', 'female', 'none', null, (string) Phone::from(FINAL_PATIENT), 'cash', null, 'yes'), [], 40, $owner)->id;
        // Two nights in Ward A and one in Ward B. Went home this morning.
        [$in, $out] = [now()->subDays(3)->addHours(2), now()->subHour()];
        $this->stay = Stay::create(['number' => 7, 'patient_id' => $this->patient, 'why' => 'A secret reason', 'state' => 'gone', 'way' => 'home', 'asked_by' => $owner->id, 'asked_at' => $in, 'in_at' => $in, 'ended_at' => $out, 'ended_by' => $owner->id, 'key' => (string) str()->uuid()])->id;
        $time = fn (string $bed, $from, $until) => BedTime::create(['stay_id' => $this->stay, 'patient_id' => $this->patient, 'bed_id' => $bed, 'from_at' => $from, 'until_at' => $until, 'given_by' => $owner->id, 'freed_by' => $owner->id]);
        $time($bedA, $in, $in->copy()->addDays(2));
        $time($bedB, $in->copy()->addDays(2), $out);
        $item = fn (string $name, string $unit, ?string $ward): string => StayItem::create(['name' => $name, 'unit' => $unit, 'ward_id' => $ward, 'made_by' => $owner->id])->id;
        [$this->nightA, $this->nightB, $this->theatre, $this->pack] = [$item('Night A', 'night', $this->wardA), $item('Night B', 'night', $this->wardB), $item('Theatre', 'minute', null), $item('Pack', 'once', null)];
        $this->list = StayList::create(['scheme' => null, 'plan' => null, 'starts_on' => '2027-09-01', 'made_by' => $owner->id])->id;

        foreach ([[$this->nightA, 200_000], [$this->nightB, 300_000], [$this->pack, 50_000]] as [$i, $cents]) {
            StayListPrice::create(['list_id' => $this->list, 'item_id' => $i, 'cents' => $cents]);
        }

        StayList::query()->whereKey($this->list)->update(['state' => 'agreed', 'sent_by' => $owner->id, 'sent_at' => now(), 'agreed_by' => StaffMember::query()->get()->firstWhere('name', 'Bella')->id, 'agreed_at' => now()]);
    });
    $this->base = "/centre/stay-bills/{$this->stay}";
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from($this->base);
    $this->file = fn (string $by = FINAL_CASES): array => ($this->as)($by)->get($this->base)->assertOk()->viewData('page')['props']['file'];
    $this->line = fn (string $item, int $count, string $why = ''): array => ['item' => $item, 'count' => $count, 'why' => $why];
    $this->write = fn (array $more = [], string $by = FINAL_CASES) => ($this->as)($by)->post($this->base, ['list' => $this->list, 'lines' => [($this->line)($this->nightA, 2), ($this->line)($this->nightB, 1)], 'left' => [], 'words' => '', 'key' => (string) str()->uuid(), ...$more]);
    $this->close = fn (array $more = [], string $by = FINAL_BILLS) => ($this->as)($by)->post("{$this->base}/close", ['draft' => ($this->in)(fn (): string => StayFinal::query()->whereNull('off_at')->sole()->id), 'read' => true, 'others' => true, 'billTo' => '', ...$more]);
    $this->bill = fn (): Bill => ($this->in)(fn (): Bill => Bill::query()->with(['lines', 'payments', 'creditNote'])->latest('number')->firstOrFail());
    $this->lines = fn (string $what): array => ($this->in)(fn (): array => Bill::query()->latest('number')->firstOrFail()->lines->pluck($what, 'name')->all());
    $this->aid = fn () => ($this->in)(fn () => Patient::query()->whereKey($this->patient)->sole()->update(['payer' => 'medical_aid', 'medical_aid' => ['scheme' => 'Test Aid', 'plan' => 'Gold', 'member' => 'M123', 'dependant' => '01']]));
    $this->set = fn (array $more) => ($this->in)(fn () => Stay::query()->whereKey($this->stay)->update($more));
    $this->me = fn (): CareLink => ($this->in)(function (): CareLink {
        $person = Account::forPhone(Phone::from(FINAL_PATIENT))->people()->firstOrCreate(['relation' => 'self'], ['first_name' => 'Nomvula', 'last_name' => 'Sibiya', 'birth_date' => '1983-02-25']);

        return CareLink::query()->firstOrCreate(['person_id' => $person->id, 'for_centre_id' => $this->centre->id], ['patient_id' => $this->patient, 'checked_at' => now(), 'sees_all' => true]);
    });
});

it('is gone when it is off, or when something it needs is off', function (string $key): void {
    ($this->file)();
    Update::query()->whereKey($key)->delete();
    app()->forgetScopedInstances();
    ($this->as)(FINAL_CASES)->get('/centre/stay-bills')->assertNotFound();
    ($this->as)(FINAL_CASES)->get($this->base)->assertNotFound();
    ($this->write)()->assertNotFound();
})->with(['wards', 'stay-cases', 'stay-final']);

it('is written by one role and closed by another', function (): void {
    ($this->as)(FINAL_NURSE)->get('/centre/stay-bills')->assertForbidden();
    ($this->as)(FINAL_NURSE)->get($this->base)->assertForbidden();
    ($this->write)(by: FINAL_NURSE)->assertForbidden();
    ($this->write)()->assertSessionHas('message.kind', 'done');
    ($this->close)(by: FINAL_CASES)->assertForbidden();
    ($this->as)(FINAL_CASES)->post("{$this->base}/none", ['why' => 'By hand', 'key' => (string) str()->uuid()])->assertForbidden();
    ($this->as)(FINAL_BILLS)->post("/centre/stay-bills/vat/{$this->nightA}", ['kind' => 'exempt'])->assertForbidden();
    ($this->close)()->assertSessionHas('message.kind', 'done');
    expect(json_encode(($this->file)()))->not->toContain('secret');
});

describe('writing it', function (): void {
    it('finds the nights, and wants a reason for every other number', function (): void {
        $f = ($this->file)();
        expect((array) $f['found']['counts'])->toBe([$this->nightA => 2, $this->nightB => 1])->and($f['nights'])->toBe(3)->and($f['fits'])->toBe($this->list)->and($f['draft'])->toBeNull();
        ($this->write)(['lines' => [($this->line)($this->nightA, 1), ($this->line)($this->nightB, 1), ($this->line)($this->pack, 1)]])->assertSessionHasErrors(['lines.0.why', 'lines.2.why']);
        ($this->write)(['lines' => [($this->line)($this->nightA, 2), ($this->line)($this->nightB, 1), ($this->line)($this->theatre, 60, 'Operation')]])->assertSessionHasErrors('lines.2.count');
        // A line cannot get lost on the way, and stand twice neither.
        ($this->write)(['lines' => [($this->line)($this->nightA, 2)]])->assertSessionHas('message.kind', 'stopped');
        ($this->write)(['lines' => [($this->line)($this->nightA, 2), ($this->line)($this->nightA, 2), ($this->line)($this->nightB, 1)]])->assertSessionHas('message.kind', 'stopped');
        ($this->write)(['list' => (string) str()->uuid()])->assertSessionHas('message.kind', 'stopped');
        ($this->write)(['lines' => [($this->line)($this->nightA, 1, 'Moved in the evening'), ($this->line)($this->nightB, 1), ($this->line)($this->pack, 1, 'Given at the door')]])->assertSessionHas('message.kind', 'done');
        expect(($this->file)()['draft'])->toMatchArray(['total' => 550_000, 'stops' => null, 'by' => 'Carl']);
    });

    it('counts once when tapped twice, and keeps what was before', function (): void {
        $key = (string) str()->uuid();
        ($this->write)(['key' => $key]);
        ($this->write)(['key' => $key])->assertSessionHas('message.kind', 'done');
        ($this->write)(['words' => 'Thank you']);
        expect(($this->in)(fn (): array => [StayFinal::query()->count(), StayFinal::query()->whereNull('off_at')->count()]))->toBe([2, 1])
            ->and((string) ($this->in)(fn () => DB::table('stay_finals')->whereNull('off_at')->value('lines')))->not->toContain('Night');
    });

    it('says what has no price, and closes only when somebody answered it', function (): void {
        ($this->in)(fn () => StayItem::query()->whereKey($this->nightB)->update(['active' => false]));
        $f = ($this->file)();
        expect($f['found']['holes'])->toBe([['key' => "ward:{$this->wardB}", 'name' => 'Ward B', 'count' => 1, 'unit' => 'night']]);
        $lines = [($this->line)($this->nightA, 2)];
        ($this->write)(['lines' => $lines]);
        ($this->close)()->assertSessionHas('message.kind', 'stopped');
        ($this->write)(['lines' => $lines, 'left' => [['key' => "ward:{$this->wardB}", 'why' => 'We give this night']]]);
        ($this->close)()->assertSessionHas('message.kind', 'done');
        expect(($this->file)()['closed'])->toMatchArray(['total' => 400_000])->and(($this->file)()['closed']['left'][0]['why'])->toBe('We give this night');
    });

    it('can be prepared before going home, and closed only after it', function (): void {
        ($this->set)(['state' => 'in', 'way' => null, 'ended_at' => null, 'ready_at' => now()]);
        ($this->in)(fn () => BedTime::query()->whereNotNull('until_at')->where('until_at', now()->subHour())->update(['until_at' => null]));
        ($this->write)()->assertSessionHas('message.kind', 'done');
        ($this->close)()->assertSessionHas('message.kind', 'stopped');
        // One more night: the draft is old.
        $this->travel(1)->days();
        ($this->in)(fn () => BedTime::query()->whereNull('until_at')->update(['until_at' => now()]));
        ($this->set)(['state' => 'gone', 'way' => 'home', 'ended_at' => now()]);
        expect(($this->file)()['draft']['stops'])->toContain('written down after this draft');
        ($this->close)()->assertSessionHas('message.kind', 'stopped');
        ($this->write)(['lines' => [($this->line)($this->nightA, 2), ($this->line)($this->nightB, 2)]]);
        ($this->close)()->assertSessionHas('message.kind', 'done');
    });

    it('has no bill for a stay that was a mistake', function (): void {
        ($this->set)(['way' => 'mistake']);
        ($this->as)(FINAL_CASES)->get($this->base)->assertNotFound();
        ($this->write)()->assertSessionHas('message.kind', 'stopped');
    });
});

describe('closing it', function (): void {
    it('makes one bill with the prices of the stay, and sends nothing', function (): void {
        ($this->write)(['words' => 'Thank you for your trust']);
        ($this->close)(['read' => false, 'others' => false])->assertSessionHasErrors(['read', 'others']);
        $many = ($this->in)(fn (): int => CentreMessage::query()->count());
        ($this->close)()->assertSessionHas('message.kind', 'done');
        ($this->close)()->assertSessionHas('message.kind', 'done');
        $bill = ($this->bill)();
        expect($bill->total_cents)->toBe(700_000)->and(($this->lines)('quantity'))->toBe(['Night A' => 2, 'Night B' => 1])->and($bill->vat_cents)->toBe(0)
            ->and(($this->in)(fn (): array => [Bill::query()->count(), CentreMessage::query()->count()]))->toBe([1, $many])
            ->and(($this->file)()['closed'])->toMatchArray(['number' => $bill->number, 'due' => 700_000, 'by' => 'Bella']);
        ($this->write)()->assertSessionHas('message.kind', 'stopped');
        ($this->as)(FINAL_BILLS)->get('/centre/income')->assertStatus(403);
        ($this->as)(FINAL_OWNER)->get('/centre/income')->assertOk();
        ($this->as)(FINAL_OWNER)->get("/centre/bills/{$bill->id}")->assertOk();
        ($this->as)(FINAL_OWNER)->get("/centre/bills/{$bill->id}/paper")->assertOk();
    });

    it('cannot be changed in the database, and there is one for a stay', function (): void {
        ($this->write)();
        ($this->close)();
        foreach ([['total_cents' => 1], ['lines' => ''], ['bill_id' => null, 'closed_at' => null, 'closed_by' => null], ['closed_at' => now()->addDay()]] as $try) {
            expect(fn () => ($this->in)(fn () => DB::table('stay_finals')->update($try)))->toThrow(QueryException::class);
        }

        expect(fn () => ($this->in)(fn () => DB::table('stay_finals')->delete()))->toThrow(QueryException::class)
            ->and(fn () => ($this->in)(fn () => StayFinal::create(['stay_id' => $this->stay, 'list_id' => $this->list, 'lines' => [], 'left_out' => [], 'total_cents' => 0, 'key' => (string) str()->uuid(), 'made_by' => StaffMember::query()->firstOrFail()->id])))->toThrow(QueryException::class);
    });

    it('is written new after the bill was taken back', function (): void {
        ($this->write)();
        ($this->close)();
        ($this->as)(FINAL_OWNER)->post('/centre/bills/'.($this->bill)()->id.'/cancel', ['reason' => 'Wrong night'])->assertSessionHas('message.kind', 'done');
        $f = ($this->file)();
        expect($f['back'])->toBeTrue()->and($f['closed'])->toBeNull()->and($f['draft']['total'])->toBe(700_000);
        ($this->close)()->assertSessionHas('message.kind', 'stopped');
        ($this->write)()->assertSessionHas('message.kind', 'done');
        ($this->close)()->assertSessionHas('message.kind', 'done');
        expect(($this->in)(fn (): int => Bill::query()->whereNull('corrects_id')->count()))->toBe(2);
    });

    it('needs the kind of VAT for each thing, and the address on a high bill', function (): void {
        ($this->as)(FINAL_OWNER)->put('/centre/prices/vat', ['registered' => true, 'number' => '4123456789']);
        ($this->as)(FINAL_OWNER)->put('/centre/bills/settings', ['address' => '1 Main Road', 'bank' => 'Test Bank 123', 'percent' => '0'])->assertSessionHas('message.kind', 'done');
        ($this->write)();
        ($this->close)()->assertSessionHas('message.kind', 'stopped');
        expect(($this->file)()['draft']['vat'])->toHaveCount(2);
        ($this->as)(FINAL_OWNER)->post("/centre/stay-bills/vat/{$this->nightA}", ['kind' => 'much'])->assertSessionHasErrors('kind');
        ($this->as)(FINAL_OWNER)->post("/centre/stay-bills/vat/{$this->nightA}", ['kind' => 'standard'])->assertSessionHas('message.kind', 'done');
        ($this->as)(FINAL_OWNER)->post("/centre/stay-bills/vat/{$this->nightB}", ['kind' => 'exempt']);
        ($this->close)()->assertSessionHas('message.kind', 'stopped');
        ($this->close)(['billTo' => '2 Side Street'])->assertSessionHas('message.kind', 'done');
        $rates = ($this->lines)('vat_cents');
        expect($rates['Night A'])->toBeGreaterThan(0)->and($rates['Night B'])->toBe(0);
    });

    it('shows other bills of the same days', function (): void {
        ($this->in)(function (): void {
            $owner = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->isOwner());
            $service = Service::create(['name' => 'Night with a doctor', 'kind' => 'visit', 'minutes' => 15, 'vat_kind' => 'exempt']);
            ServicePrice::create(['service_id' => $service->id, 'payer' => 'cash', 'amount_cents' => 90_000, 'starts_on' => '2027-01-01']);
            app(BillMaker::class)->make(new BillDraft($this->patient, 'cash', null, [['service' => $service->id, 'quantity' => 1]], '', '', '', 90_000, (string) str()->uuid()), $this->centre, $owner);
        });
        expect(($this->file)()['others'])->toHaveCount(1)->and(($this->file)()['others'][0]['lines'])->toBe(['Night with a doctor']);
    });

    it('comes off the list with a reason, and can be written later', function (): void {
        $menu = fn (): int => ($this->as)(FINAL_BILLS)->get('/centre/stay-bills')->assertOk()->viewData('page')['props']['stayBills'];
        expect($menu())->toBe(1);
        $none = fn (string $why) => ($this->as)(FINAL_BILLS)->post("{$this->base}/none", ['why' => $why, 'key' => (string) str()->uuid()]);
        $none('')->assertSessionHasErrors('why');
        $none('Billed by hand')->assertSessionHas('message.kind', 'done');
        expect($menu())->toBe(0)->and(($this->file)()['none']['why'])->toBe('Billed by hand');
        ($this->write)();
        expect($menu())->toBe(1)->and(($this->file)()['none'])->toBeNull();
        ($this->close)();
        $board = ($this->as)(FINAL_BILLS)->get('/centre/stay-bills')->viewData('page')['props']['board'];
        expect($menu())->toBe(0)->and($board['rows'][0])->toMatchArray(['state' => 'closed', 'due' => 700_000, 'days' => 0])->and(array_sum($board['chart']['closed']))->toBe(1);
    });
});

describe('who pays', function (): void {
    $deposit = function (object $t, int $cents): void {
        ($t->in)(function () use ($t): void {
            app(AdmissionDesk::class)->open(null, $t->stay);
        });
        $admission = ($t->in)(fn (): string => (string) DB::table('admissions')->value('id'));
        ($t->as)(FINAL_OWNER)->post("/centre/admissions/{$admission}/deposit", ['amount' => (string) intdiv($cents, 100), 'way' => 'card', 'key' => (string) str()->uuid()])->assertSessionHas('message.kind', 'done');
    };

    it('uses the deposit only for what the patient has to pay', function () use ($deposit): void {
        ($this->aid)();
        $deposit($this, 500_000);
        ($this->write)();
        ($this->close)();
        $use = fn () => ($this->as)(FINAL_BILLS)->post("{$this->base}/deposit", ['key' => (string) str()->uuid()]);
        expect(($this->file)()['closed'])->toMatchArray(['due' => 0, 'open' => 700_000])->and(($this->in)(fn (): int => Claim::query()->count()))->toBe(1);
        $use()->assertSessionHas('message.kind', 'stopped');
        $bill = ($this->bill)()->id;
        ($this->as)(FINAL_BILLS)->post("/centre/bills/{$bill}/own", ['amount' => '1200', 'why' => ($this->in)(fn (): string => (string) array_key_first(app(OwnPartRules::class)->why)), 'words' => '', 'looked' => true, 'send' => false])->assertSessionHas('message.kind', 'done');
        $use()->assertSessionHas('message.kind', 'done');
        expect(($this->file)())->toMatchArray(['held' => 380_000])->and(($this->file)()['closed']['due'])->toBe(0);
        $use()->assertSessionHas('message.kind', 'stopped');
    });

    it('is paid in parts when both agree', function (): void {
        ($this->write)();
        ($this->close)();
        expect(($this->file)(FINAL_BILLS)['plan'])->toMatchArray(['owes' => 700_000, 'has' => false])->and(($this->file)()['plan'])->toBeNull();
        ($this->as)(FINAL_BILLS)->post("/centre/plans/for/{$this->patient}", ['key' => (string) str()->uuid(), 'first' => '2027-10-01', 'times' => 3, 'paper' => true])->assertSessionHas('message.kind', 'done');
        expect(($this->file)(FINAL_BILLS)['plan']['has'])->toBeTrue();
    });

    it('is read by the patient in simple words', function (): void {
        ($this->write)(['words' => 'Thank you']);
        ($this->close)();
        $link = ($this->me)();
        $b = at($this, FINAL_PATIENT)->get("/me/money/{$link->id}/".($this->bill)()->id)->assertOk()->viewData('page')['props']['page']['bill'];
        expect($b['stay'])->toBe(['from' => '2027-09-17', 'until' => '2027-09-20', 'nights' => 3, 'words' => 'Thank you', 'told' => null])->and($b['lines'][0])->toBe(['name' => 'Night A', 'quantity' => 2, 'amount' => 400_000, 'price' => 200_000, 'unit' => 'night'])
            ->and(json_encode($b))->not->toContain('secret')->not->toContain('found');
    });

    it('keeps still when somebody has died', function (): void {
        ($this->set)(['way' => 'died']);
        ($this->write)();
        ($this->close)()->assertSessionHas('message.kind', 'done');
        $bill = ($this->bill)()->id;
        ($this->as)(FINAL_BILLS)->post("/centre/bills/{$bill}/send")->assertSessionHas('message.kind', 'stopped');
        ($this->as)(FINAL_BILLS)->post("/centre/plans/statement/{$this->patient}")->assertSessionHas('message.kind', 'stopped');
        ($this->as)(FINAL_BILLS)->post("/centre/plans/for/{$this->patient}", ['key' => (string) str()->uuid(), 'first' => '2027-10-01', 'times' => 3, 'paper' => false])->assertSessionHas('message.kind', 'stopped');
        $link = ($this->me)();
        at($this, FINAL_PATIENT)->get("/me/money/{$link->id}/{$bill}")->assertNotFound();
        expect(at($this, FINAL_PATIENT)->get('/me/money')->assertOk()->viewData('page')['props']['mine']['rows'])->toBe([])->and(($this->file)(FINAL_BILLS)['plan'])->toBeNull();
        ($this->as)(FINAL_BILLS)->get("/centre/bills/{$bill}/paper")->assertOk();
    });
});
