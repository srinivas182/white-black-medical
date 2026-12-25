<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Calls\Call;
use App\Calls\CallDoor;
use App\Calls\CallRoom;
use App\Centres\Centre;
use App\Connections\Services\TestCalls;
use App\Look\Looks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as Nothing;
use Inertia\Inertia;
use Inertia\Response;

/** The call alone, opened out of a phone app. Nobody is signed in here: the door knows one call and one side. */
final class CallController extends Controller
{
    use PassesNotes;

    public function enter(Request $request, string $code): RedirectResponse
    {
        // The code leaves the address at once.
        $this->door()->enter($request, $code);

        return to_route('call');
    }

    public function show(Request $request, Looks $looks): Response
    {
        $page = $this->door()->inside($request, fn (Call $call, string $side, Centre $centre): array => [
            'side' => $side, 'open' => $call->isRunning(), 'want' => $call->want, 'centre' => $looks->of($centre)->name(),
            'other' => $side === 'staff' ? $call->visit->patient->first_name : $this->rooms()->host($call->visit, $call),
        ]);

        return Inertia::render('Call', $page ?? ['side' => 'patient', 'open' => false, 'want' => null, 'centre' => '', 'other' => '']);
    }

    public function ticket(Request $request): JsonResponse
    {
        return response()->json($this->door()->inside($request, $this->rooms()->ticket(...)) ?? abort(404))->header('Cache-Control', 'no-store, private');
    }

    public function dropped(Request $request): Nothing
    {
        $this->door()->inside($request, fn (Call $call) => $this->rooms()->dropped($call));

        return response()->noContent();
    }

    public function notes(Request $request, TestCalls $test): JsonResponse
    {
        $this->quietly($request);
        [$note, $after] = $this->note($request);

        return response()->json($this->door()->inside($request, fn (Call $call, string $side): array => $this->rooms()->pass($call, $side, $note, $after, $test)) ?? abort(404));
    }

    /** Fresh for each request: a controller can live longer than the open centre. */
    private function door(): CallDoor
    {
        return app(CallDoor::class);
    }

    private function rooms(): CallRoom
    {
        return app(CallRoom::class);
    }
}
