<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Centres\Centre;
use App\Trips\Trip;
use App\Trips\TripDoor;
use App\Trips\TripReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** A hospital takes a patient over from a crew. No account. */
final class OverController extends Controller
{
    public function enter(Request $request, string $code): RedirectResponse
    {
        $this->door()->enter($request, $code);

        return to_route('over');
    }

    public function show(Request $request, TripReport $report): Response
    {
        $trip = $this->door()->inside($request, fn (Trip $trip, Centre $centre): array => $report->page($trip, $centre, null));
        $step = $this->door()->step($request);
        $answer = Inertia::render('Over', ['step' => $step === 'open' && $trip === null ? 'none' : $step, 'trip' => $trip])->toResponse($request);
        $answer->headers->set('X-Robots-Tag', 'noindex');
        $answer->headers->set('Referrer-Policy', 'no-referrer');
        $answer->headers->set('Cache-Control', 'no-store, private');

        return $answer;
    }

    public function open(Request $request): RedirectResponse
    {
        $said = $request->validate(['name' => ['required', 'string', 'min:2', 'max:100'], 'job' => ['required', 'string', 'min:2', 'max:100'], 'place' => ['required', 'string', 'min:2', 'max:150']], ['name.*' => 'Type your name.', 'job.*' => 'Type your work, for example nurse.', 'place.*' => 'Type the name of your hospital or clinic.']);
        $this->door()->open($request, trim($said['name']), trim($said['job']), trim($said['place']));

        return to_route('over');
    }

    public function take(Request $request): RedirectResponse
    {
        $this->door()->take($request, (int) $request->validate(['read' => ['required', 'integer', 'min:0']])['read']);

        return to_route('over')->with('message', $this->done('You have taken over. Thank you', 'Print or save this page now if you need it. It closes in 30 minutes.'));
    }

    /** Asked for each time: a route keeps its controller, and the open centre must not stay with it. */
    private function door(): TripDoor
    {
        return app(TripDoor::class);
    }
}
