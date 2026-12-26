<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Identity\Account;
use App\Identity\AppToken;
use App\Identity\FrontDoor;
use App\Identity\NewOwner;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The pages of a family open after the birth date was typed, once per sign-in. See FrontDoor. */
final readonly class KnowThePerson
{
    public const string OPEN = 'door_open';

    public function __construct(private FrontDoor $door) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $account = $request->user();
        abort_unless($account instanceof Account, 401);

        if (! self::isOpen($request, $account)) {
            if ($this->door->hasLock($account)) {
                return $request->is('api/*')
                    ? response()->json(['code' => 'birth_date', 'message' => ['kind' => 'stopped', 'title' => 'One more question', 'text' => 'Type the birth date first.']], 403)
                    : redirect()->guest(route('me.door'));
            }

            // Whoever adds the first person here has just typed the birth date.
            self::markOpen($request, $account);
        }

        // Deleted, and signed in again within the week: one question first.
        if ($account->leave_on !== null && ! $request->is('me/leave')) {
            return $request->is('api/*')
                ? response()->json(['code' => 'leaving', 'message' => ['kind' => 'stopped', 'title' => 'This account is deleted soon', 'text' => 'Under Privacy you can keep it.']], 403)
                : redirect()->route('me.leave');
        }

        // Whoever still uses the pages is not gone.
        $account->new_owner_asked_at === null || app(NewOwner::class)->stop($account);

        return $next($request);
    }

    public static function isOpen(Request $request, Account $account): bool
    {
        $token = $request->is('api/*') ? $account->currentAccessToken() : null;

        return $token instanceof AppToken ? $token->door_open : $request->hasSession() && $request->session()->get(self::OPEN) === $account->id;
    }

    public static function markOpen(Request $request, Account $account): void
    {
        $token = $request->is('api/*') ? $account->currentAccessToken() : null;
        $token instanceof AppToken ? $token->forceFill(['door_open' => true])->save() : $request->session()->put(self::OPEN, $account->id);
    }
}
