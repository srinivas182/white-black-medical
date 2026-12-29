<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Ambulances\AmbulancePerson;
use App\Ambulances\AmbulanceRules;
use App\Ambulances\AmbulanceService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Opens the page of an ambulance service. The person is read each time, so stopped access ends at once. Which centres it may see is asked at each step. */
final readonly class EnterAmbulance
{
    /** A crew sees its own trip and shares where it is. Everything else is for the control room. */
    private const array CREW = ['ambulance.home', 'ambulance.trip', 'ambulance.step', 'ambulance.spot', 'ambulance.turn'];

    public function __construct(private AmbulanceRules $rules) {}

    public static function choose(Request $request, string $serviceId): void
    {
        $request->session()->put('ambulance_id', $serviceId);
    }

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $id = $request->session()->get('ambulance_id');
        $me = is_string($id) ? AmbulancePerson::query()->where(['service_id' => $id, 'account_id' => $request->user()?->getAuthIdentifier()])->first() : null;

        if ($me === null || ! $me->mayEnter($this->rules->number('invitationDays'))) {
            $request->session()->forget('ambulance_id');

            return to_route('start')->with('message', ['kind' => 'stopped', 'title' => 'Choose where you work', 'text' => 'You have no open access there. Ask the control room.']);
        }

        $me->state === 'active' || $me->update(['state' => 'active']);
        $me->room() || $request->routeIs(...self::CREW) || abort(403);
        // A crew may share where it is, after a tap.
        $request->attributes->set(PlacePage::class, true);
        $request->attributes->set(AmbulancePerson::class, $me);
        $request->attributes->set(AmbulanceService::class, AmbulanceService::query()->findOrFail($me->service_id));

        return $next($request);
    }
}
