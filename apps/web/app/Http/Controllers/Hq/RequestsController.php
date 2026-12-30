<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Joining\Joining;
use App\Joining\JoinReport;
use App\Joining\JoinRequest;
use App\OwnStart\OwnStartRules;
use App\Watch\NextPlace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Centres that ask to join. */
final class RequestsController extends HqController
{
    public function index(Request $request, JoinReport $report): Response
    {
        $this->allow($request, HqAbility::HandleRequests);

        return Inertia::render('hq/Requests', [...$this->frame($request), 'ownStarts' => app(OwnStartRules::class)->isThere(), ...$report->overview($request->boolean('all'))]);
    }

    public function show(Request $request, string $join, JoinReport $report): Response
    {
        $this->allow($request, HqAbility::HandleRequests);

        return Inertia::render('hq/JoinRequest', [...$this->frame($request), 'request' => $report->full(JoinRequest::query()->findOrFail($join)), 'place' => $this->me($request)->may(HqAbility::OpenCentres) ? app(NextPlace::class)->find() : null, 'groups' => $this->me($request)->may(HqAbility::OpenCentres) ? app(NextPlace::class)->groups() : []]);
    }

    public function check(Request $request, string $join, Joining $joining): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleRequests);
        $asked = JoinRequest::query()->findOrFail($join);
        $checks = $request->validate(['checks' => ['present', 'array'], 'checks.*' => [Rule::in($asked->needed()), 'distinct']])['checks'];
        $joining->check($asked, array_values($checks), $this->me($request));

        return to_route('hq.request', $join);
    }

    public function approve(Request $request, string $join, Joining $joining): RedirectResponse
    {
        $this->allow($request, HqAbility::OpenCentres);
        $name = trim($request->validate(['name' => ['required', 'string', 'max:120']], ['name.*' => 'Type the name of the centre.'])['name']);
        app(NextPlace::class)->letHere($request);
        $centre = $joining->approve(JoinRequest::query()->findOrFail($join), $name, $this->me($request));

        return to_route('hq.request', $join)->with('message', $this->done("{$centre->name} is open", 'The owner has 7 days to sign in. The message is in the outbox.'));
    }

    public function refuse(Request $request, string $join, Joining $joining): RedirectResponse
    {
        $this->allow($request, HqAbility::OpenCentres);
        $reason = trim($request->validate(['reason' => ['required', 'string', 'max:300']], ['reason.*' => 'Type the reason. The person who asked can read it.'])['reason']);
        $joining->refuse(JoinRequest::query()->findOrFail($join), $reason, $this->me($request));

        return to_route('hq.request', $join)->with('message', $this->done('You said no', 'The person gets a message, sees the reason after sign-in, and can ask again.'));
    }
}
