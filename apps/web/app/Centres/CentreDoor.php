<?php

declare(strict_types=1);

namespace App\Centres;

use App\Activity\ActivityLog;
use App\Http\Middleware\StepFailed;
use App\Tenancy\CentreContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The only way into a centre, for website and app.
 * Runs the whole request inside the centre, in one transaction. The team list is checked every time,
 * so stopped access ends at once.
 */
final readonly class CentreDoor
{
    public function __construct(private CentreContext $context, private ActivityLog $log) {}

    /**
     * @param  Closure(Request): Response  $next
     * @return ?Response Null: this person has no open access here.
     */
    public function enter(Request $request, ?string $centreId, bool $arriving, Closure $next): ?Response
    {
        $centre = $centreId === null ? null : Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->find($centreId);

        if ($centre === null) {
            return null;
        }

        try {
            return $this->context->run($centre->id, function () use ($request, $next, $centre, $arriving): ?Response {
                $member = StaffMember::query()->where('account_id', $request->user()?->getAuthIdentifier())->whereIn('status', ['active', 'invited'])->first();

                if ($member === null) {
                    return null;
                }

                if ($arriving) {
                    $member->status === 'active' ?: $member->update(['status' => 'active', 'first_opened_at' => now()]);
                    $this->log->centre($member, 'centre.entered');
                }

                $request->attributes->set(Centre::class, $centre);
                $request->attributes->set(StaffMember::class, $member);
                $response = $next($request);

                // Laravel has already turned an error into a page here. Nothing of a failed step may be saved.
                if (($response->exception ?? null) !== null) {
                    throw new StepFailed($response);
                }

                return $response;
            });
        } catch (StepFailed $failed) {
            return $failed->response;
        }
    }
}
