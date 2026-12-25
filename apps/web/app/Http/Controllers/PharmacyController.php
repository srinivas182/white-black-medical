<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Scripts\PharmacyDoor;
use App\Scripts\ScriptCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** The page for a pharmacist. Nobody is signed in: the code and the birth date open one prescription. */
final class PharmacyController extends Controller
{
    /** Out of the picture code. The code leaves the address at once. */
    public function scan(Request $request, string $code): RedirectResponse
    {
        $request->session()->forget('rx');
        $request->session()->flash('rx_code', ScriptCode::plain($code));

        return to_route('rx');
    }

    public function show(Request $request, PharmacyDoor $door): Response
    {
        $answer = Inertia::render('Rx', ['open' => $door->page($request), 'code' => $request->session()->get('rx_code', ''), 'who' => $request->session()->get('rx_who')])->toResponse($request);
        $answer->headers->set('X-Robots-Tag', 'noindex');
        $answer->headers->set('Referrer-Policy', 'no-referrer');
        $answer->headers->set('Cache-Control', 'no-store, private');

        return $answer;
    }

    public function open(Request $request, PharmacyDoor $door): RedirectResponse
    {
        $request->session()->reflash();
        $data = $request->validate(['code' => ['required', 'string', 'max:30'], 'born' => ['required', 'date_format:Y-m-d']], ['code.*' => 'Type the code from the paper or phone.', 'born.*' => 'Fill in the birth date of the patient.']);
        $request->session()->flash('rx_code', ScriptCode::plain($data['code']));
        $door->open($request, $data['code'], $data['born']);

        return to_route('rx');
    }

    public function give(Request $request, PharmacyDoor $door): RedirectResponse
    {
        $who = $this->who($request, ['registration' => ['required', 'string', 'min:4', 'max:30']]);
        $data = $request->validate(['item' => ['required', 'integer', 'min:0', 'max:20'], 'amount' => ['required', 'integer', 'min:1', 'max:9999'], 'note' => ['nullable', 'string', 'max:200'], 'key' => ['required', 'uuid'], 'real' => ['accepted']],
            ['amount.*' => 'Type how many you give, as a whole number.', 'note.*' => 'This is too long.', 'real.*' => 'Check that it is real first, and tick the box.']);
        $door->give($request, ['item' => (int) $data['item'], 'amount' => (int) $data['amount'], 'note' => trim($data['note'] ?? ''), 'key' => $data['key'], 'pharmacy' => $who['pharmacy'], 'pharmacist' => $who['pharmacist'], 'registration' => $who['registration']]);

        return to_route('rx')->with('message', $this->done('Written down', 'The doctor and the next pharmacy see it. The patient gets a message.'));
    }

    public function ask(Request $request, PharmacyDoor $door): RedirectResponse
    {
        $who = $this->who($request, ['phone' => ['required', 'string', 'regex:/^[0-9 +()-]{9,30}$/']]);
        $data = $request->validate(['words' => ['required', 'string', 'min:3', 'max:500'], 'key' => ['required', 'uuid']], ['words.*' => 'Write your question.']);
        $door->ask($request, ['words' => trim($data['words']), 'key' => $data['key'], 'pharmacy' => $who['pharmacy'], 'pharmacist' => $who['pharmacist'], 'phone' => $who['phone']]);

        return to_route('rx')->with('message', $this->done('Your question is with the doctor', 'The answer stands here when you open the code again. If it is urgent, call.'));
    }

    public function close(Request $request): RedirectResponse
    {
        $request->session()->forget(['rx', 'rx_code']);

        return to_route('rx');
    }

    /**
     * Typed once, and kept in this browser session only.
     *
     * @param  array<string, list<string>>  $more
     * @return array<string, string>
     */
    private function who(Request $request, array $more): array
    {
        $who = $request->validate(['pharmacy' => ['required', 'string', 'min:3', 'max:100'], 'pharmacist' => ['required', 'string', 'min:3', 'max:80'], ...$more],
            ['pharmacy.*' => 'Type the name and town of the pharmacy.', 'pharmacist.*' => 'Type your name.', 'registration.*' => 'Type your number at the Pharmacy Council.', 'phone.*' => 'Type a phone number for the doctor.']);
        $request->session()->put('rx_who', [...(array) $request->session()->get('rx_who', []), ...$who]);

        return array_map(trim(...), $who);
    }
}
