<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Agents\Agent;
use App\Agents\Agents;
use App\Identity\Account;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Opens the page of an agent. Read each time, so an agent who is stopped writes nothing from the next click. */
final readonly class EnterAgent
{
    public function __construct(private Agents $agents) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $account = $request->user();
        $me = $account instanceof Account ? $this->agents->of($account) : null;

        if ($me === null) {
            return $this->agents->isThere() ? to_route('agent.begin') : to_route('start');
        }

        $me->off_at === null || $request->isMethod('GET') || abort(403);
        $request->attributes->set(Agent::class, $me);

        return $next($request);
    }
}
