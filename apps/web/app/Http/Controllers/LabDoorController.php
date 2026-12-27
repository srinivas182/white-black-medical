<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controllers\Centre\CollectController;
use App\Lab\LabDoor;
use App\Lab\LabRules;
use App\Scripts\ScriptCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** The page for an outside laboratory. Nobody is signed in: the code on the paper opens one bag. */
final class LabDoorController extends Controller
{
    /** Out of the picture code. The code leaves the address at once, and a person still has to tap: a preview of a link opens nothing. */
    public function scan(Request $request, string $code): RedirectResponse
    {
        $request->session()->forget('lab');
        $request->session()->flash('lab_code', ScriptCode::plain($code));

        return to_route('lab');
    }

    public function show(Request $request, LabDoor $door): Response
    {
        $answer = Inertia::render('Lab', ['open' => $door->page($request), 'code' => $request->session()->get('lab_code', ''), 'who' => $request->session()->get('lab_who', '')])->toResponse($request);
        $answer->headers->set('X-Robots-Tag', 'noindex');
        $answer->headers->set('Referrer-Policy', 'no-referrer');
        $answer->headers->set('Cache-Control', 'no-store, private');

        return $answer;
    }

    public function open(Request $request, LabDoor $door): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:30']], ['code.*' => 'Type the code from the paper in the bag.']);
        $request->session()->flash('lab_code', ScriptCode::plain($data['code']));
        $door->open($request, $data['code']);

        return to_route('lab');
    }

    public function answer(Request $request, LabDoor $door, LabRules $rules): RedirectResponse
    {
        $who = $this->who($request);
        $said = $request->validate(['tube' => ['required', 'uuid'], 'to' => ['required', Rule::in(['here', 'refused', 'lost'])], 'refusal' => ['nullable', 'required_if:to,refused', Rule::in(array_keys($rules->refusals))], 'words' => ['nullable', 'string', 'max:200']], ['refusal.*' => 'Choose why.', 'words.*' => 'This is too long.']);
        $door->answer($request, $said['tube'], $said['to'], $said['refusal'] ?? '', str($said['words'] ?? '')->squish()->toString(), $who);

        return to_route('lab')->with('message', $this->done(['here' => 'Received', 'refused' => 'Refused', 'lost' => 'Not in the bag'][$said['to']], $said['to'] === 'here' ? 'The centre sees it now.' : 'The centre sees it now, and can take a new sample.'));
    }

    public function all(Request $request, LabDoor $door): RedirectResponse
    {
        $who = $this->who($request);
        $said = $request->validate(['counted' => ['required', 'integer', 'min:1', 'max:999']], ['counted.*' => 'Count the tubes in your hand.']);
        $door->all($request, (int) $said['counted'], $who);

        return to_route('lab')->with('message', $this->done('All received', 'The centre sees it now.'));
    }

    /** How warm is the box, when it arrives? */
    public function warm(Request $request, LabDoor $door): RedirectResponse
    {
        $who = $this->who($request);
        $said = $request->validate(CollectController::warmth(), CollectController::warmthWords());
        $door->warm($request, $who, CollectController::degrees($said), $said['no_temp'] ?? null, $said['key']);

        return to_route('lab')->with('message', $this->done('Written down', 'Now say which tubes are there.'));
    }

    public function close(Request $request): RedirectResponse
    {
        $request->session()->forget(['lab', 'lab_code']);

        return to_route('lab');
    }

    /** Typed once, and kept in this browser session only. */
    private function who(Request $request): string
    {
        $who = str((string) $request->validate(['who' => ['required', 'string', 'min:3', 'max:80']], ['who.*' => 'Type your name first.'])['who'])->squish()->toString();
        $request->session()->put('lab_who', $who);

        return $who;
    }
}
