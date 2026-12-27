<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Repeats\RepeatRules;
use App\Scripts\PharmacyDoor;
use App\Scripts\ScriptCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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

    /** Made ready for the patient. It does not count as given yet. */
    public function ready(Request $request, PharmacyDoor $door): RedirectResponse
    {
        $who = $this->who($request, ['registration' => ['required', 'string', 'min:4', 'max:30'], 'phone' => ['required', 'string', 'regex:/^[0-9 +()-]{9,30}$/']]);
        $data = $request->validate(['amounts' => ['required', 'array', 'max:20'], 'amounts.*' => ['nullable', 'integer', 'min:0', 'max:9999'], 'note' => ['nullable', 'string', 'max:200'], 'cold' => ['boolean'], 'key' => ['required', 'uuid'], 'real' => ['accepted']],
            ['amounts.*' => 'Type how many, as a whole number.', 'note.*' => 'This is too long.', 'real.*' => 'Check that it is real first, and tick the box.']);
        $amounts = [];

        foreach ($data['amounts'] as $line => $amount) {
            $amounts[(int) $line] = (int) $amount;
        }

        $door->ready($request, $amounts, ['pharmacy' => $who['pharmacy'], 'pharmacist' => $who['pharmacist'], 'registration' => $who['registration'], 'phone' => $who['phone'], 'note' => str($data['note'] ?? '')->squish()->toString()], $request->boolean('cold'), $data['key']);

        return to_route('rx')->with('message', $this->done('Ready for the patient', 'The patient gets a message with a code of six numbers. Nobody else sees that code.'));
    }

    public function send(Request $request, PharmacyDoor $door): RedirectResponse
    {
        $data = $request->validate(['bringer' => ['required', 'string', 'min:3', 'max:80'], 'kind' => ['required', Rule::in(array_keys(app(RepeatRules::class)->bringers))], 'leaflet' => ['accepted'], 'cold' => ['boolean']],
            ['bringer.*' => 'Type the name of who brings it. The patient reads it.', 'kind.*' => 'Choose who brings it.', 'leaflet.*' => 'The rules ask for this. Put it in, and tick the box.']);
        $door->send($request, ['name' => str($data['bringer'])->squish()->toString(), 'kind' => $data['kind']], $request->boolean('cold'));

        return to_route('rx')->with('message', $this->done('On the way', 'Put the label on the outside. The patient knows who comes.'));
    }

    public function hand(Request $request, PharmacyDoor $door): RedirectResponse
    {
        $data = $request->validate(['named' => ['required', 'boolean'], 'code' => ['nullable', 'required_without:no_code', 'digits:6'], 'no_code' => ['nullable', 'string', 'min:5', 'max:200'], 'by' => ['required', 'string', 'min:3', 'max:80']],
            ['named.*' => 'Choose who takes it.', 'code.*' => 'Type the six numbers of the patient.', 'no_code.*' => 'Write why there is no code, and which ID you saw.', 'by.*' => 'Type your name.']);
        $door->hand($request, $request->boolean('named'), $data['code'] ?? '', str($data['no_code'] ?? '')->squish()->toString(), str($data['by'])->squish()->toString());

        return to_route('rx')->with('message', $this->done('Handed over', 'Now it counts as given. The patient gets a message.'));
    }

    public function back(Request $request, PharmacyDoor $door): RedirectResponse
    {
        $data = $request->validate(['why' => ['required', 'string', 'min:3', 'max:200'], 'by' => ['required', 'string', 'min:3', 'max:80']], ['why.*' => 'Write why in a few words.', 'by.*' => 'Type your name.']);
        $door->back($request, str($data['why'])->squish()->toString(), str($data['by'])->squish()->toString());

        return to_route('rx')->with('message', $this->done('Written down', 'Nothing of it counts as given. The patient can still get it, also from another pharmacy.'));
    }

    public function receiver(Request $request, PharmacyDoor $door): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'min:3', 'max:80'], 'written' => ['accepted'], 'by' => ['required', 'string', 'min:3', 'max:80']], ['name.*' => 'Type the name.', 'written.*' => 'You need the yes of the patient in writing.', 'by.*' => 'Type your name.']);
        $door->receiver($request, str($data['name'])->squish()->toString(), str($data['by'])->squish()->toString());

        return to_route('rx')->with('message', $this->done('Written down', 'This person may take it too, with the code.'));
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
