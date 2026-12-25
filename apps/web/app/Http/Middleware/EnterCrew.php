<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Delivery\CrewMember;
use App\Delivery\CrewReport;
use App\Shop\Vendor;
use App\Shop\VendorLog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Opens the branch where this person works. The list is read each time, so stopped access ends at once. */
final readonly class EnterCrew
{
    /** Work that begins something new. Closed when HQ has taken the update back. */
    private const array NEW = ['api.crew.pick', 'api.crew.pick.*', 'api.crew.load', 'api.crew.leave'];

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next, string $duty = ''): Response
    {
        $id = $request->route('crew');
        $me = CrewMember::query()->with(['vendor', 'branch.vendor'])->where('account_id', $request->user()?->getAuthIdentifier())->find(is_string($id) ? $id : '');
        $report = app(CrewReport::class);
        abort_unless($me !== null && $me->mayEnter() && $report->isOpenFor($me) && ($duty === '' || $me->does($duty)), 404);
        abort_if($request->routeIs(...self::NEW) && ! $report->isNew($me), 404);

        if ($me->status === 'invited') {
            $me->update(['status' => 'active']);
            app(VendorLog::class)->add($me->vendor_id, $me, 'team.came');
        }

        $request->attributes->set(CrewMember::class, $me);
        $request->attributes->set(Vendor::class, $me->vendor);

        return $next($request);
    }
}
