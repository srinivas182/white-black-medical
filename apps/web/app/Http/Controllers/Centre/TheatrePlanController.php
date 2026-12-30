<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Country\Country;
use App\TheatreCount\CountRules;
use App\TheatrePlan\PlanDay;
use App\TheatrePlan\PlanDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The plan of the theatre: rooms, times, teams, and what does not fit. */
final class TheatrePlanController extends CentreController
{
    public function index(Request $request, PlanDay $days): Response
    {
        $this->open($request, Ability::SeeTheatre);
        $day = $request->validate(['day' => ['nullable', 'date_format:Y-m-d']])['day'] ?? Country::of($this->centre($request)->country)->today()->toDateString();

        return Inertia::render('centre/TheatrePlan', [...$this->frame($request), 'plan' => $days->page($day, $this->centre($request), $this->me($request))]);
    }

    public function put(Request $request, PlanDesk $desk, CountRules $rules): RedirectResponse
    {
        $this->open($request, Ability::PlanTheatre);
        $said = $request->validate(['key' => ['required', 'uuid'], 'case' => ['required', 'uuid'], 'room' => ['required', 'uuid'], 'from' => ['required', 'date_format:Y-m-d H:i'], 'minutes' => ['required', 'integer', 'min:5', "max:{$rules->number('longest')}"], 'team' => ['present', 'array', "max:{$rules->number('mostTeam')}"], 'team.*' => ['uuid'], 'tools' => ['present', 'array', 'max:20'], 'tools.*' => ['uuid'], 'anyway' => ['nullable', 'string', 'max:200']], ['case.*' => 'Choose the operation.', 'room.*' => 'Choose the room.', 'from.*' => 'Choose the day and the time.', 'minutes.*' => "5 to {$rules->number('longest')} minutes.", 'team*' => 'Look at the team again.', 'tools*' => 'Look at the tools again.', 'anyway.*' => 'At most 200 letters.']);
        $told = $desk->put($said['case'], ['room' => $said['room'], 'from' => $said['from'], 'minutes' => (int) $said['minutes'], 'team' => array_values($said['team']), 'tools' => array_values($said['tools']), 'anyway' => str((string) ($said['anyway'] ?? ''))->squish()->toString()], $said['key'], $this->centre($request), $this->me($request));

        return $this->day(substr($said['from'], 0, 10), 'It stands in the plan', $told ? 'The patient gets a message with the new time.' : 'Tell the team if something has changed.');
    }

    public function off(Request $request, PlanDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::PlanTheatre);
        $desk->off($this->named($request, 'theatrecase'), $this->me($request));

        return back(fallback: route('centre.theatre.plan'))->with('message', $this->done('Out of the plan', 'It waits for a new time. The operation itself stays on the list.'));
    }

    public function place(Request $request, PlanDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetUpTheatre);
        $said = $request->validate(['id' => ['nullable', 'uuid'], 'kind' => ['required', 'in:room,tool'], 'name' => ['required', 'string', 'min:2', 'max:80'], 'minutes' => ['required', 'integer', 'min:0', 'max:240']], ['kind.*' => 'Is it a room or a tool? Choose one.', 'name.*' => 'Write the name that everybody uses.', 'minutes.*' => '0 to 240 minutes.']);
        $desk->place($said['id'] ?? null, $said['kind'], str($said['name'])->squish()->toString(), (int) $said['minutes'], $this->me($request));

        return back(fallback: route('centre.theatre.plan'))->with('message', $this->done('Saved', 'It can be planned now.'));
    }

    public function placeOff(Request $request, PlanDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetUpTheatre);
        $desk->placeOff($this->named($request, 'theatreplace'), $this->me($request));

        return back(fallback: route('centre.theatre.plan'))->with('message', $this->done('Off the list', 'What was planned with it before stays readable.'));
    }

    private function day(string $day, string $title, string $text): RedirectResponse
    {
        return to_route('centre.theatre.plan', ['day' => $day])->with('message', $this->done($title, $text));
    }

    private function open(Request $request, Ability $ability): void
    {
        $this->allow($request, $ability);
        abort_unless(app(PlanDesk::class)->on($this->centre($request)), 404);
    }
}
