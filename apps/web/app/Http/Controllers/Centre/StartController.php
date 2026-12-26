<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Start\Practice;
use App\Start\PracticeGate;
use App\Start\StartGuide;
use App\Updates\Updates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The way to the first patient, and the door to practice. */
final class StartController extends CentreController
{
    public function guide(Request $request, StartGuide $guide): Response
    {
        $this->allow($request, Ability::ManageTeam);
        abort_unless(app(Updates::class)->has(StartGuide::UPDATE, $this->centre($request)), 404);

        return Inertia::render('centre/Start', [...$this->frame($request), 'guide' => $guide->of($this->centre($request))]);
    }

    public function skip(Request $request, StartGuide $guide): RedirectResponse
    {
        $this->allow($request, Ability::ManageTeam);
        abort_unless(app(Updates::class)->has(StartGuide::UPDATE, $this->centre($request)), 404);
        $skip = (bool) $request->validate(['skip' => ['required', 'boolean']])['skip'];
        $guide->skip($this->centre($request), $this->named($request, 'step'), $skip);

        return to_route('centre.start')->with('message', $skip ? $this->done('Left out', 'You can do it any time. It stays on the list.') : $this->done('Back on the list', 'Do it when it fits.'));
    }

    /** From the real centre: what practice is. From inside: what to try. */
    public function practice(Request $request, Practice $practice, PracticeGate $gate): Response
    {
        abort_unless(app(Updates::class)->has(Practice::UPDATE, $this->centre($request)), 404);
        $inside = $gate->isHere();

        return Inertia::render('centre/Practice', [...$this->frame($request), 'page' => ['inside' => $inside, ...($inside ? $practice->page($this->centre($request), $this->me($request)) : ['tasks' => [], 'people' => [], 'since' => null, 'of' => 0])]]);
    }
}
