<?php

declare(strict_types=1);

use App\Access\RoleBook;
use App\Demo\DemoPeople;
use App\Identity\Phone;
use Inertia\Testing\AssertableInertia;

it('has one person for each role, or says why not', function (): void {
    $book = DemoPeople::book();
    $roles = [...array_column($book['people'], 'role'), ...array_column($book['nobody'], 'role')];
    expect(array_diff(app(RoleBook::class)->keys(), $roles))->toBe([])->and(array_unique(array_column($book['people'], 'end')))->toHaveCount(count($book['people']));
    array_map(fn (array $p): Phone => Phone::from($book['team'].$p['end']), $book['people']);
});

it('makes them all, for the team and for the tests, and a second time changes nothing', function (): void {
    config(['platform.demo' => true, 'platform.test_code' => '482915', 'platform.robot_code' => '739164']);
    $this->get('/sign-in')->assertInertia(fn (AssertableInertia $p) => $p->where('people', null));
    $this->artisan('demo:people')->assertSuccessful();
    $this->artisan('demo:people', ['--robot' => true])->assertSuccessful();
    expect(app(DemoPeople::class)->fill(false))->toBe([]);
    $this->get('/sign-in')->assertDontSee('08255590')->assertInertia(fn (AssertableInertia $p) => $p->has('people', 7)->where('people.0.people.0.phone', '0825550001'));

    $book = DemoPeople::book();

    // A driver works only in the delivery app.
    foreach ($book['people'] as $p) {
        $this->post('/sign-in', ['phone' => $book['team'].$p['end']]);
        $this->post('/sign-in/code', ['code' => '482915'])->assertRedirect('/start');
        $in = $this->get('/start');
        expect([$p['end'], $in->status()])->toBe([$p['end'], $p['place'] === 'patients' || $p['role'] === 'driver' ? 302 : 200]);
        $this->post('/sign-out');
        $this->app['auth']->forgetGuards();
    }
});

it('never runs on the live system', function (): void {
    config(['platform.demo' => false]);
    $this->artisan('demo:people')->assertFailed();
});
