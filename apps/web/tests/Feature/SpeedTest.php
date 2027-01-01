<?php

declare(strict_types=1);

use App\Bills\Bill;
use App\Centres\Centre;
use App\Diary\Visit;
use App\Lab\LabBag;
use App\Lab\LabSample;
use App\Patients\Patient;
use App\Tenancy\CentreContext;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;

const FAST_OWNER = '0821291001';

/** A page that asks for each line again gets slow with a big centre. The number of questions shows it, long before a clock does. */
it('opens every page of a full centre with few questions to the database, and within a second', function (): void {
    config(['platform.demo' => true]);
    // A database at work is swept by itself. Here the tests before leave thousands of rows that nobody kept, all in a few seconds.
    DB::connection('pgsql_owner')->statement('vacuum analyze');
    $this->artisan('demo:centre', ['phone' => FAST_OWNER, 'name' => 'Fast', '--finance' => '', '--desk' => '', '--tests' => ''])->assertSuccessful();
    app()->forgetScopedInstances();
    $centre = Centre::query()->where('name', 'Fast')->sole();
    $ids = app(CentreContext::class)->run($centre->id, fn (): array => ['{patient}' => Patient::query()->oldest()->firstOrFail()->id, '{visit}' => Visit::query()->where('state', 'booked')->firstOrFail()->id, '{bill}' => Bill::query()->firstOrFail()->id, '{sample}' => LabSample::query()->firstOrFail()->id, '{bag}' => LabBag::query()->firstOrFail()->id]);
    // An empty test database has no statistics. Now and then PostgreSQL then takes these tables for tiny and reads all of them for each bill,
    // which a working system never does. With this it uses the indexes, as with real numbers. A missing index still shows.
    // Slow here all the same, in bills and income? Then the rows were counted while the tables were empty. Checks run without that, see checks.yml.
    DB::statement('set enable_seqscan = off');
    $slow = [];
    $seen = 0;

    foreach (app('router')->getRoutes()->getRoutes() as $route) {
        /** @var Route $route */
        $path = strtr($route->uri(), $ids);

        if (! in_array('GET', $route->methods(), true) || preg_match('~^centre(/|$)~', $path) !== 1 || str_contains($path, '{')) {
            continue;
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $from = microtime(true);
        $answer = at($this, FAST_OWNER, $centre)->get("/{$path}");
        $took = microtime(true) - $from;
        $asked = count(DB::getQueryLog());

        // Closed here, or asks for something in the address.
        if ($answer->getStatusCode() !== 200) {
            continue;
        }

        $seen++;

        // A shared computer has a hiccup now and then. A page that is slow is slow the second time too.
        if ($took > 1) {
            $from = microtime(true);
            at($this, FAST_OWNER, $centre)->get("/{$path}");
            $took = microtime(true) - $from;
        }

        ($asked > 110 || $took > 1) && $slow[] = "{$path}: {$asked} questions, ".round($took, 2).' s';
    }

    expect($slow)->toBe([])->and($seen)->toBeGreaterThan(40);
});

it('sends little before the first page can be seen', function (): void {
    /** @var array<string, array{file: string, imports?: list<string>, css?: list<string>}> $all */
    $all = json_decode((string) file_get_contents(public_path('build/manifest.json')), true, flags: JSON_THROW_ON_ERROR);
    $files = function (string $name) use (&$files, $all): array {
        $found = [$all[$name]['file'], ...($all[$name]['css'] ?? [])];

        foreach ($all[$name]['imports'] ?? [] as $next) {
            $found = [...$found, ...$files($next)];
        }

        return $found;
    };
    $weight = fn (string ...$names): int => (int) (array_sum(array_map(fn (string $f): int => strlen((string) gzencode((string) file_get_contents(public_path("build/{$f}")), 6)), array_unique(array_merge(...array_map($files, $names))))) / 1024);

    // As the browser gets it, packed: the program, one busy page, and the desk without internet.
    expect($weight('resources/js/app.tsx', 'resources/css/app.css'))->toBeLessThan(160)
        ->and($weight('resources/js/app.tsx', 'resources/css/app.css', 'resources/js/pages/centre/Queue.tsx'))->toBeLessThan(230)
        ->and($weight('resources/js/desk.tsx', 'resources/css/app.css'))->toBeLessThan(160);
});
