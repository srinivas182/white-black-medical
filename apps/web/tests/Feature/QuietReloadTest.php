<?php

declare(strict_types=1);

use App\Centres\Centre;
use App\Http\Middleware\HandleInertiaRequests;
use App\Identity\Account;
use App\Identity\Phone;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\File;

const WATCHER = '0821111111';

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-01-05 12:00', new DateTimeZone('Africa/Johannesburg')));
    // Kept in a cache, as on the real servers: what is not written is gone.
    $this->folder = sys_get_temp_dir().'/bwm-sessions-'.bin2hex(random_bytes(4));
    config(['session.driver' => 'memcached', 'session.store' => 'file', 'cache.stores.file.path' => $this->folder]);
    $this->artisan('demo:centre', ['phone' => WATCHER]);
    at($this, WATCHER, Centre::query()->sole());
    $this->session([]);
    session()->put('login_web_'.sha1(SessionGuard::class), Account::forPhone(Phone::from(WATCHER))->id);
    $id = session()->getId();
    // Every request reads the session again from the store, as in real life.
    $this->loads = function (array $headers = []) use ($id) {
        app()->forgetScopedInstances();
        app('session')->forgetDrivers();
        app('auth')->forgetGuards();

        return $this->withCookie(config()->string('session.cookie'), $id)->get('/centre/queue', $headers);
    };
    $this->by = ['X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'centre/Queue', 'X-Inertia-Partial-Data' => 'waiting,rooms', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())];
});

afterEach(fn () => File::deleteDirectory($this->folder));

it('does not swallow a message that waits for the person', function (): void {
    session()->flash('message', ['kind' => 'done', 'title' => 'The queue is changed', 'text' => '']);
    session()->save();
    ($this->loads)($this->by)->assertOk();
    expect(($this->loads)()->viewData('page')['props']['message']['title'])->toBe('The queue is changed')
        ->and(($this->loads)()->viewData('page')['props']['message'])->toBeNull();
});

it('does not count as work: after half an hour without a hand the second step is asked again', function (): void {
    session()->save();

    foreach ([9, 18, 27, 36] as $minutes) {
        $this->travel(9)->minutes();
        $last = ($this->loads)($this->by);
        $minutes < 36 && $last->assertOk();
    }

    $last->assertRedirect('/second-step');
    ($this->loads)()->assertRedirect('/second-step');
});

it('counts a page that the person opens as work', function (): void {
    session()->save();

    foreach (range(1, 4) as $_) {
        $this->travel(9)->minutes();
        ($this->loads)()->assertOk();
    }
});

it('keeps the session alive while a page looks for news', function (): void {
    session()->save();
    $this->travel(20)->minutes();
    ($this->loads)($this->by)->assertOk();
    $this->travel(110)->minutes();
    // Two hours and ten minutes after the last work: the person is still signed in, and only does the second step again.
    ($this->loads)()->assertRedirect('/second-step');
    expect(session()->has('login_web_'.sha1(SessionGuard::class)))->toBeTrue();
});
