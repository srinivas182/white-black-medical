<?php

declare(strict_types=1);

use App\Centres\Centre;
use Inertia\Testing\AssertableInertia;

$new = ['name' => 'Khanya Family Practice', 'package' => 'solo-gp', 'owner_name' => 'Dr Khanya', 'owner_phone' => '0825555555'];

it('opens a centre, and its owner can walk in', function () use ($new): void {
    hqMember();
    at($this, '0820000001')->post('/hq/centres', $new)->assertSessionHas('message.kind', 'done');
    $centre = Centre::query()->sole();

    expect($centre->cell)->toBe('za-1');
    at($this, '0820000001')->get('/hq')->assertInertia(fn (AssertableInertia $p) => $p->component('hq/Centres')->has('centres', 1)->where('cell.used', 1));
    at($this, '0825555555')->post("/start/centres/{$centre->id}")->assertRedirect('/centre');
    $this->get('/centre')->assertInertia(fn (AssertableInertia $p) => $p->where('me.roles', ['Centre owner']));
});

it('gives HQ no way into a centre', function (): void {
    $centre = openCentre('Sunrise', '0821111111');
    at($this, '0820000001')->post("/start/centres/{$centre->id}")->assertNotFound();
    at($this, '0820000001', $centre)->get('/centre/team')->assertRedirect('/start');
});

it('hides HQ from everyone else, owners too', function () use ($new): void {
    openCentre('Sunrise', '0821111111');
    at($this, '0821111111')->get('/hq')->assertNotFound();
    at($this, '0821111111')->post('/hq/centres', $new)->assertNotFound();
});

it('lets only the right HQ roles open a centre', function () use ($new): void {
    hqMember('hq-data-analyst');
    at($this, '0820000001')->get('/hq')->assertInertia(fn (AssertableInertia $p) => $p->where('mayOpen', false));
    at($this, '0820000001')->post('/hq/centres', $new)->assertForbidden();
});

it('explains a double name', function () use ($new): void {
    openCentre($new['name'], '0821111111');
    at($this, '0820000001')->post('/hq/centres', $new)->assertSessionHasErrors('name');
});

it('adds the first HQ person on the server only', function (): void {
    $this->artisan('hq:add', ['phone' => '0829999999', 'name' => 'Srini'])->assertSuccessful();
    $this->artisan('hq:add', ['phone' => '0829999999', 'name' => 'Srini', 'role' => 'nurse'])->assertFailed();
    at($this, '0829999999')->get('/hq')->assertOk();
});
