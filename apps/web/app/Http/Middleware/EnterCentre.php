<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Tenancy\CentreContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs the whole request inside the chosen centre, in one transaction.
 * The team list of the centre is checked on every click, so stopped access ends at once.
 */
final readonly class EnterCentre
{
    public function __construct(private CentreContext $context, private ActivityLog $log) {}

    public static function choose(Request $request, string $centreId): void
    {
        $request->session()->put('centre_id', $centreId);
        $request->session()->put('centre_is_new', true);
    }

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $id = $request->session()->get('centre_id');
        $centre = is_string($id) ? Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->find($id) : null;

        if ($centre === null) {
            return $this->leave($request);
        }

        try {
            return $this->context->run($centre->id, function () use ($request, $next, $centre): Response {
                $member = StaffMember::query()->where('account_id', $request->user()?->getAuthIdentifier())->whereIn('status', ['active', 'invited'])->first();

                if ($member === null) {
                    return $this->leave($request);
                }

                if ($request->session()->pull('centre_is_new') === true) {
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

    private function leave(Request $request): Response
    {
        $request->session()->forget('centre_id');

        return to_route('start')->with('message', ['kind' => 'stopped', 'title' => 'Choose where you work', 'text' => 'You have no open access there. Ask the owner if this is wrong.']);
    }
}
