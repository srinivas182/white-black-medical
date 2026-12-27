<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Collecting\CarryDoor;
use App\Http\Controllers\Centre\CollectController;
use App\Scripts\ScriptCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** For a courier: the code on the outside of the bag. */
final class CarryController extends Controller
{
    /** The code leaves the address at once. */
    public function scan(Request $request, string $code): RedirectResponse
    {
        $request->session()->forget('carry');
        $request->session()->flash('carry_code', ScriptCode::plain($code));

        return to_route('carry');
    }

    public function show(Request $request): Response
    {
        $answer = Inertia::render('Carry', ['open' => app(CarryDoor::class)->page($request), 'code' => $request->session()->get('carry_code', ''), 'who' => $request->session()->get('carry_who', '')])->toResponse($request);
        $answer->headers->set('X-Robots-Tag', 'noindex');
        $answer->headers->set('Referrer-Policy', 'no-referrer');
        $answer->headers->set('Cache-Control', 'no-store, private');

        return $answer;
    }

    public function open(Request $request): RedirectResponse
    {
        $said = $request->validate(['code' => ['required', 'string', 'max:30']], ['code.*' => 'Type the code from the outside of the bag.']);
        $request->session()->flash('carry_code', ScriptCode::plain($said['code']));
        app(CarryDoor::class)->open($request, $said['code']);

        return to_route('carry');
    }

    public function take(Request $request): RedirectResponse
    {
        return $this->hand($request, 'carry', 'Written down', 'You have the bag now. Come back here when you give it away.');
    }

    public function give(Request $request): RedirectResponse
    {
        return $this->hand($request, 'lab', 'Written down. Thank you', 'The centre sees who has it now.');
    }

    public function close(Request $request): RedirectResponse
    {
        $request->session()->forget(['carry', 'carry_code']);

        return to_route('carry');
    }

    /** @param  'carry'|'lab'  $step */
    private function hand(Request $request, string $step, string $title, string $text): RedirectResponse
    {
        $said = $request->validate([...CollectController::warmth(), 'who' => ['required', 'string', 'min:3', 'max:80']], ['who.*' => $step === 'lab' ? 'Write who took it.' : 'Type your name.', ...CollectController::warmthWords()]);
        $who = str($said['who'])->squish()->toString();
        $step === 'carry' && $request->session()->put('carry_who', $who);
        app(CarryDoor::class)->hand($request, $step, $who, CollectController::degrees($said), $said['no_temp'] ?? null, $said['key']);

        return to_route('carry')->with('message', $this->done($title, $text));
    }
}
