<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\SecondSite\SiteTalk;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Only the other site of this cell, which has the same key. The answer is signed too: a made-up one could stop us. */
final class KnowTheSite
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(SiteTalk::known($request), 403);
        $answer = $next($request);
        $time = (string) now()->getTimestamp();
        $answer->headers->add(['X-Time' => $time, 'X-Sign' => SiteTalk::sign('/'.$request->path().' says', $time, (string) $answer->getContent())]);

        return $answer;
    }
}
