<?php

declare(strict_types=1);

use App\Activity\Activity;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Identity\Account;
use App\Identity\Phone;
use App\Security\CentreKeys;
use App\Tenancy\CentreContext;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

const SUN = '0821111111';
const HILL = '0822222222';

beforeEach(function (): void {
    $this->sun = openCentre('Sunrise', SUN);
    $this->hill = openCentre('Hillside', HILL);
});

function memberId(Centre $centre, string $phone): string
{
    app()->forgetScopedInstances();

    return app(CentreContext::class)->run($centre->id, fn () => StaffMember::query()->where('account_id', Account::forPhone(Phone::from($phone))->id)->firstOrFail()->id);
}

it('shows each owner only their own centre, team and activity', function (): void {
    at($this, SUN, $this->sun)->get('/centre/team')->assertInertia(fn (AssertableInertia $p) => $p
        ->where('centre.name', 'Sunrise')->has('members', 1)->where('members.0.name', 'Owner of Sunrise'));
    at($this, HILL, $this->hill)->get('/centre/team')->assertInertia(fn (AssertableInertia $p) => $p
        ->where('centre.name', 'Hillside')->has('members', 1)->where('members.0.name', 'Owner of Hillside'));
});

it('does not open another centre, by address or by a changed session', function (): void {
    at($this, SUN)->post("/start/centres/{$this->hill->id}")->assertNotFound();
    at($this, SUN, $this->hill)->get('/centre')->assertRedirect('/start');
});

it('cannot change a person of another centre by their ID', function (): void {
    $stranger = memberId($this->hill, HILL);

    at($this, SUN, $this->sun)->put("/centre/team/{$stranger}", ['roles' => ['nurse']])->assertNotFound();
    at($this, SUN, $this->sun)->post("/centre/team/{$stranger}/stop")->assertNotFound();
    expect(workplaces(HILL))->toBe(1);
});

it('locks names with the key of the centre', function (): void {
    app()->forgetScopedInstances();
    $locked = app(CentreContext::class)->run($this->sun->id, fn () => DB::table('staff_members')->value('name'));

    expect($locked)->not->toContain('Owner')
        ->and(app(CentreKeys::class)->for($this->sun->id)->decryptString($locked))->toBe('"Owner of Sunrise"')
        ->and(fn () => app(CentreKeys::class)->for($this->hill->id)->decryptString($locked))->toThrow(DecryptException::class);
});

it('invites a nurse, who can work here and nowhere else', function (): void {
    at($this, SUN, $this->sun)->post('/centre/team', ['name' => 'Thandi Radebe', 'phone' => '083 333 3333', 'roles' => ['nurse']])->assertSessionHas('message.kind', 'done');

    at($this, '0833333333')->post("/start/centres/{$this->sun->id}")->assertRedirect('/centre');
    $this->get('/centre')->assertInertia(fn (AssertableInertia $p) => $p->where('me.name', 'Thandi Radebe')->where('me.roles', ['Nurse'])->where('can.team', false)->where('week', null));
    $this->get('/centre/team')->assertForbidden();
    $this->get('/centre/activity')->assertForbidden();
    $this->post('/centre/team', ['name' => 'X', 'phone' => '0844444444', 'roles' => ['nurse']])->assertForbidden();
});

it('lets one person work in two centres with different roles', function (): void {
    at($this, SUN, $this->sun)->post('/centre/team', ['name' => 'Dr A', 'phone' => '0833333333', 'roles' => ['nurse']]);
    at($this, HILL, $this->hill)->post('/centre/team', ['name' => 'Dr A', 'phone' => '0833333333', 'roles' => ['receptionist']]);

    at($this, '0833333333', $this->sun)->get('/centre')->assertInertia(fn (AssertableInertia $p) => $p->where('me.roles', ['Nurse']));
    at($this, '0833333333', $this->hill)->get('/centre')->assertInertia(fn (AssertableInertia $p) => $p->where('me.roles', ['Receptionist']));
});

it('ends access at the next click', function (): void {
    at($this, SUN, $this->sun)->post('/centre/team', ['name' => 'Thandi', 'phone' => '0833333333', 'roles' => ['nurse']]);
    at($this, '0833333333', $this->sun)->get('/centre')->assertOk();

    at($this, SUN, $this->sun)->post('/centre/team/'.memberId($this->sun, '0833333333').'/stop')->assertSessionHas('message.kind', 'done');
    at($this, '0833333333', $this->sun)->get('/centre')->assertRedirect('/start');
});

it('protects the owner', function (): void {
    at($this, SUN, $this->sun)->post('/centre/team', ['name' => 'Manager', 'phone' => '0833333333', 'roles' => ['practice-manager']]);
    $owner = memberId($this->sun, SUN);

    at($this, '0833333333', $this->sun)->post("/centre/team/{$owner}/stop")->assertSessionHas('message.kind', 'stopped');
    at($this, '0833333333', $this->sun)->post('/centre/team', ['name' => 'Friend', 'phone' => '0844444444', 'roles' => ['centre-owner']])->assertSessionHas('message.kind', 'stopped');
    at($this, SUN, $this->sun)->put("/centre/team/{$owner}", ['roles' => ['nurse']])->assertSessionHas('message.text', 'You cannot change your own access. Ask another owner or manager.');
    expect(workplaces('0844444444'))->toBe(0);
});

it('gives only roles of the package', function (): void {
    at($this, SUN, $this->sun)->post('/centre/team', ['name' => 'X', 'phone' => '0833333333', 'roles' => ['ward-nurse']])->assertSessionHas('message.kind', 'stopped');
    at($this, SUN, $this->sun)->post('/centre/team', ['name' => 'X', 'phone' => '0833333333', 'roles' => ['hq-super-admin']])->assertSessionHas('message.kind', 'stopped');
});

it('undoes everything when a step fails halfway', function (): void {
    $twice = ['name' => 'Thandi', 'phone' => '0833333333', 'roles' => ['nurse']];
    at($this, SUN, $this->sun)->post('/centre/team', $twice);
    at($this, SUN, $this->sun)->post('/centre/team', $twice)->assertSessionHas('message.kind', 'stopped');

    at($this, SUN, $this->sun)->get('/centre/activity')->assertInertia(fn (AssertableInertia $p) => $p->has('lines', 2)->where('lines.0.action', 'team.invited'));
});

it('writes a log that nobody can change or delete', function (string $statement): void {
    app()->forgetScopedInstances();
    app(CentreContext::class)->run($this->sun->id, fn () => DB::statement($statement));
})->with(['update activities set action = \'x\'', 'delete from activities', 'truncate activities', 'delete from hq_activities'])->throws(QueryException::class, 'permission denied');

it('keeps the log apart too', function (): void {
    app()->forgetScopedInstances();
    expect(app(CentreContext::class)->run($this->sun->id, fn () => Activity::query()->count()))->toBe(1);
});
