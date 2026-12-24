<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Http\Requests\WalkInRequest;
use App\Patients\Patient;
use App\Queue\Place;
use App\Queue\QueueReport;
use App\Queue\Screens;
use App\Queue\WaitingRoom;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class QueueController extends CentreController
{
    public function index(Request $request, QueueReport $report): Response
    {
        $this->allow($request, Ability::SeeQueue);

        return Inertia::render('centre/Queue', [...$this->frame($request), ...$report->page($this->centre($request)), 'mayScreens' => $this->me($request)->may(Ability::ConnectScreens)]);
    }

    public function create(Request $request, string $patient, QueueReport $report): Response
    {
        $this->allow($request, Ability::SeeQueue);
        $found = Patient::query()->findOrFail($patient);
        $page = $report->page($this->centre($request));

        return Inertia::render('centre/WalkIn', [...$this->frame($request), 'patient' => ['id' => $found->id, 'name' => $found->name(), 'number' => $found->file_number, 'unchecked' => $found->unchecked], 'people' => $page['people'], 'services' => $page['services'], 'count' => count($page['waiting'])]);
    }

    public function store(WalkInRequest $request, string $patient, WaitingRoom $room): RedirectResponse
    {
        $this->allow($request, Ability::SeeQueue);
        $place = $room->walkIn($patient, $request->string('service')->toString(), $request->person(), $request->urgency(), $request->because(), $request->string('key')->toString(), $this->centre($request), $this->me($request));

        return to_route('centre.queue')->with('message', $this->done("Number {$place->number}", 'Tell the patient this number. It shows on the screen when it is called.'));
    }

    public function call(Request $request, string $place, WaitingRoom $waiting): RedirectResponse
    {
        $this->allow($request, Ability::SeeQueue);
        $data = $request->validate(['room' => ['nullable', 'uuid']]);
        $waiting->call(Place::query()->findOrFail($place), $data['room'] ?? null, $this->centre($request), $this->me($request));

        return back();
    }

    public function again(Request $request, string $place, WaitingRoom $waiting): RedirectResponse
    {
        $this->allow($request, Ability::SeeQueue);
        $waiting->again(Place::query()->findOrFail($place));

        return back()->with('message', $this->done('Called again', 'The number is on the screen once more.'));
    }

    public function notThere(Request $request, string $place, WaitingRoom $waiting): RedirectResponse
    {
        $this->allow($request, Ability::SeeQueue);
        $waiting->notThere(Place::query()->findOrFail($place), $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('Back in the queue', 'The person keeps the number. Now it is the turn of the next one.'));
    }

    public function urgency(WalkInRequest $request, string $place, WaitingRoom $waiting): RedirectResponse
    {
        $this->allow($request, Ability::SeeQueue);
        $waiting->urgent(Place::query()->findOrFail($place), $request->urgency(), $request->because(), $this->me($request));

        return back()->with('message', $this->done('The queue is changed', 'It is in the log, with your reason.'));
    }

    public function connect(Request $request, Screens $screens): RedirectResponse
    {
        $this->allow($request, Ability::ConnectScreens);
        $data = $request->validate(['code' => ['required', 'string', 'max:20'], 'name' => ['required', 'string', 'max:60']], ['code.*' => 'Type the 6 letters from the screen.', 'name.*' => 'Give the screen a name, for example Waiting room.']);
        $screens->connect($data['code'], trim($data['name']), $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('The screen is connected', 'It shows your numbers in a few seconds.'));
    }

    public function endScreen(Request $request, string $screen, Screens $screens): RedirectResponse
    {
        $this->allow($request, Ability::ConnectScreens);
        $screens->end($screen, $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('The screen is taken off', 'It shows nothing of your centre any more.'));
    }
}
