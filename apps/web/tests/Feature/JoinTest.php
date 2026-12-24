<?php

declare(strict_types=1);

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Joining\JoinRequest;
use App\Tenancy\CentreContext;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

const HQ = '0820000001';

function asks(array $change = []): array
{
    return [...['package' => 'solo-gp', 'centre_name' => 'Khanya Family Practice', 'town' => 'Soweto', 'practice_number' => '014 1234', 'contact_name' => 'Dr Khanya Mbeki', 'phone' => '082 555 5555'], ...$change];
}

function asked(): JoinRequest
{
    test()->post('/join', asks())->assertRedirect('/join');

    return JoinRequest::query()->latest()->firstOrFail();
}

it('lets anybody ask to join, and locks the name and phone', function (): void {
    $this->get('/join')->assertInertia(fn (AssertableInertia $p) => $p->component('Join')->has('packages', 4)->where('sent', false));
    asked();
    $row = DB::table('join_requests')->sole();
    expect($row->practice_number)->toBe('0141234')->and(json_encode($row))->not->toContain('Mbeki')->not->toContain('825555555');
});

it('says what is wrong in words', function (array $change, string $field): void {
    $this->post('/join', asks($change))->assertSessionHasErrors($field);
    expect(JoinRequest::query()->count())->toBe(0);
})->with([[['practice_number' => '12'], 'practice_number'], [['centre_name' => ''], 'centre_name'], [['phone' => '12'], 'phone'], [['package' => 'gold'], 'package']]);

it('keeps one open request per phone number, and gives the same answer', function (): void {
    asked();
    $this->post('/join', asks(['centre_name' => 'Another']))->assertRedirect('/join')->assertSessionHas('join_sent', true);
    expect(JoinRequest::query()->count())->toBe(1);
});

it('goes from request to an open centre only after all checks', function (): void {
    $join = asked();
    hqMember();
    at($this, HQ)->get('/hq/requests')->assertInertia(fn (AssertableInertia $p) => $p->has('requests', 1)->where('numbers.new', 1)->where('openRequests', 1));
    at($this, HQ)->post("/hq/requests/{$join->id}/approve", ['name' => 'Khanya Family Practice'])->assertSessionHas('message.kind', 'stopped');
    at($this, HQ)->put("/hq/requests/{$join->id}/checks", ['checks' => ['practice', 'person']]);
    at($this, HQ)->post("/hq/requests/{$join->id}/approve", ['name' => 'Khanya Family Practice'])->assertSessionHas('message.kind', 'stopped');
    at($this, HQ)->put("/hq/requests/{$join->id}/checks", ['checks' => ['practice', 'person', 'agreement']]);
    at($this, HQ)->post("/hq/requests/{$join->id}/approve", ['name' => 'Khanya Family Practice'])->assertSessionHas('message.kind', 'done');
    at($this, HQ)->post("/hq/requests/{$join->id}/approve", ['name' => 'Twice'])->assertSessionHas('message.kind', 'stopped');

    $centre = Centre::query()->sole();
    at($this, HQ)->get("/hq/requests/{$join->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('request.stage', 'approved')->has('request.log', 4)->where('request.phone', '+27825555555'));
    at($this, '0825555555')->post("/start/centres/{$centre->id}")->assertRedirect('/centre');
    $this->get('/centre')->assertInertia(fn (AssertableInertia $p) => $p->where('me.name', 'Dr Khanya Mbeki')->where('hasAddress', false));
});

it('gives a no with a reason, which the person reads after sign-in and may ask again', function (): void {
    $join = asked();
    hqMember();
    at($this, HQ)->post("/hq/requests/{$join->id}/refuse", ['reason' => ''])->assertSessionHasErrors('reason');
    at($this, HQ)->post("/hq/requests/{$join->id}/refuse", ['reason' => 'The practice number is not in the register.'])->assertSessionHas('message.kind', 'done');
    at($this, '0825555555')->get('/start')->assertInertia(fn (AssertableInertia $p) => $p->where('requests.0.stage', 'refused')->where('requests.0.reason', 'The practice number is not in the register.'));
    at($this, '0826666666')->get('/start')->assertRedirect('/me');
    $this->post('/join', asks());
    expect(JoinRequest::query()->count())->toBe(2)->and(Centre::query()->count())->toBe(0);
});

it('lets each HQ role do only its part', function (string $role, int $see, int $decide): void {
    $join = asked();
    hqMember($role);
    at($this, HQ)->get('/hq/requests')->assertStatus($see);
    at($this, HQ)->put("/hq/requests/{$join->id}/checks", ['checks' => ['practice']])->assertStatus($see === 200 ? 302 : 403);
    at($this, HQ)->post("/hq/requests/{$join->id}/refuse", ['reason' => 'No'])->assertStatus($decide);
    expect(JoinRequest::query()->sole()->stage)->toBe($decide === 302 ? 'refused' : ($see === 200 ? 'checking' : 'new'));
})->with([['hq-super-admin', 200, 302], ['hq-onboarding-and-training', 200, 302], ['hq-sales', 200, 403], ['hq-finance', 403, 403]]);

it('ends an invitation after seven days, and a new one works again', function (): void {
    $centre = openCentre('Sunrise', '0821111111');
    at($this, '0821111111')->post("/start/centres/{$centre->id}")->assertRedirect('/centre');
    $this->get('/centre');
    at($this, '0821111111', $centre)->post('/centre/team', ['name' => 'Thandi Radebe', 'phone' => '0833333333', 'roles' => ['nurse']]);

    $this->travel(8)->days();
    at($this, '0833333333')->get('/start')->assertInertia(fn (AssertableInertia $p) => $p->has('centres', 0)->where('ended', ['Sunrise']));
    at($this, '0833333333')->post("/start/centres/{$centre->id}")->assertNotFound();
    at($this, '0833333333', $centre)->get('/centre')->assertRedirect('/start');

    $id = null;
    at($this, '0821111111', $centre)->get('/centre/team')->assertInertia(function (AssertableInertia $p) use (&$id): void {
        $late = collect($p->toArray()['props']['members'])->firstWhere('name', 'Thandi Radebe');
        expect($late['status'])->toBe('ended');
        $id = $late['id'];
    });
    at($this, '0821111111', $centre)->post("/centre/team/{$id}/invite-again")->assertSessionHas('message.kind', 'done');
    at($this, '0833333333')->post("/start/centres/{$centre->id}")->assertRedirect('/centre');
    $this->get('/centre')->assertOk();
    at($this, '0821111111', $centre)->post("/centre/team/{$id}/invite-again")->assertSessionHas('message.kind', 'stopped');

    // Somebody who has come in stays in.
    $this->travel(30)->days();
    at($this, '0833333333', $centre)->get('/centre')->assertOk();
});

it('lets HQ invite a late owner again, but never after somebody has come in', function (): void {
    $centre = openCentre('Sunrise', '0821111111');
    $this->travel(8)->days();
    at($this, HQ)->get('/hq')->assertInertia(fn (AssertableInertia $p) => $p->where('centres.0.state', 'ended'));
    at($this, HQ)->post("/hq/centres/{$centre->id}/invite-again")->assertSessionHas('message.kind', 'done');
    at($this, HQ)->get('/hq')->assertInertia(fn (AssertableInertia $p) => $p->where('centres.0.state', 'invited'));
    at($this, '0821111111')->post("/start/centres/{$centre->id}");
    $this->get('/centre')->assertOk();
    at($this, HQ)->get('/hq')->assertInertia(fn (AssertableInertia $p) => $p->where('centres.0.state', 'working'));
    at($this, HQ)->post("/hq/centres/{$centre->id}/invite-again")->assertNotFound();
});

it('counts an invitation without a day from the day the person was added', function (): void {
    $centre = openCentre('Sunrise', '0821111111');
    app()->forgetScopedInstances();
    app(CentreContext::class)->run($centre->id, function (): void {
        $m = StaffMember::query()->sole();
        $m->forceFill(['invited_at' => null, 'created_at' => now()->subDays(9)])->save();
        expect($m->mayEnter())->toBeFalse();
    });
});
