<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\Booking\PatientDesk;
use App\Calls\CallDoor;
use App\Calls\Interpreters;
use App\Calls\PatientRoom;
use App\Calls\RoomRules;
use App\Connections\Services\TestCalls;
use App\Http\Controllers\Controller;
use App\Http\Controllers\PassesNotes;
use App\Http\Requests\RoomLineRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as Nothing;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as Answer;

/** The online visit of a patient. The page is for the website, all other answers serve website and app. */
final class RoomController extends Controller
{
    use PassesNotes;

    public function show(Request $request, string $link, string $id, PatientDesk $desk): Response
    {
        $account = $this->account($request);

        return Inertia::render('me/Online', ['visit' => $desk->visit($account, $link, $id), 'room' => $this->rooms()->page($account, $link, $id)]);
    }

    public function now(Request $request, string $link, string $id): JsonResponse
    {
        $this->quietly($request);

        return $this->room($request, $link, $id);
    }

    public function agree(Request $request, string $link, string $id, RoomRules $rules): JsonResponse
    {
        $data = $request->validate(['version' => ['required', 'integer'], 'agree' => ['accepted'], 'want' => ['required', Rule::in($rules->keys('wants'))], 'place' => ['required', 'string', 'min:3', 'max:200'], 'reach' => ['nullable', 'string', 'max:30', 'regex:/^[0-9 +()-]{6,30}$/']],
            ['agree.*' => 'Read the points and tick the box.', 'want.*' => 'Choose how you want to talk.', 'place.*' => 'Type where you are now: street and town.', 'reach.*' => 'Type a phone number, or leave it empty.']);
        $this->rooms()->agree($this->account($request), $link, $id, ['version' => (int) $data['version'], 'want' => $data['want'], 'place' => trim($data['place']), 'reach' => trim($data['reach'] ?? '')]);

        return $this->room($request, $link, $id);
    }

    public function say(RoomLineRequest $request, string $link, string $id): JsonResponse
    {
        $this->rooms()->say($this->account($request), $link, $id, $request->words(), $request->picture(), $request->string('key')->toString());

        return $this->room($request, $link, $id);
    }

    public function picture(Request $request, string $link, string $id, string $line): Answer
    {
        return $this->photo($request, $this->rooms()->picture($this->account($request), $link, $id, $line));
    }

    public function interpreter(Request $request, string $link, string $id): JsonResponse
    {
        $this->rooms()->interpreter($this->account($request), $link, $id, (bool) $request->validate(['yes' => ['required', 'boolean']])['yes']);

        return $this->room($request, $link, $id);
    }

    public function endInterpreter(Request $request, string $link, string $id): JsonResponse
    {
        $gone = $this->rooms()->endInterpreter($this->account($request), $link, $id);

        return $this->room($request, $link, $id, $gone ? null : Interpreters::STILL_THERE);
    }

    public function ticket(Request $request, string $link, string $id): JsonResponse
    {
        return response()->json($this->rooms()->ticket($this->account($request), $link, $id))->header('Cache-Control', 'no-store, private');
    }

    public function dropped(Request $request, string $link, string $id): Nothing
    {
        $this->rooms()->dropped($this->account($request), $link, $id);

        return response()->noContent();
    }

    public function notes(Request $request, string $link, string $id, TestCalls $test): JsonResponse
    {
        $this->quietly($request);
        [$note, $after] = $this->note($request);

        return response()->json($this->rooms()->pass($this->account($request), $link, $id, $note, $after, $test));
    }

    /** For the app: the call opens in the browser of the phone. */
    public function door(Request $request, string $link, string $id, CallDoor $door): JsonResponse
    {
        $at = $this->rooms()->address($this->account($request), $link, $id);

        return response()->json(['link' => $door->link($at['centre'], $at['call'], 'patient')])->header('Cache-Control', 'no-store, private');
    }

    /** @param  ?array{kind: string, title: string, text: string}  $message */
    private function room(Request $request, string $link, string $id, ?array $message = null): JsonResponse
    {
        return response()->json(['room' => $this->rooms()->page($this->account($request), $link, $id), ...($message === null ? [] : ['message' => $message])]);
    }

    /** Fresh for each request: a controller can live longer than the open centre. */
    private function rooms(): PatientRoom
    {
        return app(PatientRoom::class);
    }
}
