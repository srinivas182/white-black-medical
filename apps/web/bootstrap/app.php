<?php

declare(strict_types=1);

use App\Http\Middleware\CountPages;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\OnlyOneSite;
use App\Http\Middleware\OnlyOurAddress;
use App\Http\Middleware\OwnLimit;
use App\Http\Middleware\QuietReload;
use App\Http\Middleware\ReadableWords;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SessionStillOpen;
use App\Http\WrongShape;
use App\Patients\DoublesFound;
use App\Refusal;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append([OnlyOurAddress::class, SecurityHeaders::class, ReadableWords::class, OnlyOneSite::class]);
        $middleware->prepend(CountPages::class);
        $middleware->alias(['throttle' => OwnLimit::class]);
        $middleware->redirectGuestsTo('/sign-in');
        $middleware->redirectUsersTo('/start');
        $middleware->web(append: [QuietReload::class, SessionStillOpen::class, HandleInertiaRequests::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport([Refusal::class, DoublesFound::class]);
        $exceptions->render(fn (DoublesFound $found, Request $request) => $request->is('api/*')
            ? response()->json(['code' => 'doubles', 'doubles' => $found->doubles, 'message' => ['kind' => 'stopped', 'title' => 'Is this the same person?', 'text' => 'Look at the list before you go on.']], 409)
            : back()->with('doubles', $found->doubles));
        $exceptions->render(function (Refusal $refusal, Request $request) {
            $message = ['kind' => 'stopped', 'title' => 'Not done yet', 'text' => $refusal->getMessage()];

            return $request->is('api/*') || $request->wantsJson() ? response()->json(['message' => $message], 409) : back()->with('message', $message);
        });
        $exceptions->map(ErrorException::class, fn (ErrorException $e): Throwable => WrongShape::is($e) ? new BadRequestHttpException('One word belongs here, not a list.', $e) : $e);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
