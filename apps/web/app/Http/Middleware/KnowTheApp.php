<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Apps\AppRules;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\AppToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Each app says its name and version. One that is too old hears where to get the new one, before anything goes wrong. */
final readonly class KnowTheApp
{
    public function __construct(private AppRules $rules) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $app = AppRules::read($request->header('X-App'));

        if ($app === null) {
            return $next($request);
        }

        $store = $this->rules->tooOld(...$app);

        // Signing out always works.
        if ($store !== null && ! $request->isMethod('DELETE')) {
            return response()->json(['code' => 'update', 'store' => $store, 'message' => ['kind' => 'stopped', 'title' => 'This app is too old', 'text' => 'Get the new one from the store. Nothing is lost.']], 426);
        }

        $answer = $next($request);
        // Money, days and numbers are written in the way of this country.
        $answer->headers->set('X-Country', Country::here()->code);
        $token = ($account = $request->user()) instanceof Account ? $account->currentAccessToken() : null;

        if ($token instanceof AppToken && $token->exists && [$token->app, $token->app_version] !== $app) {
            AppToken::query()->whereKey($token->id)->toBase()->update(['app' => $app[0], 'app_version' => $app[1]]);
        }

        return $answer;
    }
}
