<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Process;
use Inertia\DevTools\DevTools;

/** A live server keeps settings and addresses in one file each. Found with ten cells in sprint 30: two addresses with one name, and it could not be written. */
it('can write its settings and addresses for a live server', function (string $command, string $key): void {
    $file = sys_get_temp_dir().'/live-'.str()->uuid().'.php';

    try {
        $done = Process::path(base_path())->env([$key => $file])->timeout(60)->run([PHP_BINARY, 'artisan', $command, '--no-ansi']);
        expect($done->output().$done->errorOutput())->toContain('cached successfully')->and($done->successful())->toBeTrue()->and(filesize($file))->toBeGreaterThan(50);
    } finally {
        @unlink($file);
    }
})->with([['route:cache', 'APP_ROUTES_CACHE'], ['config:cache', 'APP_CONFIG_CACHE'], ['event:cache', 'APP_EVENTS_CACHE']]);

it('gives every name to one address only', function (): void {
    $names = [];

    foreach (app('router')->getRoutes()->getRoutes() as $route) {
        $name = (string) $route->getName();
        $name === '' || str_ends_with($name, '.') || $names[$name][] = $route->uri();
    }

    expect(array_filter($names, fn (array $of): bool => count($of) > 1))->toBe([]);
});

it('writes no opened page into a file, on no system', function (): void {
    app()->detectEnvironment(fn (): string => 'local');

    try {
        expect(DevTools::enabled())->toBeFalse()->and(DevTools::enabledForRequest(request()))->toBeFalse();
    } finally {
        app()->detectEnvironment(fn (): string => 'testing');
    }
});

it('reads each file of rules once for a page, and not each time somebody asks', function (): void {
    $code = (string) file_get_contents(app_path('Providers/AppServiceProvider.php'));
    // "bind" makes a new one each time. With a file behind it this took a third of the time of every page.
    expect(array_values(array_filter(explode("\n", $code), fn (string $l): bool => str_contains($l, '->bind(') && str_contains($l, 'packages/domain'))))->toBe([]);
});
