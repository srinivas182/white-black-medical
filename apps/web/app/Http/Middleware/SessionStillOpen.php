<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Identity\Account;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Ends this browser when the person signed out everywhere on another device. */
final class SessionStillOpen
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $account = $request->user();

        if ($account instanceof Account && $request->session()->get('session_round', $account->session_round) !== $account->session_round) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            Inertia::clearHistory();

            return to_route('sign-in');
        }

        return $next($request);
    }
}
