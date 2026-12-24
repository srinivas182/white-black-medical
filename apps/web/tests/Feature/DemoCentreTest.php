<?php

declare(strict_types=1);

use App\Centres\Centre;
use Inertia\Testing\AssertableInertia;

it('makes a filled centre on a test system only', function (): void {
    $this->artisan('demo:centre', ['phone' => '0821111111'])->assertSuccessful();
    at($this, '0821111111', Centre::query()->sole())->get('/centre/prices')->assertInertia(fn (AssertableInertia $p) => $p->has('services', 9)->where('services.2.prices.cash.now', 52000)->has('people', 3));

    config(['platform.demo' => false]);
    $this->artisan('demo:centre', ['phone' => '0822222222'])->assertFailed();
});
