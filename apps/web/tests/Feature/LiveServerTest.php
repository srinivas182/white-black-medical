<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Process;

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
