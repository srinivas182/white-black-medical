<?php

declare(strict_types=1);

use App\Access\RoleBook;
use App\Agents\Agent;
use App\Demo\DemoPeople;
use App\Identity\Phone;
use App\Updates\Update;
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

it('adds who is missing after a new program, once, and only where people live already', function (): void {
    config(['platform.demo' => true, 'platform.test_code' => '482915', 'platform.robot_code' => '739164', 'platform.version' => 'one']);
    $this->artisan('demo:people', ['--keep' => true])->assertSuccessful();
    expect(Agent::query()->count())->toBe(0);
    $this->artisan('demo:partner', ['phone' => DemoPeople::book()['team'].'83'])->assertSuccessful();
    Update::query()->where('key', 'agents')->delete();
    $this->artisan('demo:people', ['--keep' => true])->assertSuccessful();
    $n = Agent::query()->count();
    expect($n)->toBeGreaterThan(0)->and(Update::query()->where('key', 'agents')->value('state'))->toBe('done');
    Update::query()->where('key', 'agents')->delete();
    $this->artisan('demo:people', ['--keep' => true])->assertSuccessful();
    expect(Update::query()->where('key', 'agents')->exists())->toBeFalse();
    config(['platform.version' => 'two']);
    $this->artisan('demo:people', ['--keep' => true])->assertSuccessful();
    expect(Update::query()->where('key', 'agents')->value('state'))->toBe('done')->and(Agent::query()->count())->toBe($n);
});

it('never runs on the live system', function (): void {
    config(['platform.demo' => false]);
    $this->artisan('demo:people')->assertFailed();
});
