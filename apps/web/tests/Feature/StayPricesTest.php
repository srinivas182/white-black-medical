<?php

declare(strict_types=1);

use App\Bills\Bill;
use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Account;
use App\Identity\Phone;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Wards\Admission;
use App\Wards\StayEstimate;
use App\Wards\StayItem;
use App\Wards\StayList;
use App\Wards\StayListPrice;
use App\Wards\StayPlan;
use App\Wards\Ward;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const SPR_OWNER = '0821900001';
const SPR_CASES = '0821900002';
const SPR_MONEY = '0821900003';
const SPR_NURSE = '0821900004';
const SPR_CLERK = '0821900005';
const SPR_PATIENT = '0821900006';

beforeEach(function (): void {
    config(['platform.demo' => true]);
    $this->travelTo(new DateTimeImmutable('2027-09-06 10:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Hillside', SPR_OWNER, 'hospital');

    foreach (['wards', 'stay-ahead', 'admissions', 'stay-prices'] as $key) {
        Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
    }

    $this->in = function (Closure $work): mixed {
        app()->forgetScopedInstances();

        return app(CentreContext::class)->run($this->centre->id, $work);
    };
    $this->ward = ($this->in)(function (): string {
        $owner = StaffMember::query()->sole();
        $owner->update(['roles' => ['centre-owner', 'doctor-and-solo-gp']]);

        foreach ([[SPR_CASES, 'Carl', ['case-manager']], [SPR_MONEY, 'Mary', ['centre-finance']], [SPR_NURSE, 'Grace', ['ward-nurse']], [SPR_CLERK, 'Busi', ['admissions-clerk']]] as [$phone, $name, $roles]) {
            app(Team::class)->invite(Phone::from($phone), $name, $roles, $owner);
        }

        StaffMember::query()->update(['status' => 'active']);

        return Ward::create(['name' => 'Ward A'])->id;
    });
    $this->as = fn (string $phone) => at($this, $phone, $this->centre)->from('/centre/beds/prices');
    $this->post = fn (string $path, array $said, string $by = SPR_CASES) => ($this->as)($by)->post("/centre/{$path}", $said);
    $this->item = function (string $name, string $unit = 'night', ?string $ward = null): string {
        ($this->post)('beds/prices/items', ['name' => $name, 'unit' => $unit, 'ward' => $ward])->assertSessionHas('message.kind', 'done');

        return ($this->in)(fn (): string => StayItem::query()->where('name', $name)->where('active', true)->sole()->id);
    };
    $this->start = function (array $more = []): string {
        ($this->post)('beds/prices/lists', ['own' => true, 'from' => '2027-09-06', ...$more])->assertSessionHas('message.kind', 'done');

        return ($this->in)(fn (): string => StayList::query()->latest()->orderByDesc('id')->firstOrFail()->id);
    };
    $this->step = fn (string $list, string $step, string $by = SPR_CASES, array $more = []) => ($this->post)("stay-lists/{$list}/step", ['step' => $step, ...$more], $by);
    /** A list that counts. */
    $this->list = function (array $prices, array $more = []): string {
        $list = ($this->start)($more);
        ($this->post)("stay-lists/{$list}/prices", ['prices' => $prices])->assertSessionHas('message.kind', 'done');
        ($this->step)($list, 'send');
        ($this->step)($list, 'agree', SPR_MONEY)->assertSessionHas('message.kind', 'done');

        return $list;
    };
    $this->patient = fn (?array $aid = null, string $first = 'Nomvula'): string => ($this->in)(fn (): string => app(PatientBook::class)->register(new PatientDetails($first, $first === 'Nomvula' ? 'Sibiya' : "Family {$first}", $first === 'Nomvula' ? '1983-02-25' : '19'.(50 + crc32($first) % 49).'-05-'.(10 + crc32($first) % 18), 'female', 'none', null, $first === 'Nomvula' ? (string) Phone::from(SPR_PATIENT) : null, $aid === null ? 'cash' : 'medical_aid', $aid, $first === 'Nomvula' ? 'yes' : null), [], 40, StaffMember::query()->oldest()->orderBy('id')->firstOrFail())->id);
    $this->plan = function (string $patient, string $day = '2027-09-09'): string {
        ($this->post)('beds/coming', ['patient' => $patient, 'day' => $day, 'nights' => 2, 'ward' => $this->ward, 'why' => 'A reason', 'key' => (string) str()->uuid()], SPR_OWNER)->assertSessionHas('message.kind', 'done');

        return ($this->in)(fn (): string => StayPlan::query()->where('patient_id', $patient)->latest()->orderByDesc('id')->firstOrFail()->id);
    };
    $this->estimate = fn (string $plan, string $list, array $counts, array $more = [], string $by = SPR_CASES) => ($this->post)("coming/{$plan}/estimate", ['list' => $list, 'counts' => $counts, 'least' => '100', 'most' => '500', 'words' => 'Doctors', 'key' => (string) str()->uuid(), ...$more], $by);
    $this->page = fn (string $plan): array => ($this->as)(SPR_CASES)->get("/centre/coming/{$plan}/estimate")->assertOk()->viewData('page')['props']['page'];
    $this->board = fn (): array => ($this->as)(SPR_CASES)->get('/centre/beds/prices')->assertOk()->viewData('page')['props']['board'];
    $this->aid = fn (string $scheme, string $plan = 'Gold'): array => ['scheme' => $scheme, 'plan' => $plan, 'member' => '123', 'dependant' => '01'];
});

it('is gone when it is off, or when something it needs is off', function (string $key): void {
    $plan = ($this->plan)(($this->patient)());
    ($this->page)($plan);
    Update::query()->where('key', $key)->delete();
    app()->forgetScopedInstances();
    ($this->as)(SPR_OWNER)->get('/centre/beds/prices')->assertNotFound();
    ($this->as)(SPR_OWNER)->get("/centre/coming/{$plan}/estimate")->assertNotFound();
})->with(['wards', 'stay-ahead', 'stay-prices']);

it('is for people who work with prices', function (): void {
    ($this->as)(SPR_NURSE)->get('/centre/beds/prices')->assertForbidden();
    ($this->as)(SPR_CLERK)->get('/centre/beds/prices')->assertOk();
    ($this->post)('beds/prices/items', ['name' => 'Night', 'unit' => 'night'], SPR_CLERK)->assertForbidden();
    ($this->post)('beds/prices/rule', ['who' => 'own', 'way' => 'none'], SPR_CASES)->assertForbidden();
    ($this->post)('beds/prices/rule', ['who' => 'own', 'way' => 'none'], SPR_MONEY)->assertSessionHas('message.kind', 'done');
});

describe('a price list', function (): void {
    it('counts only after somebody else said yes, and then stays as it is', function (): void {
        $night = ($this->item)('Night');
        ($this->post)('beds/prices/items', ['name' => 'night', 'unit' => 'day'])->assertSessionHas('message.kind', 'stopped');
        $list = ($this->start)();
        ($this->post)('beds/prices/lists', ['own' => true, 'from' => '2027-09-07'])->assertSessionHas('message.kind', 'stopped');
        ($this->step)($list, 'send')->assertSessionHas('message.kind', 'stopped');
        ($this->post)("stay-lists/{$list}/prices", ['prices' => [$night => 'much']])->assertSessionHasErrors("prices.{$night}");
        ($this->post)("stay-lists/{$list}/prices", ['prices' => [$night => '2000,50']]);
        ($this->step)($list, 'agree', SPR_MONEY)->assertSessionHas('message.kind', 'stopped');
        ($this->step)($list, 'send');
        ($this->post)("stay-lists/{$list}/prices", ['prices' => [$night => '1']])->assertSessionHas('message.kind', 'stopped');
        ($this->step)($list, 'agree', SPR_CASES)->assertForbidden();
        ($this->step)($list, 'back', SPR_MONEY)->assertSessionHasErrors('why');
        ($this->step)($list, 'back', SPR_MONEY, ['why' => 'Too low'])->assertSessionHas('message.kind', 'done');
        // Mary changes a price herself, so now she cannot say yes.
        ($this->post)("stay-lists/{$list}/prices", ['prices' => [$night => '2100']], SPR_MONEY);
        ($this->step)($list, 'send');
        ($this->step)($list, 'agree', SPR_MONEY)->assertSessionHas('message.kind', 'stopped');
        expect(($this->board)()['lists'][0]['state'])->toBe('waiting');
        ($this->step)($list, 'agree', SPR_OWNER)->assertSessionHas('message.kind', 'done');
        expect(($this->board)()['lists'][0]['state'])->toBe('now');
        // Not past the program either.
        expect(fn () => ($this->in)(fn () => DB::transaction(fn () => StayListPrice::query()->update(['cents' => 1]))))->toThrow(QueryException::class)
            ->and(fn () => ($this->in)(fn () => DB::transaction(fn () => StayListPrice::query()->delete())))->toThrow(QueryException::class)
            ->and(fn () => ($this->in)(fn () => DB::transaction(fn () => StayListPrice::create(['list_id' => $list, 'item_id' => $night, 'cents' => 5]))))->toThrow(QueryException::class)
            ->and(fn () => ($this->in)(fn () => DB::transaction(fn () => StayList::query()->update(['starts_on' => '2027-01-01']))))->toThrow(QueryException::class);
    });

    it('has two people in the database too', function (): void {
        $list = ($this->start)();
        $me = ($this->in)(fn (): string => StaffMember::query()->oldest()->orderBy('id')->firstOrFail()->id);
        expect(fn () => ($this->in)(fn () => DB::transaction(fn () => StayList::query()->whereKey($list)->update(['state' => 'agreed', 'sent_by' => $me, 'agreed_by' => $me]))))->toThrow(QueryException::class);
    });

    it('begins with an older one and a raise, and the old one counts until the new day', function (): void {
        [$night, $gone] = [($this->item)('Night'), ($this->item)('Old thing', 'once')];
        $first = ($this->list)([$night => '2000', $gone => '50']);
        ($this->post)("beds/prices/items/{$gone}/off", []);
        $next = ($this->start)(['from' => '2027-10-01', 'copy' => $first, 'raise' => '4,5']);
        $sheet = ($this->as)(SPR_CASES)->get("/centre/stay-lists/{$next}")->assertOk()->viewData('page')['props']['sheet'];
        expect($sheet['rows'])->toHaveCount(1)->and($sheet['rows'][0])->toMatchArray(['cents' => 209_000, 'before' => 200_000]);
        ($this->step)($next, 'send');
        ($this->step)($next, 'agree', SPR_MONEY);
        expect(array_column(($this->board)()['lists'], 'state'))->toBe(['later', 'now']);
        $prices = fn (string $day): array => (array) ($this->page)(($this->plan)(($this->patient)(null, "P{$day}"), $day))['lists'][0]['prices'];
        expect($prices('2027-09-30')[$night])->toBe(200_000)->and($prices('2027-10-01')[$night])->toBe(209_000);
        ($this->post)('beds/prices/lists', ['own' => true, 'from' => '2027-09-05'])->assertSessionHas('message.kind', 'stopped');
    });

    it('is not agreed after its first day is over', function (): void {
        $list = ($this->start)();
        ($this->post)("stay-lists/{$list}/prices", ['prices' => [($this->item)('Night') => '2000']]);
        ($this->step)($list, 'send');
        $this->travel(1)->days();
        ($this->step)($list, 'agree', SPR_MONEY)->assertSessionHas('message.kind', 'stopped');
    });

    it('takes all lines of a spreadsheet, or none', function (): void {
        ($this->item)('Night');
        $list = ($this->start)();
        $paste = fn (string $text) => ($this->post)("stay-lists/{$list}/paste", ['text' => $text]);
        $many = fn (): int => ($this->in)(fn (): int => StayListPrice::query()->count());
        $paste("Name\tPrice\nNight\t2000\nTheatre\t100")->assertSessionHas('message.text', 'Nothing was taken. Please look at line 3: "Theatre" is new, so write how it is counted.');
        $paste("Night;2000\nNight;2100")->assertSessionHas('message.kind', 'stopped');
        $paste("Night;2000\nTheatre;x;minute")->assertSessionHas('message.kind', 'stopped');
        expect($many())->toBe(0);
        $paste("Name\tPrice\tCounted\r\nnight\tR 2 000,50\r\n\r\nTheatre\t100\tMinute\r\n")->assertSessionHas('message.title', '2 prices are taken');
        expect($many())->toBe(2)->and(($this->in)(fn (): array => StayItem::query()->orderBy('name')->pluck('unit', 'name')->all()))->toBe(['Night' => 'night', 'Theatre' => 'minute']);
    });
});

it('finds the list of the plan, else of the medical aid, and never takes another one by itself', function (): void {
    $night = ($this->item)('Night', 'night', $this->ward);
    $own = ($this->list)([$night => '3000']);
    $aid = ($this->list)([$night => '2000'], ['own' => false, 'scheme' => 'Test Aid']);
    $gold = ($this->list)([$night => '2500'], ['own' => false, 'scheme' => 'test  aid', 'plan' => 'GOLD']);
    $fits = fn (?array $aid, string $first): ?string => ($this->page)(($this->plan)(($this->patient)($aid, $first)))['fits'];
    expect($fits(null, 'A'))->toBe($own)->and($fits(($this->aid)('TEST AID'), 'B'))->toBe($gold)->and($fits(($this->aid)('Test Aid', 'Silver'), 'C'))->toBe($aid)->and($fits(($this->aid)('Other Aid'), 'D'))->toBeNull();
    expect(($this->board)()['missing'])->toBe([['name' => 'Other Aid', 'many' => 1]]);
});

it('makes an estimate that the patient sees, with how it was counted', function (): void {
    [$night, $theatre, $extra] = [($this->item)('Night', 'night', $this->ward), ($this->item)('Theatre', 'minute'), ($this->item)('Scan', 'once')];
    $list = ($this->list)([$night => '2000', $theatre => '10']);
    $patient = ($this->patient)();
    $plan = ($this->plan)($patient);
    $person = Account::forPhone(Phone::from(SPR_PATIENT))->people()->create(['first_name' => 'Nomvula', 'last_name' => 'Sibiya', 'birth_date' => '1983-02-25', 'relation' => 'self']);
    CareLink::create(['person_id' => $person->id, 'for_centre_id' => $this->centre->id, 'patient_id' => $patient, 'checked_at' => now(), 'sees_all' => true]);
    ($this->estimate)($plan, $list, [$night => 2], by: SPR_NURSE)->assertForbidden();
    ($this->estimate)($plan, $list, [$night => 0])->assertSessionHas('message.kind', 'stopped');
    // A sum with a hole in it is no sum.
    ($this->estimate)($plan, $list, [$night => 2, $extra => 1])->assertSessionHas('message.text', 'No price stands in this list for: Scan. Write it in a new list, or leave it out and name it under "What is not in it".');
    ($this->estimate)($plan, $list, [$night => 2], ['most' => '4000,01'])->assertSessionHas('message.kind', 'stopped');
    ($this->estimate)($plan, (string) str()->uuid(), [$night => 2])->assertSessionHas('message.kind', 'stopped');
    $key = (string) str()->uuid();
    ($this->estimate)($plan, $list, [$night => 2, $theatre => 45], ['key' => $key])->assertSessionHas('message.kind', 'done');
    ($this->estimate)($plan, $list, [$night => 2, $theatre => 45], ['key' => $key]);
    expect(($this->in)(fn (): int => StayEstimate::query()->count()))->toBe(1);
    $cost = at($this, SPR_PATIENT)->get('/me/stay')->assertOk()->viewData('page')['props']['page']['rows'][0]['cost'];
    expect($cost)->toMatchArray(['total' => 445_000, 'least' => 10_000, 'most' => 50_000, 'words' => 'Doctors', 'lines' => [['name' => 'Night', 'unit' => 'night', 'count' => 2, 'cents' => 200_000], ['name' => 'Theatre', 'unit' => 'minute', 'count' => 45, 'cents' => 1_000]]]);
    // Written by hand afterwards: then nothing was counted.
    ($this->post)("coming/{$plan}/cost", ['total' => '5000', 'least' => '0', 'most' => '5000', 'words' => ''], SPR_CLERK);
    expect(at($this, SPR_PATIENT)->get('/me/stay')->viewData('page')['props']['page']['rows'][0]['cost'])->toMatchArray(['total' => 500_000, 'lines' => []]);
    expect(fn () => ($this->in)(fn () => DB::transaction(fn () => StayEstimate::query()->update(['cost_id' => 1]))))->toThrow(QueryException::class);
});

it('proposes a deposit by the own rule of the hospital, and asks for nothing by itself', function (): void {
    $night = ($this->item)('Night');
    $list = ($this->list)([$night => '2000']);
    $plan = ($this->plan)(($this->patient)());
    ($this->post)('beds/admissions', ['plan' => $plan], SPR_CLERK);
    $id = ($this->in)(fn (): string => Admission::query()->sole()->id);
    $file = fn (): array => ($this->as)(SPR_CLERK)->get("/centre/admissions/{$id}")->viewData('page')['props']['admission'];
    $rule = fn (array $said) => ($this->post)('beds/prices/rule', ['who' => 'own', ...$said], SPR_OWNER);
    expect($file()['proposal'])->toBeNull();
    $rule(['way' => 'part'])->assertSessionHasErrors('percent');
    $rule(['way' => 'fixed', 'cents' => '0'])->assertSessionHasErrors('cents');
    $rule(['way' => 'part', 'percent' => 33]);
    expect($file()['proposal'])->toBe(['cents' => null, 'percent' => 33]);
    ($this->estimate)($plan, $list, [$night => 2], ['most' => '2500', 'least' => '2500']);
    expect($file()['proposal'])->toBe(['cents' => 82_500, 'percent' => 33])->and($file()['asks'])->toBe([]);
    $rule(['way' => 'fixed', 'cents' => '1500']);
    expect($file()['proposal'])->toBe(['cents' => 150_000, 'percent' => null]);
    $rule(['way' => 'none']);
    expect($file()['proposal'])->toBeNull();
});

it('compares what was told with the bills', function (): void {
    $night = ($this->item)('Night');
    $list = ($this->list)([$night => '2000']);
    $plan = ($this->plan)($patient = ($this->patient)(), '2027-09-06');
    ($this->estimate)($plan, $list, [$night => 2]);
    $bill = fn (int $cents, string $of, ?string $corrects = null): string => ($this->in)(fn (): string => Bill::create(['number' => (int) Bill::query()->max('number') + 1, 'patient_id' => $of, 'payer' => 'cash', 'day' => '2027-09-06', 'total_cents' => $cents, 'vat_cents' => 0, 'discount_cents' => 0, 'corrects_id' => $corrects, 'details' => ['patient' => 'x'], 'key' => (string) str()->uuid(), 'made_by' => StaffMember::query()->firstOrFail()->id])->id);
    [$a, $b, $c] = [$bill(420_000, $patient), $bill(50_000, $patient), $bill(1_000, ($this->patient)(null, 'Other'))];
    $bill(-20_000, $patient, $b);
    $choose = fn (array $bills) => ($this->post)("coming/{$plan}/estimate/bills", ['bills' => $bills]);
    $choose([$a])->assertSessionHas('message.kind', 'stopped');
    ($this->post)("coming/{$plan}/here", [], SPR_CLERK);
    expect(($this->board)()['learned'])->toBe(['rows' => [], 'waits' => 1]);
    $choose([$a, $c])->assertSessionHas('message.kind', 'stopped');
    $choose([$a, $b])->assertSessionHas('message.kind', 'done');
    expect(($this->board)()['learned'])->toMatchArray(['waits' => 0])->and(($this->board)()['learned']['rows'][0])->toMatchArray(['told' => 400_000, 'billed' => 450_000]);
    $choose([$a]);
    expect(($this->board)()['learned']['rows'][0]['billed'])->toBe(420_000)->and(array_column(($this->page)($plan)['bills'], 'on'))->toBe([true, false]);
});

it('has lists and estimates for a demo', function (): void {
    $this->travelBack();
    $this->artisan('demo:centre', ['phone' => '0821900099', 'name' => 'Demo hospital', '--beds' => '0821900098', '--coming' => '0821900097'])->assertSuccessful();
    $centre = Centre::query()->where('name', 'Demo hospital')->sole();
    $board = at($this, '0821900099', $centre)->get('/centre/beds/prices')->assertOk()->viewData('page')['props']['board'];
    expect(collect($board['lists'])->countBy('state')->all())->toBe(['waiting' => 1, 'now' => 2])->and($board['learned']['rows'])->toHaveCount(5);
    expect(at($this, '0821900097')->get('/me/stay')->viewData('page')['props']['page']['rows'][0]['cost']['lines'])->toHaveCount(3);
});
