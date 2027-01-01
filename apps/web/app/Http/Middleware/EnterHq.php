<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Identity\Account;
use App\Identity\HqMember;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnterHq
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $account = $request->user();
        $member = $account instanceof Account ? $account->hqMember : null;

        // Not found instead of forbidden: outsiders do not learn that HQ is here.
        abort_if($member === null, 404);
        if ($request->session()->get('strong') !== true) {
            return RequireSecondStep::strong($request);
        }

        $request->attributes->set(HqMember::class, $member);

        return $next($request);
    }
}
