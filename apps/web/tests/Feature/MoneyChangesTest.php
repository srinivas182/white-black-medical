<?php

declare(strict_types=1);

use App\Bills\BillSettings;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Connections\CentreConnection;
use App\Identity\Phone;
use App\Messages\CentreMessage;
use App\Safety\MoneyChange;
use App\Tenancy\CentreContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;

const FIRST = '0821111111';
const SECOND = '0825555555';

function inSafe(Centre $centre, Closure $work): mixed
{
    app()->forgetScopedInstances();

    return app(CentreContext::class)->run($centre->id, $work);
}

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->artisan('demo:centre', ['phone' => FIRST, '--online' => true]);
    $this->centre = Centre::query()->sole();
    $this->manager = function (): void {
        inSafe($this->centre, function (): void {
            $new = app(Team::class)->invite(Phone::from(SECOND), 'Lebo Practice', ['practice-manager'], StaffMember::query()->get()->firstOrFail(fn (StaffMember $m): bool => $m->isOwner()));
            StaffMember::query()->whereKey($new->id)->update(['status' => 'active']);
        });
    };
    $this->keys = fn (string $word) => at($this, FIRST, $this->centre)->from('/x')->put('/centre/settings/connections/online', ['service' => 'test', 'keys' => ['word' => $word]]);
    $this->bank = fn (string $bank) => at($this, FIRST, $this->centre)->from('/x')->put('/centre/bills/settings', ['address' => 'Long Street', 'bank' => $bank, 'percent' => '0']);
    $this->now = fn (): array => inSafe($this->centre, fn (): array => [CentreConnection::query()->where('kind', 'online')->sole()->keys['word'], BillSettings::current()->bank_details]);
    $this->change = fn (): MoneyChange => inSafe($this->centre, fn (): MoneyChange => MoneyChange::query()->latest('id')->firstOrFail());
    $this->tick = function (): void {
        app()->forgetScopedInstances();
        $this->artisan('money:changes')->assertSuccessful();
    };
});

it('needs a second person and a day before the money goes elsewhere', function (): void {
    ($this->manager)();
    ($this->keys)('thief')->assertSessionHas('message.title', 'The change is on its way');
    expect(($this->now)()[0])->toBe('yes');
    $id = ($this->change)()->id;
    // Everybody who can stop it hears of it.
    expect(inSafe($this->centre, fn () => CentreMessage::query()->where('template', 'money_change')->count()))->toBe(2);
    at($this, FIRST, $this->centre)->from('/x')->post("/centre/money-changes/{$id}/yes")->assertSessionHas('message.text', 'Somebody else has to say yes to your change.');
    $this->travel(5)->days();
    ($this->tick)();
    expect(($this->now)()[0])->toBe('yes');

    at($this, SECOND, $this->centre)->get('/centre/bills')->assertInertia(fn (AssertableInertia $p) => $p->where('changes.0.mayAgree', true)->where('changes.0.new', 'Test service'));
    at($this, SECOND, $this->centre)->post("/centre/money-changes/{$id}/yes")->assertSessionHas('message.kind', 'done');
    ($this->tick)();
    $this->travel(23)->hours();
    ($this->tick)();
    expect(($this->now)()[0])->toBe('yes');
    $this->travel(2)->hours();
    ($this->tick)();
    expect(($this->now)()[0])->toBe('thief')->and(($this->change)()->state)->toBe('done');
    at($this, SECOND, $this->centre)->from('/x')->post("/centre/money-changes/{$id}/stop")->assertSessionHas('message.kind', 'stopped');
});

it('can be stopped until the last moment, and keeps no copy of the new keys', function (): void {
    ($this->manager)();
    ($this->keys)('thief');
    $id = ($this->change)()->id;
    ($this->keys)('other')->assertSessionHas('message.text', 'A change is on its way already. Stop that one first.');
    at($this, SECOND, $this->centre)->post("/centre/money-changes/{$id}/yes");
    at($this, SECOND, $this->centre)->post("/centre/money-changes/{$id}/stop")->assertSessionHas('message.kind', 'done');
    $this->travel(5)->days();
    ($this->tick)();
    expect(($this->now)()[0])->toBe('yes')->and(inSafe($this->centre, fn () => MoneyChange::query()->sole()->new))->toBe([]);
});

it('waits three days when nobody else can say yes', function (): void {
    ($this->bank)('Old Bank 1')->assertSessionHas('message.title', 'Saved');
    ($this->bank)('New Bank 2')->assertSessionHas('message.text', 'It starts in 72 hours, because nobody else can say yes. The old account goes on until then.');
    expect(($this->now)()[1])->toBe('Old Bank 1');
    $this->travel(71)->hours();
    ($this->tick)();
    expect(($this->now)()[1])->toBe('Old Bank 1');
    $this->travel(2)->hours();
    ($this->tick)();
    expect(($this->now)()[1])->toBe('New Bank 2');
});

it('does not let anybody slip past by emptying the account first', function (): void {
    ($this->bank)('Old Bank 1');
    ($this->bank)('')->assertSessionHas('message.title', 'The change is on its way');
    $this->travel(73)->hours();
    ($this->tick)();
    expect(($this->now)()[1])->toBeNull();
    ($this->bank)('Thief Bank')->assertSessionHas('message.title', 'The change is on its way');
    expect(($this->now)()[1])->toBeNull();
});

it('refuses new keys that do not work, and changes nothing', function (): void {
    ($this->keys)('wrong')->assertSessionHas('message.text', 'The service does not accept the keys. Check them. Nothing was changed.');
    expect(($this->now)()[0])->toBe('yes')->and(inSafe($this->centre, fn () => MoneyChange::query()->count()))->toBe(0);
});

it('locks the new account, shows no secret, and lets nobody delete the trace', function (): void {
    ($this->manager)();
    ($this->keys)('my-secret-key');
    $page = at($this, SECOND, $this->centre)->get('/centre/bills');
    expect((string) $page->getContent())->not->toContain('my-secret-key')->and(json_encode(inSafe($this->centre, fn () => DB::table('money_changes')->get())))->not->toContain('my-secret-key');
    at($this, FIRST, $this->centre)->post('/centre/team', ['name' => 'Desk', 'phone' => '0824444444', 'roles' => ['receptionist']]);
    at($this, '0824444444', $this->centre)->get('/centre/bills')->assertInertia(fn (AssertableInertia $p) => $p->has('changes', 0));
    at($this, '0824444444', $this->centre)->post('/centre/money-changes/'.($this->change)()->id.'/stop')->assertForbidden();
    $other = openCentre('Hillside', '0822222222');
    at($this, '0822222222', $other)->post('/centre/money-changes/'.($this->change)()->id.'/yes')->assertNotFound();
    inSafe($this->centre, fn () => DB::table('money_changes')->delete());
})->throws(QueryException::class, 'permission denied');
