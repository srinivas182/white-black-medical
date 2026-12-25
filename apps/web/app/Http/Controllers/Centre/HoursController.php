<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Calls\RoomRules;
use App\Diary\AvailableNow;
use App\Diary\HoursDesk;
use App\Diary\OnlineRules;
use App\Prices\Service;
use App\Updates\Updates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Own hours for online visits, and "available now". Everybody only for themselves. */
final class HoursController extends CentreController
{
    public function index(Request $request, HoursDesk $desk): Response
    {
        $this->open($request);

        return Inertia::render('centre/MyHours', [...$this->frame($request), ...$desk->page($this->me($request), $this->centre($request))]);
    }

    public function save(Request $request, HoursDesk $desk, OnlineRules $rules): RedirectResponse
    {
        $this->open($request);
        $data = $request->validate([
            'usual_too' => ['required', 'boolean'], 'hours' => ['present', 'array', 'max:'.$rules->number('mostStretches')], 'hours.*.weekday' => ['required', 'integer', 'between:1,7'], 'hours.*.starts' => ['required', 'date_format:H:i'], 'hours.*.ends' => ['required', 'date_format:H:i'],
        ], ['hours.max' => 'That are too many lines.', 'hours.*' => 'Fill in the day and both times of each line, for example 18:00 and 20:00.']);
        $desk->save(array_values(array_map(fn (array $h): array => ['weekday' => (int) $h['weekday'], 'starts' => $h['starts'], 'ends' => $h['ends']], $data['hours'])), (bool) $data['usual_too'], $this->me($request));

        return to_route('centre.hours')->with('message', $this->done('Your online hours are saved', 'Visits that are booked already stay as they are.'));
    }

    public function ways(Request $request, string $service, HoursDesk $desk, RoomRules $room): RedirectResponse
    {
        $this->open($request);
        $this->allow($request, Ability::ManagePrices);
        $ways = $request->validate(['ways' => ['present', 'array'], 'ways.*' => [Rule::in($room->keys('wants'))]])['ways'];
        $found = Service::query()->where('kind', 'video')->findOrFail($service);
        $desk->ways($found, array_values($ways), $this->me($request));

        return to_route('centre.hours')->with('message', $this->done("{$found->name} is saved", 'Patients see only these ways to talk.'));
    }

    public function now(Request $request, AvailableNow $now, HoursDesk $desk): RedirectResponse
    {
        $on = $this->turn($request, $now, $desk);

        return back()->with('message', $on ? $this->done('You are available now', 'Keep this page open. You get a message when somebody comes in.') : $this->done('You are not available now', 'Nobody new comes in. Booked visits stay.'));
    }

    /** The same for the care app. */
    public function nowInApp(Request $request, AvailableNow $now, HoursDesk $desk): JsonResponse
    {
        $this->turn($request, $now, $desk);

        return response()->json(['now' => $now->mine($this->me($request), $this->centre($request))]);
    }

    private function turn(Request $request, AvailableNow $now, HoursDesk $desk): bool
    {
        $this->open($request);
        $data = $request->validate(['minutes' => ['required', 'integer', Rule::in([0, ...$desk->nowMinutes()])], 'service' => ['nullable', 'required_unless:minutes,0', 'uuid']], ['minutes.*' => 'Choose for how long.', 'service.*' => 'Choose the online service.']);
        $on = (int) $data['minutes'] > 0;
        $on ? $now->start($this->me($request), (string) $data['service'], (int) $data['minutes'], $this->centre($request)) : $now->stop($this->me($request), $this->centre($request), $this->me($request));

        return $on;
    }

    private function open(Request $request): void
    {
        $this->allow($request, Ability::HoldOnline);
        abort_unless(app(Updates::class)->has('my-hours', $this->centre($request)), 404);
    }
}
