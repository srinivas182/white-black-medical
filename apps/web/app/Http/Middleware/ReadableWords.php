<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\ParameterBag;
use Symfony\Component\HttpFoundation\Response;

/**
 * Words that no database can keep stop here, and not somewhere deep inside with an error page.
 * A zero byte can come along when somebody pastes from a file, so it is only taken out. Letters that are no letters are refused.
 */
final class ReadableWords
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        foreach ([$request->query, $request->request, $request->isJson() ? $request->json() : null] as $bag) {
            $bag instanceof ParameterBag && $bag->all() !== [] && $this->clean($bag);
        }

        mb_check_encoding(rawurldecode($request->path()), 'UTF-8') && ! str_contains(rawurldecode($request->path()), "\0") || abort(400);

        return $next($request);
    }

    /** @param  ParameterBag|InputBag<mixed>  $bag */
    private function clean(ParameterBag $bag): void
    {
        $all = $bag->all();
        $changed = false;
        array_walk_recursive($all, function (mixed &$value) use (&$changed): void {
            if (! is_string($value)) {
                return;
            }

            mb_check_encoding($value, 'UTF-8') || abort(400);

            if (str_contains($value, "\0")) {
                [$value, $changed] = [str_replace("\0", '', $value), true];
            }
        });

        // The names of the fields too.
        $changed && $bag->replace($all);
        array_filter(array_map(strval(...), array_keys($all)), fn (string $k): bool => str_contains($k, "\0") || ! mb_check_encoding($k, 'UTF-8')) === [] || abort(400);
    }
}
