<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Identity\Account;
use App\Identity\AppToken;
use App\Identity\TestCode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireSecondStepOnPhone
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $account = $request->user();
        if ($account instanceof Account && app(TestCode::class)->noSecondStep($account)) {
            return $next($request);
        }

        $token = $account instanceof Account ? $account->currentAccessToken() : null;

        if (! $token instanceof AppToken || ! $token->mayWork()) {
            return response()->json(['code' => 'second_step', 'message' => ['kind' => 'stopped', 'title' => 'One more step', 'text' => 'Type the code from your authenticator app.']], 403);
        }

        return $next($request);
    }
}
