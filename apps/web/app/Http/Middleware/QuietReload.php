<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Identity\QuietSession;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Session\Store;
use Inertia\Support\Header;
use Symfony\Component\HttpFoundation\Response;

/** A page that loads a part of itself again, for example the queue every eight seconds, or a picture on it. */
final class QuietReload
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $session = $request->session();

        if ($session instanceof Store && ($this->isPartOfSamePage($request, $response) || $this->isPicture($request, $response))) {
            QuietSession::start($session);
        }

        return $response;
    }

    /** A picture or a sound that a page fetches. It can come between a tap and the answer, and must not swallow the answer. */
    private function isPicture(Request $request, Response $response): bool
    {
        return $request->isMethod('GET') && $response->isSuccessful() && preg_match('#^(image|audio)/#', (string) $response->headers->get('Content-Type')) === 1;
    }

    /** A way to another page, such as the second step, is not quiet: the session must remember it. */
    private function isPartOfSamePage(Request $request, Response $response): bool
    {
        $parts = (string) $request->header(Header::PARTIAL_ONLY);

        if (! $request->isMethod('GET') || $parts === '' || in_array('message', explode(',', $parts), true) || ! $response instanceof JsonResponse) {
            return false;
        }

        $page = $response->getData(true);

        return is_array($page) && ($page['component'] ?? null) === $request->header(Header::PARTIAL_COMPONENT);
    }
}
