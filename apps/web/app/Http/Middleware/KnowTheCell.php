<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Watch\Cell;
use App\Watch\CellTalk;
use Closure;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/** Only a cell from our own list, with the secret that both sides know, and only within two minutes. */
final class KnowTheCell
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        [$name, $time, $sign] = array_map(fn (string $h): string => (string) $request->headers->get($h, ''), ['X-Cell', 'X-Time', 'X-Sign']);
        $cell = preg_match('/^[a-z0-9-]{2,30}$/', $name) === 1 ? Cell::query()->find($name) : null;
        $fresh = ctype_digit($time) && strlen($time) < 12 && abs((int) $time - now()->getTimestamp()) <= CellTalk::CLOCKS;
        // The same answer for each reason: who tries learns nothing.
        abort_unless($cell !== null && $fresh && hash_equals(CellTalk::sign($cell->secret, $name, '/'.$request->path(), $time, $request->getContent()), $sign), 403);
        $request->attributes->set(Cell::class, $cell);

        return $next($request);
    }

    public static function from(Request $request): Cell
    {
        $cell = $request->attributes->get(Cell::class);

        return $cell instanceof Cell ? $cell : throw new RuntimeException('No cell has asked.');
    }
}
