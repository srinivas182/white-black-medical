<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Trips\Cards;
use App\Trips\TripRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The emergency card of a patient. Website and app. */
final class CardController extends Controller
{
    public function index(Request $request, Cards $cards): Response|JsonResponse
    {
        abort_unless($cards->on(), 404);
        $page = $cards->page($this->account($request));

        return $request->is('api/*') ? $this->json($request, $cards) : Inertia::render('me/Emergency', ['mine' => $page]);
    }

    public function store(Request $request, Cards $cards, TripRules $rules): RedirectResponse|JsonResponse
    {
        abort_unless($cards->on(), 404);
        $line = ['string', 'min:1', 'max:100'];
        $most = ['present', 'array', "max:{$rules->number('mostRows')}"];
        $said = $request->validate([
            'allergies' => $most, 'allergies.*' => $line, 'medicines' => $most, 'medicines.*' => $line, 'illnesses' => $most, 'illnesses.*' => $line, 'more' => ['nullable', 'string', 'max:300'],
            'contacts' => ['present', 'array', "max:{$rules->number('mostContacts')}"], 'contacts.*.name' => ['required', 'string', 'max:80'], 'contacts.*.who' => ['nullable', 'string', 'max:40'], 'contacts.*.phone' => ['required', 'string', 'min:6', 'max:25', 'regex:/^[0-9+() \-]+$/'],
            'paper' => ['boolean'], 'yes' => ['accepted'], 'asked' => ['boolean'],
        ], ['allergies.*' => 'Write short lines, at most 12.', 'medicines.*' => 'Write short lines, at most 12.', 'illnesses.*' => 'Write short lines, at most 12.', 'more.*' => 'Use at most 300 letters.', 'contacts.*.name.*' => 'Write the name.', 'contacts.*.phone.*' => 'Write a phone number that works.', 'yes.*' => 'Read the four points and tick them.']);
        $clean = fn (string $k): array => array_values(array_unique(array_map(fn (string $l): string => str($l)->squish()->toString(), $said[$k])));
        $cards->save($this->account($request), $this->named($request, 'person'), [
            'allergies' => $clean('allergies'), 'medicines' => $clean('medicines'), 'illnesses' => $clean('illnesses'), 'more' => trim($said['more'] ?? ''),
            'contacts' => array_values(array_map(fn (array $c): array => ['name' => trim($c['name']), 'who' => trim($c['who'] ?? ''), 'phone' => trim($c['phone'])], $said['contacts'])), 'paper' => $request->boolean('paper'),
        ], $request->boolean('asked'));

        return $this->answer($request, $cards, 'The card is ready', 'Print it, or keep a picture of it on your phone. A crew needs the number.');
    }

    public function number(Request $request, Cards $cards): RedirectResponse|JsonResponse
    {
        $cards->renew($this->account($request), $this->named($request, 'person'));

        return $this->answer($request, $cards, 'The card has a new number', 'The old one opens nothing any more. Throw old papers away.');
    }

    /** Also when the function was taken back: a no always works. */
    public function off(Request $request, Cards $cards): RedirectResponse|JsonResponse
    {
        $cards->off($this->account($request), $this->named($request, 'person'));

        return $this->answer($request, $cards, 'The card is deleted', 'Nobody can open it any more. A paper with your words still says them.');
    }

    private function answer(Request $request, Cards $cards, string $title, string $text): RedirectResponse|JsonResponse
    {
        return $request->is('api/*') ? $this->json($request, $cards) : ($cards->on() ? to_route('me.emergency') : to_route('me'))->with('message', $this->done($title, $text));
    }

    private function json(Request $request, Cards $cards): JsonResponse
    {
        return response()->json(['mine' => $cards->page($this->account($request))])->header('Cache-Control', 'no-store, private');
    }
}
