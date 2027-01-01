<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Centres\CentreDoor;
use App\Centres\StaffMember;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Website: opens the centre that the person chose after sign-in. */
final readonly class EnterCentre
{
    public function __construct(private CentreDoor $door) {}

    public static function choose(Request $request, string $centreId): void
    {
        $request->session()->forget('practice_of');
        $request->session()->put('centre_id', $centreId);
        $request->session()->put('centre_is_new', true);
    }

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $id = $request->session()->get('centre_id');
        $response = $this->door->enter($request, is_string($id) ? $id : null, $request->session()->pull('centre_is_new') === true, fn (Request $r): Response => $this->needsMore($r) ? RequireSecondStep::strong($r) : $next($r));

        if ($response !== null) {
            return $response;
        }

        $request->session()->forget('centre_id');

        return to_route('start')->with('message', ['kind' => 'stopped', 'title' => 'Choose where you work', 'text' => 'You have no open access there. Ask the owner if this is wrong.']);
    }

    private function needsMore(Request $request): bool
    {
        $me = $request->attributes->get(StaffMember::class);

        return $me instanceof StaffMember && $me->isOwner() && $request->session()->get('strong') !== true;
    }
}
