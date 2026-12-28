<?php

declare(strict_types=1);

use App\Activity\Activity;
use App\Bills\Bill;
use App\Bills\Drawer;
use App\Bills\DrawerCount;
use App\Bills\Payment;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Identity\Phone;
use App\Patients\Patient;
use App\Prices\Service;
use App\Tenancy\CentreContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

const CHIEF = '0821111111';
const TILL = '0823333333';
const DEPUTY = '0825555555';

function inDrawers(Centre $centre, Closure $work): mixed
{
    app()->forgetScopedInstances();

    return app(CentreContext::class)->run($centre->id, $work);
}

beforeEach(function (): void {
    $this->artisan('demo:centre', ['phone' => CHIEF]);
    $this->centre = Centre::query()->sole();
    [$this->patient, $this->visit] = inDrawers($this->centre, function (): array {
        $owner = StaffMember::query()->oldest()->oldest('id')->get()->firstOrFail(fn (StaffMember $m): bool => $m->isOwner());
        app(Team::class)->invite(Phone::from(TILL), 'Zanele Dube', ['receptionist'], $owner);

        return [Patient::query()->where('file_number', 5)->sole()->id, Service::query()->where('name', 'Doctor visit')->sole()->id];
    });
    $this->as = fn (string $who) => at($this, $who, $this->centre)->from('/centre/cash');
    $this->mine = fn (string $name = 'Zanele Dube'): Drawer => inDrawers($this->centre, fn (): Drawer => Drawer::query()->whereIn('staff_member_id', StaffMember::query()->get()->filter(fn (StaffMember $m): bool => $m->name === $name)->pluck('id'))->latest('opened_at')->latest('id')->firstOrFail());
    // A bill of R520, paid by TILL.
    $this->sell = function (string $amount = '520', string $way = 'cash', string $who = TILL): Payment {
        ($this->as)($who)->post("/centre/patients/{$this->patient}/bill", ['key' => (string) Str::uuid(), 'payer' => 'cash', 'lines' => [['service' => $this->visit, 'quantity' => 1]], 'expected' => 52000])->assertSessionHas('message.kind', 'done');
        $bill = inDrawers($this->centre, fn () => Bill::query()->latest('number')->firstOrFail()->id);
        ($this->as)($who)->post("/centre/bills/{$bill}/payments", ['key' => (string) Str::uuid(), 'way' => $way, 'amount' => $amount])->assertSessionHas('message.kind', 'done');

        return inDrawers($this->centre, fn () => Payment::query()->latest('number')->firstOrFail());
    };
    $this->count = fn (string $id, array $pieces, string $who = TILL, ?string $key = null) => ($this->as)($who)->post("/centre/cash/{$id}/counts", ['key' => $key ?? (string) Str::uuid(), 'pieces' => $pieces]);
});

it('finishes a drawer that is right without a second person', function (): void {
    ($this->as)(TILL)->post('/centre/cash', ['amount' => '500'])->assertSessionHas('message.title', 'Your drawer is open');
    ($this->as)(TILL)->post('/centre/cash', ['amount' => '500'])->assertSessionHas('message.kind', 'stopped');
    ($this->sell)();
    ($this->sell)('520', 'card');
    $id = ($this->mine)()->id;
    // R500 for change and R520 in cash. The card is not in the drawer.
    ($this->count)($id, [20000 => 5, 2000 => 1])->assertSessionHas('message.title', 'The drawer is right');
    ($this->as)(TILL)->get("/centre/cash/{$id}")->assertInertia(fn (AssertableInertia $p) => $p->where('drawer.state', 'agreed')->where('drawer.difference', 0)->where('drawer.counted.toSafe', 52000)->where('drawer.counted.ways.1.name', 'Card')->where('drawer.counted.ways.1.value', 52000)->where('drawer.may.count', false));
    ($this->as)(TILL)->get('/centre/cash')->assertInertia(fn (AssertableInertia $p) => $p->where('lastFloat', 50000)->where('mayStart', true)->where('mine', null)->has('history', 1)->where('numbers.toSafe', 52000));
});

it('opens a drawer by itself with the first cash, so nobody has to stop', function (): void {
    expect(($this->sell)('100', 'card')->drawer_id)->toBeNull();
    $paid = ($this->sell)('100');
    $drawer = ($this->mine)();
    expect($paid->drawer_id)->toBe($drawer->id)->and($drawer->by_itself)->toBeTrue()->and($drawer->float_cents)->toBe(0)
        ->and(($this->sell)('50')->drawer_id)->toBe($drawer->id);
});

it('does not tell the expected amount before the first count', function (): void {
    ($this->as)(TILL)->post('/centre/cash', ['amount' => '500']);
    ($this->sell)();
    $page = ($this->as)(TILL)->get('/centre/cash/'.($this->mine)()->id)->assertInertia(fn (AssertableInertia $p) => $p->where('drawer.counted', null)->where('drawer.difference', null)->where('drawer.may.count', true));
    expect((string) $page->getContent())->not->toContain('52000')->not->toContain('102000');
});

it('needs a reason and the yes of somebody else when it differs', function (): void {
    ($this->sell)();
    $id = ($this->mine)()->id;
    ($this->as)(TILL)->post("/centre/cash/{$id}/reason", ['reason' => 'Early'])->assertSessionHas('message.kind', 'stopped');
    ($this->count)($id, [20000 => 2, 10000 => 1])->assertSessionHas('message.title', 'R20 too little');
    ($this->as)(TILL)->post("/centre/cash/{$id}/reason", ['reason' => ' '])->assertSessionHasErrors('reason');
    ($this->as)(TILL)->post("/centre/cash/{$id}/reason", ['reason' => 'Wrong change'])->assertSessionHas('message.title', 'Sent for a yes');
    ($this->as)(TILL)->post("/centre/cash/{$id}/answer", ['yes' => true])->assertForbidden();
    ($this->count)($id, [20000 => 2, 10000 => 1, 2000 => 1])->assertSessionHas('message.kind', 'stopped');
    ($this->as)(CHIEF)->get('/centre/cash')->assertInertia(fn (AssertableInertia $p) => $p->has('waiting', 2)->where('waiting.1.difference', -2000)->where('waiting.1.mayAnswer', true));
    ($this->as)(CHIEF)->post("/centre/cash/{$id}/answer", ['yes' => false])->assertSessionHas('message.text', 'Say why it must be counted again.');
    ($this->as)(CHIEF)->post("/centre/cash/{$id}/answer", ['yes' => false, 'note' => 'Look under the tray'])->assertSessionHas('message.title', 'Sent back');
    ($this->as)(TILL)->get("/centre/cash/{$id}")->assertInertia(fn (AssertableInertia $p) => $p->where('drawer.note', 'Look under the tray')->where('drawer.state', 'counted'));
    ($this->as)(TILL)->post("/centre/cash/{$id}/reason", ['reason' => 'Wrong change, looked again']);
    ($this->as)(CHIEF)->post("/centre/cash/{$id}/answer", ['yes' => true])->assertSessionHas('message.kind', 'done');
    ($this->as)(CHIEF)->post("/centre/cash/{$id}/answer", ['yes' => true])->assertSessionHas('message.kind', 'stopped');
    $row = inDrawers($this->centre, fn () => DB::table('drawers')->where('id', $id)->first());
    expect($row->state)->toBe('agreed')->and($row->expected_cents)->toBe(52000)->and($row->reason)->not->toContain('change')
        ->and(inDrawers($this->centre, fn () => Activity::query()->where('action', 'drawer.agreed')->count()))->toBe(1);
});

it('keeps every count, and a second tap counts once', function (): void {
    ($this->sell)();
    $id = ($this->mine)()->id;
    $key = (string) Str::uuid();
    ($this->count)($id, [50 => 1], TILL, $key);
    ($this->count)($id, [50 => 1], TILL, $key);
    ($this->count)($id, [20000 => 2, 10000 => 1, 2000 => 1])->assertSessionHas('message.kind', 'done');
    expect(inDrawers($this->centre, fn () => DrawerCount::query()->where('drawer_id', $id)->oldest()->orderBy('id')->pluck('total_cents')->all()))->toBe([50, 52000]);
});

it('refuses notes that do not exist and wrong numbers', function (array $pieces): void {
    ($this->sell)();
    ($this->count)(($this->mine)()->id, $pieces)->assertSessionHasErrors();
})->with([[[30000 => 1]], [[20000 => -1]], [[20000 => '1.5']], [[20000 => 10000]]]);

it('takes cash out and adds it with a reason', function (): void {
    ($this->as)(TILL)->post('/centre/cash', ['amount' => '500']);
    $id = ($this->mine)()->id;
    $move = fn (array $change, string $who = TILL) => ($this->as)($who)->post("/centre/cash/{$id}/moves", ['key' => (string) Str::uuid(), 'amount' => '60', 'out' => true, 'reason' => 'Milk', ...$change]);
    $move(['reason' => ''])->assertSessionHasErrors('reason');
    $move(['amount' => '0'])->assertSessionHas('message.kind', 'stopped');
    $move([])->assertSessionHas('message.kind', 'done');
    $move(['amount' => '10', 'out' => false, 'reason' => 'Rest of the milk money'])->assertSessionHas('message.kind', 'done');
    $move([], CHIEF)->assertSessionHas('message.kind', 'stopped');
    ($this->count)($id, [20000 => 2, 5000 => 1])->assertSessionHas('message.title', 'The drawer is right');
    $move([])->assertSessionHas('message.kind', 'stopped');
});

it('takes undone money out of the drawer it went into, until that one is finished', function (): void {
    $paid = ($this->sell)();
    $id = ($this->mine)()->id;
    ($this->count)($id, [])->assertSessionHas('message.title', 'R520 too little');
    ($this->as)(CHIEF)->post("/centre/bills/{$paid->bill_id}/payments/{$paid->id}/undo", ['reason' => 'Never paid']);
    ($this->as)(TILL)->get("/centre/cash/{$id}")->assertInertia(fn (AssertableInertia $p) => $p->where('drawer.difference', 0));
    ($this->count)($id, [])->assertSessionHas('message.title', 'The drawer is right');

    $paid = ($this->sell)();
    $next = ($this->mine)()->id;
    expect($next)->not->toBe($id);
    ($this->count)($next, [20000 => 2, 10000 => 1, 2000 => 1]);
    ($this->as)(CHIEF)->post("/centre/bills/{$paid->bill_id}/payments/{$paid->id}/undo", ['reason' => 'Money given back']);
    expect(inDrawers($this->centre, fn () => Payment::query()->latest('number')->firstOrFail()->drawer_id))->toBe(($this->mine)('Dr Naledi Mokoena')->id);
});

it('lets nobody agree to the own drawer, unless there is nobody else', function (): void {
    $id = ($this->mine)('Dr Naledi Mokoena')->id;
    ($this->count)($id, [], CHIEF);
    ($this->as)(CHIEF)->post("/centre/cash/{$id}/reason", ['reason' => 'Test']);
    inDrawers($this->centre, function (): void {
        $second = app(Team::class)->invite(Phone::from(DEPUTY), 'Lebo Practice', ['practice-manager'], StaffMember::query()->firstOrFail());
        StaffMember::query()->whereKey($second->id)->update(['status' => 'active']);
    });
    ($this->as)(CHIEF)->post("/centre/cash/{$id}/answer", ['yes' => true])->assertSessionHas('message.text', 'Somebody else has to say yes to your own drawer.');
    inDrawers($this->centre, fn () => StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->name === 'Lebo Practice')->update(['status' => 'stopped']));
    ($this->as)(CHIEF)->post("/centre/cash/{$id}/answer", ['yes' => true])->assertSessionHas('message.kind', 'done');
});

it('shows each person only the own drawer, and finance all of them', function (): void {
    $chief = ($this->mine)('Dr Naledi Mokoena')->id;
    ($this->as)(TILL)->get("/centre/cash/{$chief}")->assertNotFound();
    ($this->count)($chief, [])->assertNotFound();
    ($this->as)(TILL)->get('/centre/cash')->assertInertia(fn (AssertableInertia $p) => $p->has('waiting', 0)->has('open', 0)->has('history', 0)->where('all', false));
    ($this->as)(CHIEF)->post('/centre/team', ['name' => 'Finance', 'phone' => '0824444444', 'roles' => ['centre-finance']]);
    ($this->as)('0824444444')->get("/centre/cash/{$chief}")->assertInertia(fn (AssertableInertia $p) => $p->where('drawer.may.count', false));
    ($this->count)($chief, [], '0824444444')->assertForbidden();
    ($this->as)('0824444444')->post('/centre/cash', ['amount' => '500'])->assertForbidden();
    $other = openCentre('Hillside', '0822222222');
    at($this, '0822222222', $other)->get("/centre/cash/{$chief}")->assertNotFound();
});

it('lets the database refuse a change of a finished drawer or a count', function (): void {
    ($this->sell)();
    $id = ($this->mine)()->id;
    ($this->count)($id, [20000 => 2, 10000 => 1, 2000 => 1]);
    expect(inDrawers($this->centre, fn () => DB::table('drawers')->where('id', $id)->update(['counted_cents' => 1])))->toBe(0);
    inDrawers($this->centre, fn () => DB::table('drawer_counts')->update(['total_cents' => 1]));
})->throws(QueryException::class, 'permission denied');
