<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Staff and HQ need the second step. It is asked again after 30 quiet minutes, because computers are shared. */
final class RequireSecondStep
{
    private const int QUIET_SECONDS = 1800;

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $last = $request->session()->get('second_step_at');

        if (! is_int($last) || now()->getTimestamp() - $last > self::QUIET_SECONDS) {
            $request->session()->forget('second_step_at');
            // Somebody else can sit here now. The pages before cannot be read with the back button any more.
            Inertia::clearHistory();

            return redirect()->guest(route('second-step'));
        }

        self::passed($request);

        return $next($request);
    }

    /** HQ and the owner of a centre can change money and who works there. They show the app or the fingerprint, a code to the phone is not enough. */
    public static function strong(Request $request): Response
    {
        $request->session()->put('need_strong', true);

        return redirect()->guest(route('second-step'));
    }

    public static function passed(Request $request): void
    {
        $request->session()->put('second_step_at', now()->getTimestamp());
    }
}
