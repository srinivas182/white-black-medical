<?php

declare(strict_types=1);

namespace App\Identity;

use App\Http\Middleware\RequireSecondStep;
use Illuminate\Http\Request;

/**
 * What somebody has shown in this browser since the sign-in (owner, 1 January 2027).
 *   A patient needs one code, or a password on a device of their own, or a password and a code, or the fingerprint.
 *   Whoever works needs two different things: a phone number can be stolen, and then the codes go to the thief.
 *   HQ and owners of a centre need the app or the fingerprint as one of the two.
 */
final class Proofs
{
    private const string KEY = 'proofs';

    public static function add(Request $request, Proof ...$new): void
    {
        $all = self::times($request);

        foreach ($new as $proof) {
            $all[$proof->value] = now()->getTimestamp();
        }

        $request->session()->put(self::KEY, $all);

        if (self::enoughForWork($request)) {
            RequireSecondStep::passed($request);
            self::isStrong($request) && $request->session()->put('strong', true);
        }
    }

    public static function has(Request $request, Proof $proof): bool
    {
        return isset(self::times($request)[$proof->value]);
    }

    public static function enoughForWork(Request $request): bool
    {
        return self::has($request, Proof::Key) || count(self::times($request)) >= 2;
    }

    /** Shown a moment ago, for changes of the sign-in itself. */
    public static function fresh(Request $request, int $minutes = 10): bool
    {
        return array_any(self::times($request), fn (int $at, string $proof): bool => $proof !== Proof::Device->value && $at > now()->subMinutes($minutes)->getTimestamp());
    }

    private static function isStrong(Request $request): bool
    {
        return self::has($request, Proof::Key) || self::has($request, Proof::App);
    }

    /** @return array<string, int> */
    private static function times(Request $request): array
    {
        $all = $request->session()->get(self::KEY, []);

        return is_array($all) ? array_filter($all, is_int(...)) : [];
    }
}
