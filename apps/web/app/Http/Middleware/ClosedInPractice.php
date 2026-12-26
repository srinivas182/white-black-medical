<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Centres\StaffMember;
use App\Tenancy\CentreContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Pages that reach real people or real files are closed while somebody practises. The abilities of App\Start\PracticeGate close the rest. */
final readonly class ClosedInPractice
{
    private const array CLOSED = [
        'centre/patients/*/code', 'centre/patients/*/app', 'centre/patients/*/passport*', 'centre/patients/*/ask', 'centre/patients/*/scripts*', 'centre/talks*', 'centre/online*', 'centre/safety*', 'centre/help*', 'centre/desk*',
        'centre/mine*', 'centre/work*', 'centre/start*', 'centre/import*', 'centre/news*', 'centre/share*', 'centre/package*', 'centre/visit-packages*',
    ];

    public function __construct(private CentreContext $context) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $real = $request->session()->get('practice_of');

        if (! is_string($real)) {
            return $next($request);
        }

        // Whoever has left the team, has left practice too.
        $account = $request->user()?->getAuthIdentifier();

        if (! $this->context->run($real, fn (): bool => StaffMember::query()->where(['account_id' => $account, 'status' => 'active'])->exists())) {
            $request->session()->forget(['practice_of', 'centre_id']);

            return to_route('start');
        }

        if ($request->is(...self::CLOSED)) {
            return to_route('centre.practice')->with('message', ['kind' => 'stopped', 'title' => 'Not in practice', 'text' => 'This reaches real people. Leave practice first.']);
        }

        return $next($request);
    }
}
