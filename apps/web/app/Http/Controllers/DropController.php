<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Repeats\DropDoor;
use App\Repeats\RepeatRules;
use App\Scripts\ScriptCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** For whoever brings a parcel: the code on its outside, and then the code of the patient. */
final class DropController extends Controller
{
    /** The code leaves the address at once. */
    public function scan(Request $request, string $code): RedirectResponse
    {
        $request->session()->forget('drop');
        $request->session()->flash('drop_code', ScriptCode::plain($code));

        return to_route('drop');
    }

    public function show(Request $request): Response
    {
        $answer = Inertia::render('Drop', ['open' => app(DropDoor::class)->page($request), 'code' => $request->session()->get('drop_code', '')])->toResponse($request);
        $answer->headers->set('X-Robots-Tag', 'noindex');
        $answer->headers->set('Referrer-Policy', 'no-referrer');
        $answer->headers->set('Cache-Control', 'no-store, private');

        return $answer;
    }

    public function open(Request $request): RedirectResponse
    {
        $said = $request->validate(['code' => ['required', 'string', 'max:30']], ['code.*' => 'Type the code from the outside of the parcel.']);
        $request->session()->flash('drop_code', ScriptCode::plain($said['code']));
        app(DropDoor::class)->open($request, $said['code']);

        return to_route('drop');
    }

    public function hand(Request $request): RedirectResponse
    {
        $said = $request->validate(['code' => ['required', 'digits:6'], 'named' => ['required', 'boolean'], 'old' => ['accepted']], ['code.*' => 'Type the six numbers that the patient tells you.', 'named.*' => 'Choose who takes it.', 'old.*' => 'Never give it to a child. Tick this first.']);
        app(DropDoor::class)->hand($request, $request->boolean('named'), $said['code']);

        return to_route('drop')->with('message', $this->done('Handed over. Thank you', 'The pharmacy and the doctor see it.'));
    }

    public function miss(Request $request): RedirectResponse
    {
        $said = $request->validate(['why' => ['required', Rule::in(array_keys(app(RepeatRules::class)->misses))]], ['why.*' => 'Choose what happened.']);
        app(DropDoor::class)->miss($request, $said['why']);

        return to_route('drop')->with('message', $this->done('Bring it back to the pharmacy', 'Leave it with nobody, not at the door and not with a neighbour.'));
    }

    public function close(Request $request): RedirectResponse
    {
        $request->session()->forget(['drop', 'drop_code']);

        return to_route('drop');
    }
}
