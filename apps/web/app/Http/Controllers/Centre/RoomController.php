<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Calls\CallDoor;
use App\Calls\CallRoom;
use App\Calls\CareRoom;
use App\Calls\Interpreters;
use App\Calls\OnlineReport;
use App\Calls\RoomRules;
use App\Connections\Services\TestCalls;
use App\Diary\AvailableNow;
use App\Diary\OnlineTimes;
use App\Diary\Visit;
use App\Http\Controllers\PassesNotes;
use App\Http\Requests\PhoneNumber;
use App\Http\Requests\RoomLineRequest;
use App\Notes\NoteDraft;
use App\Prices\Service;
use App\Refusal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as Nothing;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as Answer;

/** Online visits of a centre. The two pages are for the website, all other answers serve website and app. */
final class RoomController extends CentreController
{
    use PassesNotes;

    public function index(Request $request, OnlineReport $report): Response
    {
        $this->allow($request, Ability::SeeOnline);

        return Inertia::render('centre/Online', [...$this->frame($request), ...$report->page($this->centre($request)), 'mayHold' => $this->me($request)->may(Ability::HoldOnline), ...$this->nowPart($request), 'mayConnect' => $this->me($request)->may(Ability::ManageConnections)]);
    }

    public function list(Request $request, OnlineReport $report): JsonResponse
    {
        $this->allow($request, Ability::SeeOnline);

        return response()->json([...$report->page($this->centre($request)), 'mayHold' => $this->me($request)->may(Ability::HoldOnline), ...$this->nowPart($request)]);
    }

    /** @return array{now: ?array<string, mixed>, services: list<array{id: string, name: string}>} "Available now" of this person */
    private function nowPart(Request $request): array
    {
        $on = $this->me($request)->may(Ability::HoldOnline) && app(OnlineTimes::class)->on();

        return ['now' => $on ? app(AvailableNow::class)->mine($this->me($request), $this->centre($request)) : null, 'services' => $on ? array_values(Service::query()->where(['offered' => true, 'kind' => 'video'])->orderBy('name')->get()->map(fn (Service $s): array => ['id' => $s->id, 'name' => $s->name])->all()) : []];
    }

    public function show(Request $request): Response
    {
        $visit = $this->visit($request);
        $me = $this->me($request);
        $draft = $me->may(Ability::WriteNotes) ? NoteDraft::query()->where(['patient_id' => $visit->patient_id, 'written_by' => $me->id])->first() : null;

        return Inertia::render('centre/OnlineRoom', [...$this->frame($request), 'room' => $this->care()->page($visit, $this->centre($request), $me), 'draft' => $me->may(Ability::WriteNotes) ? (object) ($draft->body ?? []) : null]);
    }

    public function now(Request $request): JsonResponse
    {
        $visit = $this->visit($request);
        $page = $this->care()->page($visit, $this->centre($request), $this->me($request));
        // Somebody who talks to a patient is at work, also without touching the page. For at most two hours.
        $talks = $page['state'] === 'open' && $page['there'] === true && $visit->starts_at->gt(now()->subHours(2));
        $talks || $this->quietly($request);

        return response()->json(['room' => $page]);
    }

    public function admit(Request $request): JsonResponse
    {
        $this->care()->admit($this->visit($request), $this->centre($request), $this->me($request));

        return $this->room($request);
    }

    public function say(RoomLineRequest $request): JsonResponse
    {
        $this->care()->say($this->visit($request), $request->words(), $request->picture(), $request->string('key')->toString(), $this->me($request));

        return $this->room($request);
    }

    public function picture(Request $request): Answer
    {
        return $this->photo($request, $this->rooms()->picture($this->rooms()->find($this->visit($request)) ?? abort(404), $this->part($request, 'line')));
    }

    public function interpreter(Request $request, RoomRules $rules): JsonResponse
    {
        $visit = $this->visit($request);
        abort_unless(app(Interpreters::class)->on($this->centre($request)), 404);
        $data = $request->validate(['name' => ['required', 'string', 'min:2', 'max:80'], 'language' => ['required', 'string', 'min:2', 'max:40'], 'phone' => ['required', new PhoneNumber], 'kind' => ['required', Rule::in($rules->keys('interpreters'))], 'adult' => ['accepted']],
            ['name.*' => 'Type the name.', 'language.*' => 'Type the language.', 'phone.required' => 'Type the mobile phone. The link goes there.', 'kind.*' => 'Choose who this is.', 'adult.*' => 'A child must never translate. Tick that this person is 18 or older.']);
        app(Interpreters::class)->ask($this->rooms()->of($visit), ['name' => trim($data['name']), 'language' => trim($data['language']), 'phone' => trim($data['phone']), 'kind' => $data['kind']], $this->me($request));

        return $this->room($request);
    }

    public function endInterpreter(Request $request): JsonResponse
    {
        $gone = app(Interpreters::class)->end($this->rooms()->of($this->visit($request)), $this->me($request));

        return $this->room($request, $gone ? null : Interpreters::STILL_THERE);
    }

    public function ticket(Request $request): JsonResponse
    {
        return response()->json($this->rooms()->ticket($this->rooms()->of($this->visit($request)), 'staff'))->header('Cache-Control', 'no-store, private');
    }

    public function dropped(Request $request): Nothing
    {
        $this->rooms()->dropped($this->rooms()->of($this->visit($request)));

        return response()->noContent();
    }

    public function notes(Request $request, TestCalls $test): JsonResponse
    {
        $this->quietly($request);
        [$note, $after] = $this->note($request);

        return response()->json($this->rooms()->pass($this->rooms()->find($this->visit($request)) ?? abort(404), 'staff', $note, $after, $test));
    }

    public function door(Request $request, CallDoor $door): JsonResponse
    {
        $call = $this->rooms()->find($this->visit($request));
        $call !== null && $call->isRunning() || throw new Refusal('First open the room.');

        return response()->json(['link' => $door->link($call->centre_id, $call->id, 'staff')])->header('Cache-Control', 'no-store, private');
    }

    public function finish(Request $request, RoomRules $rules): JsonResponse
    {
        $data = $request->validate(['ended' => ['required', Rule::in($rules->keys('ends'))], 'known' => ['nullable', 'required_unless:ended,broken', Rule::in($rules->keys('knows'))], 'used' => ['nullable', Rule::in($rules->keys('ways'))]],
            ['ended.*' => 'Choose how the visit ends.', 'known.*' => 'Say how you know who this is.', 'used.*' => 'Choose how you talked.']);
        $doubt = $this->care()->finish($this->visit($request), ['ended' => $data['ended'], 'known' => $data['known'] ?? null, 'used' => $data['used'] ?? null], $this->centre($request), $this->me($request));

        return $this->room($request, $this->done('The visit is finished', $doubt ? 'The desk still has to check who this is. After that you can sign the note.' : 'Now read your note once more and sign it.'));
    }

    /** The desk may do this too. */
    public function invite(Request $request): JsonResponse
    {
        $this->allow($request, Ability::SeeOnline);
        $this->care()->invite($this->care()->visit($this->part($request, 'visit')), $this->centre($request), $this->me($request));

        return response()->json(['message' => $this->done('The link is on its way', 'The patient opens it on the phone and signs in.')]);
    }

    /** @param  ?array{kind: string, title: string, text: string}  $message */
    private function room(Request $request, ?array $message = null): JsonResponse
    {
        return response()->json(['room' => $this->care()->page($this->visit($request), $this->centre($request), $this->me($request)), ...($message === null ? [] : ['message' => $message])]);
    }

    private function visit(Request $request): Visit
    {
        $this->allow($request, Ability::HoldOnline);

        return $this->care()->visit($this->part($request, 'visit'));
    }

    /** By name: the address of the app has the centre in it too. */
    private function part(Request $request, string $name): string
    {
        $value = $request->route($name);

        return is_string($value) ? $value : abort(404);
    }

    /** Fresh for each request: a controller can live longer than the open centre. */
    private function care(): CareRoom
    {
        return app(CareRoom::class);
    }

    private function rooms(): CallRoom
    {
        return app(CallRoom::class);
    }
}
