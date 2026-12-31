<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Partners\PartnerPerson;
use App\Partners\Partners;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Opens the page of a partner. The person is read each time, so stopped access ends at once. */
final readonly class EnterPartner
{
    /** Everything else is for people who may see the money. */
    private const array HELPER = ['partner.home', 'partner.talks', 'partner.talks.*'];

    public function __construct(private Partners $partners) {}

    public static function choose(Request $request, string $partnerId): void
    {
        $request->session()->put('partner_id', $partnerId);
    }

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $id = $request->session()->get('partner_id');
        $me = is_string($id) && $this->partners->isThere() ? PartnerPerson::query()->with('partner')->where(['partner_id' => $id, 'account_id' => $request->user()?->getAuthIdentifier()])->first() : null;

        if ($me === null || ! $me->mayEnter()) {
            $request->session()->forget('partner_id');

            return to_route('start')->with('message', ['kind' => 'stopped', 'title' => 'Choose where you work', 'text' => 'You have no open access there. Ask a colleague who leads the team.']);
        }

        $me->state === 'active' || $me->update(['state' => 'active']);
        $me->leads() || $request->routeIs(...self::HELPER) || abort(403);
        // A partner that is ended reads what was agreed and paid. It writes nothing more.
        $me->partner->off_at === null || $request->isMethod('GET') || abort(403);
        $request->attributes->set(PartnerPerson::class, $me);

        return $next($request);
    }
}
