<?php

declare(strict_types=1);

use App\Demo\DemoScreen;
use Inertia\Testing\AssertableInertia;

it('opens every clickable screen', function (DemoScreen $screen): void {
    $this->get("/demo/{$screen->value}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component($screen->page()));
})->with(DemoScreen::cases());

it('shows a visitor the website, and sends everybody else to the sign-in page', function (): void {
    $this->get('/')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('Website')->where('inside', false));
    $this->get('/start')->assertRedirect('/sign-in');
    $this->get('/demo')->assertOk();
});

it('answers not found for a screen that does not exist', function (): void {
    $this->get('/demo/unknown')->assertNotFound();
});

it('hides every clickable screen when the demo is off', function (): void {
    config(['platform.demo' => false]);

    $this->get('/demo')->assertNotFound();
    $this->get('/demo/doctor')->assertNotFound();
});

it('keeps the demo off by default', function (): void {
    $before = getenv('PLATFORM_DEMO');
    unset($_ENV['PLATFORM_DEMO'], $_SERVER['PLATFORM_DEMO']);
    putenv('PLATFORM_DEMO');

    expect((require config_path('platform.php'))['demo'])->toBeFalse();

    putenv("PLATFORM_DEMO={$before}");
    $_ENV['PLATFORM_DEMO'] = $_SERVER['PLATFORM_DEMO'] = $before;
});

it('sends the security headers', function (): void {
    $policy = $this->get('/demo')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->headers->get('Content-Security-Policy');

    expect($policy)->toContain("default-src 'self'")->not->toContain('unsafe');
});
