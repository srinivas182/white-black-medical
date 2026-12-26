<?php

declare(strict_types=1);

use App\Bills\Bill;
use App\Bills\BillLine;
use App\Bills\Drawer;
use App\Bills\Payment;
use App\Bills\Period;
use App\Bills\SafeMove;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Prices\Service;
use App\Tenancy\CentreContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

const KEEPER = '0821111111';
const SECONDS = '0825555555';
const TILLER = '0823333333';

function inIncome(Centre $centre, Closure $work): mixed
{
    app()->forgetScopedInstances();

    return app(CentreContext::class)->run($centre->id, $work);
}

beforeEach(function (): void {
    // Wednesday 14 April 2027.
    $this->travelTo(new DateTimeImmutable('2027-04-14 15:00', new DateTimeZone('Africa/Johannesburg')));
    $this->centre = openCentre('Sunrise', KEEPER);
    inIncome($this->centre, function (): void {
        $owner = StaffMember::query()->sole();
        app(Team::class)->invite(Phone::from(SECONDS), 'Lebo Practice', ['practice-manager'], $owner);
        app(Team::class)->invite(Phone::from(TILLER), 'Zanele Dube', ['receptionist'], $owner);
        StaffMember::query()->where('status', 'invited')->update(['status' => 'active']);
        $this->owner = $owner->id;
        $this->desk = StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->roles === ['receptionist'])->id;
        $this->visit = Service::create(['name' => 'Doctor visit', 'kind' => 'visit', 'minutes' => 15, 'vat_kind' => 'standard'])->id;
        $this->test = Service::create(['name' => 'Blood test', 'kind' => 'test', 'minutes' => 10, 'vat_kind' => 'standard'])->id;
    });
    at($this, KEEPER, $this->centre)->post('/centre/patients', ['first_name' => 'Sipho', 'last_name' => 'Khumalo', 'birth_date' => '1975-03-30', 'sex' => 'male', 'id_kind' => 'none', 'payer' => 'cash']);
    $this->patient = inIncome($this->centre, fn () => Patient::query()->sole()->id);
    $this->sold = fn (string $day, int $cents, ?int $paid = null, string $way = 'card', array $more = []): string => inIncome($this->centre, function () use ($day, $cents, $paid, $way, $more): string {
        $service = $more['service'] ?? $this->visit;
        unset($more['service']);
        $bill = Bill::create(['number' => (int) Bill::query()->max('number') + 1, 'patient_id' => $this->patient, 'staff_member_id' => $this->owner, 'payer' => 'cash', 'day' => $day, 'total_cents' => $cents, 'vat_cents' => 0, 'discount_cents' => 0, 'details' => ['patient' => 'Sipho Khumalo'], 'key' => (string) Str::uuid(), 'made_by' => $this->owner, ...$more]);
        BillLine::create(['bill_id' => $bill->id, 'service_id' => $service, 'name' => 'x', 'quantity' => 1, 'price_cents' => abs($cents), 'discount_cents' => 0, 'amount_cents' => $cents, 'vat_kind' => 'standard', 'vat_rate' => 0, 'vat_cents' => 0]);
        ($paid ?? $cents) === 0 || Payment::create(['bill_id' => $bill->id, 'number' => (int) Payment::query()->max('number') + 1, 'way' => $way, 'amount_cents' => $paid ?? $cents, 'day' => $day, 'key' => (string) Str::uuid(), 'received_by' => $this->owner]);

        return $bill->id;
    });
    $this->page = fn (string $period = 'month', string $who = KEEPER): array => at($this, $who, $this->centre)->get("/centre/income?period={$period}")->assertOk()->viewData('page')['props'];
    $this->drawer = fn (int $counted, int $float = 50_000, string $state = 'agreed') => inIncome($this->centre, fn () => Drawer::create(['staff_member_id' => $this->desk, 'state' => $state, 'float_cents' => $float, 'opened_at' => now(), 'closed_day' => '2027-04-14', 'counted_cents' => $counted, 'expected_cents' => $counted]));
    $this->safe = fn (string $what, string $amount, string $note = '', string $who = KEEPER) => at($this, $who, $this->centre)->from('/centre/safe')->post('/centre/safe', ['what' => $what, 'amount' => $amount, 'note' => $note, 'key' => (string) Str::uuid()]);
    $this->vault = fn (string $who = KEEPER): array => at($this, $who, $this->centre)->get('/centre/safe')->assertOk()->viewData('page')['props'];
});

it('compares only the same number of days', function (string $today, string $key, array $now, array $before): void {
    $this->travelTo(new DateTimeImmutable("{$today} 12:00", new DateTimeZone('Africa/Johannesburg')));
    $period = Period::of($key, Country::of('ZA'));
    expect($period->days())->toBe($now)->and($period->daysBefore())->toBe($before);
})->with([
    ['2027-04-14', 'day', ['2027-04-14', '2027-04-14'], ['2027-04-07', '2027-04-07']],
    ['2027-04-14', 'week', ['2027-04-12', '2027-04-14'], ['2027-04-05', '2027-04-07']],
    ['2027-04-14', 'month', ['2027-04-01', '2027-04-14'], ['2027-03-01', '2027-03-14']],
    ['2027-03-31', 'month', ['2027-03-01', '2027-03-31'], ['2027-02-01', '2027-02-28']],
    ['2027-01-01', 'month', ['2027-01-01', '2027-01-01'], ['2026-12-01', '2026-12-01']],
]);

it('adds up what came in and what was billed, next to the days before', function (): void {
    ($this->sold)('2027-04-02', 52_000);
    ($this->sold)('2027-04-13', 30_000, 10_000, 'cash', ['service' => $this->test]);
    ($this->sold)('2027-03-10', 40_000);
    // After the 14th of March: not in the same stretch.
    ($this->sold)('2027-03-20', 99_000);
    $page = ($this->page)();
    expect($page['received'])->toBe(['now' => 62_000, 'before' => 40_000, 'percent' => 55])->and($page['billed'])->toBe(['now' => 82_000, 'before' => 40_000, 'percent' => 105])
        ->and($page['services'])->toBe([['name' => 'Doctor visit', 'value' => 52_000], ['name' => 'Blood test', 'value' => 30_000]])
        ->and(collect($page['ways'])->pluck('value', 'name')->all())->toMatchArray(['Cash' => 10_000, 'Card' => 52_000])
        ->and($page['doctors'])->toBe([['name' => 'Owner of Sunrise', 'value' => 62_000]])
        ->and($page['line']['now'])->toHaveCount(14)->and($page['line']['now'][13])->toBe(62_000)->and($page['line']['now'][1])->toBe(52_000)->and($page['line']['before'][13])->toBe(40_000);
    expect(($this->page)('week')['received'])->toBe(['now' => 10_000, 'before' => 0, 'percent' => null])->and(($this->page)('day')['line']['before'])->toBeNull();
});

it('takes a cancelled bill and money given back out again', function (): void {
    $id = ($this->sold)('2027-04-02', 52_000);
    ($this->sold)('2027-04-03', -52_000, -52_000, 'card', ['corrects_id' => $id]);
    $page = ($this->page)();
    expect($page['received']['now'])->toBe(0)->and($page['billed']['now'])->toBe(0)->and($page['services'])->toBe([])->and($page['doctors'])->toBe([]);
});

it('shows open bills by age, the oldest first', function (): void {
    ($this->sold)('2027-04-10', 10_000, 0);
    ($this->sold)('2027-03-15', 20_000, 5_000);
    ($this->sold)('2027-03-14', 30_000, 0, 'card', ['payer' => 'medical_aid']);
    ($this->sold)('2026-12-01', 40_000, 0);
    ($this->sold)('2026-12-02', 1_000);
    $open = ($this->page)()['open'];
    expect($open['total'])->toBe(95_000)->and($open['count'])->toBe(4)->and(array_column($open['ages'], 'value'))->toBe([25_000, 30_000, 0, 40_000])->and(array_column($open['ages'], 'note'))->toBe(['2 bills', '1 bill', '0 bills', '1 bill'])
        ->and(array_column($open['payers'], 'value'))->toBe([65_000, 30_000])->and(array_column($open['oldest'], 'open'))->toBe([40_000, 30_000, 15_000, 10_000])->and($open['oldest'][0]['days'])->toBe(134);
});

it('is for the owner, practice manager and finance only', function (): void {
    at($this, TILLER, $this->centre)->get('/centre/income')->assertForbidden();
    at($this, TILLER, $this->centre)->get('/centre/safe')->assertForbidden();
    at($this, TILLER, $this->centre)->get('/centre/cash/paper')->assertForbidden();
    ($this->safe)('bank', '10', '1', TILLER)->assertForbidden();
    at($this, SECONDS, $this->centre)->put('/centre/cash/limit', ['limit' => '20'])->assertForbidden();
    ($this->page)('day', SECONDS);
});

it('follows the cash from the drawer over the safe to the bank', function (): void {
    ($this->drawer)(152_000);
    ($this->drawer)(80_000, 50_000, 'waiting');
    // Still being counted: nothing goes to the safe. One has R100 less than its change: that is filled up out of the safe.
    ($this->drawer)(90_000, 50_000, 'counted');
    ($this->drawer)(40_000);
    expect(($this->vault)()['balance'])->toBe(122_000);
    ($this->safe)('bank', '1000')->assertSessionHasErrors(['note' => 'Type the number on the deposit slip.']);
    ($this->safe)('bank', '1 500', 'DEP 1')->assertSessionHas('message.text', 'There should be only R1 220 in the safe. Is there more? Count the safe first.');
    ($this->safe)('bank', '1000', 'DEP 1')->assertSessionHas('message.kind', 'done');
    ($this->safe)('out', '120', 'Change for Monday')->assertSessionHas('message.kind', 'done');
    $vault = ($this->vault)();
    expect($vault['balance'])->toBe(10_000)->and($vault['numbers'])->toMatchArray(['onTheWay' => 100_000, 'onTheWayCount' => 1, 'late' => 0, 'banked' => 100_000]);
    expect(json_encode(inIncome($this->centre, fn () => DB::table('safe_moves')->get())))->not->toContain('DEP 1');
});

it('lets somebody else look for the deposit at the bank', function (): void {
    ($this->drawer)(150_000);
    ($this->safe)('bank', '1000', 'DEP 1');
    $id = inIncome($this->centre, fn () => SafeMove::query()->sole()->id);
    // As long as nobody else works here, the owner may look alone.
    inIncome($this->centre, fn () => StaffMember::query()->whereKeyNot($this->owner)->update(['status' => 'invited']));
    expect(($this->vault)()['moves'][0]['mayCheck'])->toBeTrue();
    inIncome($this->centre, fn () => StaffMember::query()->whereKeyNot($this->owner)->update(['status' => 'active']));
    expect(($this->vault)()['moves'][0]['mayCheck'])->toBeFalse();
    at($this, KEEPER, $this->centre)->from('/centre/safe')->post("/centre/safe/{$id}/seen")->assertSessionHas('message.text', 'Somebody else has to look for your own deposit on the bank statement.');
    $this->travel(4)->days();
    expect(($this->vault)(SECONDS)['numbers']['late'])->toBe(1);
    at($this, SECONDS, $this->centre)->from('/centre/safe')->post("/centre/safe/{$id}/seen")->assertSessionHas('message.title', 'The money is in the bank');
    expect(($this->vault)()['moves'][0]['seenBy'])->toBe('Lebo Practice')->and(($this->vault)()['numbers']['onTheWay'])->toBe(0);
    at($this, KEEPER, $this->centre)->from('/centre/safe')->post("/centre/safe/{$id}/undo")->assertSessionHas('message.kind', 'stopped');
});

it('undoes with a second line, and never changes the first', function (): void {
    ($this->drawer)(150_000);
    ($this->safe)('bank', '1000', 'DEP 1');
    $id = inIncome($this->centre, fn () => SafeMove::query()->sole()->id);
    at($this, KEEPER, $this->centre)->from('/centre/safe')->post("/centre/safe/{$id}/undo")->assertSessionHas('message.title', 'Undone');
    at($this, KEEPER, $this->centre)->from('/centre/safe')->post("/centre/safe/{$id}/undo")->assertSessionHas('message.kind', 'stopped');
    at($this, KEEPER, $this->centre)->from('/centre/safe')->post("/centre/safe/{$id}/seen")->assertSessionHas('message.kind', 'stopped');
    expect(($this->vault)()['balance'])->toBe(100_000)->and(inIncome($this->centre, fn () => SafeMove::query()->count()))->toBe(2);
    inIncome($this->centre, fn () => DB::table('safe_moves')->update(['amount_cents' => 1]));
})->throws(QueryException::class);

it('counts the safe, and asks why when it differs', function (): void {
    ($this->drawer)(150_000);
    ($this->safe)('count', '1000')->assertSessionHas('message.title', 'The safe is right');
    ($this->safe)('count', '950')->assertSessionHas('message.text', 'R50 too little. Count again, or type the reason and save it.');
    expect(($this->vault)()['balance'])->toBe(100_000);
    ($this->safe)('count', '950', 'Coins fell out')->assertSessionHas('message.title', 'The count is saved');
    expect(($this->vault)()['balance'])->toBe(95_000)->and(($this->vault)()['numbers']['difference'])->toBe(-5_000);
});

it('lets a person close a small difference alone, but not again and again', function (): void {
    at($this, KEEPER, $this->centre)->put('/centre/cash/limit', ['limit' => '200'])->assertSessionHasErrors('limit');
    at($this, KEEPER, $this->centre)->put('/centre/cash/limit', ['limit' => '20'])->assertSessionHas('message.kind', 'done');
    $shift = function (int $coins): string {
        at($this, TILLER, $this->centre)->post('/centre/cash', ['amount' => '100']);
        $id = inIncome($this->centre, fn () => Drawer::query()->where('state', 'open')->sole()->id);
        at($this, TILLER, $this->centre)->post("/centre/cash/{$id}/counts", ['key' => (string) Str::uuid(), 'pieces' => [500 => $coins]]);
        at($this, TILLER, $this->centre)->post("/centre/cash/{$id}/reason", ['reason' => 'Wrong change']);

        return inIncome($this->centre, fn () => Drawer::query()->findOrFail($id)->state);
    };
    // R100 should be there. R80 is within the limit, R75 is not.
    expect($shift(16))->toBe('agreed')->and($shift(15))->toBe('waiting')->and($shift(17))->toBe('agreed')->and($shift(24))->toBe('agreed')->and($shift(19))->toBe('waiting');
    $this->travel(31)->days();
    expect($shift(19))->toBe('agreed');
});

it('needs a yes for every difference as long as the owner sets no limit', function (): void {
    at($this, TILLER, $this->centre)->post('/centre/cash', ['amount' => '100']);
    $id = inIncome($this->centre, fn () => Drawer::query()->sole()->id);
    at($this, TILLER, $this->centre)->post("/centre/cash/{$id}/counts", ['key' => (string) Str::uuid(), 'pieces' => [500 => 19]]);
    at($this, TILLER, $this->centre)->get("/centre/cash/{$id}")->assertInertia(fn (AssertableInertia $p) => $p->where('drawer.may.finish', false));
    at($this, TILLER, $this->centre)->post("/centre/cash/{$id}/reason", ['reason' => 'Wrong change'])->assertSessionHas('message.title', 'Sent for a yes');
});

it('puts the whole day on one paper', function (): void {
    ($this->sold)('2027-04-14', 52_000);
    ($this->sold)('2027-04-14', 30_000, 30_000, 'cash');
    ($this->sold)('2027-04-13', 99_000);
    ($this->drawer)(80_000);
    ($this->safe)('bank', '300', 'DEP 7');
    $paper = at($this, SECONDS, $this->centre)->get('/centre/cash/paper')->assertOk()->viewData('page')['props']['paper'];
    expect($paper['received'])->toBe(82_000)->and($paper['toSafe'])->toBe(30_000)->and($paper['drawers'][0])->toMatchArray(['person' => 'Zanele Dube', 'difference' => 0])->and($paper['banked'][0])->toMatchArray(['amount' => 30_000, 'slip' => 'DEP 7'])
        ->and($paper['ways'][0])->toBe(['name' => 'Cash', 'value' => 30_000, 'count' => 1]);
    at($this, SECONDS, $this->centre)->get('/centre/cash/paper?day=2027-04-15')->assertSessionHasErrors('day');
});

it('makes the same two months of history for a demo', function (): void {
    $this->artisan('demo:centre', ['phone' => '0829999999', 'name' => 'History', '--history' => true])->assertSuccessful();
    $page = at($this, '0829999999', Centre::query()->where('name', 'History')->sole())->get('/centre/income')->viewData('page')['props'];
    expect($page['received']['now'])->toBeGreaterThan(0)->and($page['received']['before'])->toBeGreaterThan(0)->and($page['open']['ages'][3]['value'])->toBeGreaterThan(0);
});
