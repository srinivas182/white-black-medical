<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\StayClaims\StayClaimDesk;
use App\StayClaims\StayClaimPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The claim of a whole stay. Codes are confirmed, and claims are sent, on the page of the claim as before. */
final class StayClaimsController extends CentreController
{
    public function index(Request $request, StayClaimPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/StayClaims', [...$this->frame($request), 'board' => $pages->board($this->centre($request), $this->me($request))]);
    }

    public function show(Request $request, StayClaimPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/StayClaim', [...$this->frame($request), 'file' => $pages->file($this->named($request, 'claim'), $this->centre($request), $this->me($request))]);
    }

    public function codes(Request $request, StayClaimPages $pages): Response
    {
        $this->open($request, Ability::WorkClaims);

        return Inertia::render('centre/StayCodes', [...$this->frame($request), 'page' => $pages->codes()]);
    }

    public function code(Request $request, StayClaimDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::WorkClaims);
        $said = $request->validate(['code' => ['nullable', 'string', 'max:20', 'regex:/^[0-9A-Za-z.\/-]*$/']], ['code.*' => 'Use only letters and numbers, at most 20.']);
        $desk->code($this->named($request, 'stayitem'), (string) ($said['code'] ?? ''), $this->me($request));

        return back()->with('message', $this->done('Saved', 'It counts for every claim that is not finished yet.'));
    }

    public function doctor(Request $request, StayClaimDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['doctor' => ['required', 'uuid']], ['doctor.*' => 'Choose a doctor.']);
        $desk->doctor($this->named($request, 'claim'), $said['doctor'], $this->me($request));

        return back()->with('message', $this->done('Written down', 'The claim waits on the page Claims of this doctor.'));
    }

    public function number(Request $request, StayClaimDesk $desk): RedirectResponse
    {
        $this->open($request);
        $desk->number($this->named($request, 'claim'), $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('Taken over', 'The number of the yes stands on the claim now.'));
    }

    private function open(Request $request, Ability $ability = Ability::SeeStayClaims): void
    {
        $this->allow($request, $ability);
        abort_unless(app(StayClaimDesk::class)->on($this->centre($request)), 404);
    }
}
