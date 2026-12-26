<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\Vite;

/**
 * The page /desk and its helper that keeps it on the computer. Both are the same for everybody and hold no data:
 * what belongs to a centre lies locked in the browser.
 */
final class DeskPageController extends Controller
{
    private const array PARTS = ['resources/css/app.css', 'resources/js/desk.tsx'];

    public function page(): Response
    {
        // The mark tells the helper that this is really our page, and not the sign-in page of a hotel network.
        return response()->view('desk')->header('X-Desk', '1')->header('Cache-Control', 'no-cache');
    }

    /** Written anew with each build, so the browser sees that there is a new one. */
    public function helper(): Response
    {
        $files = [];

        if (! Vite::isRunningHot()) {
            $all = json_decode((string) file_get_contents(public_path('build/manifest.json')), true, flags: JSON_THROW_ON_ERROR);
            $files = array_values(array_unique(array_merge(...array_map(fn (string $part): array => $this->filesOf($all, $part), self::PARTS))));
        }

        $list = json_encode(['/favicon.svg', ...array_map(fn (string $f): string => "/build/{$f}", $files)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $code = (string) file_get_contents(resource_path('js/desk/helper.js'));

        return response(str_replace(['__FILES__', '__VERSION__'], [$list, substr(hash('sha256', $list.$code), 0, 16)], $code), 200, ['Content-Type' => 'text/javascript; charset=utf-8', 'Cache-Control' => 'no-cache']);
    }

    /**
     * @param  array<string, array{file: string, css?: list<string>, assets?: list<string>, imports?: list<string>}>  $all
     * @return list<string>
     */
    private function filesOf(array $all, string $name): array
    {
        $part = $all[$name];
        // Pictures of letters: only the newest kind. Every browser that can do the rest of this can read it.
        $assets = array_values(array_filter($part['assets'] ?? [], fn (string $f): bool => str_ends_with($f, '.woff2')));
        $files = [$part['file'], ...($part['css'] ?? []), ...$assets];

        foreach ($part['imports'] ?? [] as $next) {
            $files = [...$files, ...$this->filesOf($all, $next)];
        }

        return $files;
    }
}
