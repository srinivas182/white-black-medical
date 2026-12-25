<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Centres\Centre;
use App\Refusal;
use App\Talks\TalkDesk;
use App\Talks\TalkDoor;
use App\Talks\TalkGuest;
use App\Talks\TalkReport;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** The page for a doctor elsewhere. No account: link, registration number and a code open one question. */
final class AdviceController extends Controller
{
    use PassesNotes {
        photo as private photoAnswer;
    }

    /** The code leaves the address at once. */
    public function enter(Request $request, string $code): RedirectResponse
    {
        $this->door()->enter($request, $code);

        return to_route('advice');
    }

    public function show(Request $request): Response
    {
        $page = $this->door()->inside($request, fn (TalkGuest $guest, Centre $centre): array => app(TalkReport::class)->outside($guest, $centre));
        $step = $this->door()->step($request);
        $answer = Inertia::render('Advice', ['step' => $page === null && $step === 'open' ? 'none' : $step, 'page' => $page, 'to' => $request->session()->get('talk.to'), 'test' => $request->session()->get('talk_test')])->toResponse($request);

        return $this->quiet($answer);
    }

    public function number(Request $request): RedirectResponse
    {
        $data = $request->validate(['number' => ['required', 'string', 'max:30']], ['number.*' => 'Type your registration number.']);
        $request->session()->flash('talk_test', $this->door()->number($request, $data['number'])['test']);

        return to_route('advice');
    }

    public function code(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']], ['code.*' => 'Type the 6 numbers from the message.']);
        $this->door()->code($request, $data['code']);

        return to_route('advice');
    }

    public function say(Request $request): RedirectResponse
    {
        $data = $request->validate(['words' => ['required', 'string', 'max:2000'], 'key' => ['required', 'uuid']], ['words.*' => 'Write your question.']);
        $this->inside($request, function (TalkGuest $guest) use ($data): void {
            $guest->talk->lines()->where('key', $data['key'])->exists() || app(TalkDesk::class)->line($guest->talk, 'words', trim($data['words']), $data['key'], null, $guest);
        });

        return to_route('advice');
    }

    public function advise(Request $request): RedirectResponse
    {
        $data = $request->validate(['words' => ['required', 'string', 'min:5', 'max:4000'], 'read' => ['accepted'], 'key' => ['required', 'uuid']], ['words.*' => 'Write your advice.', 'read.*' => 'Read the four points and tick them.']);
        $this->inside($request, fn (TalkGuest $guest) => app(TalkDesk::class)->advise($guest->talk, trim($data['words']), $data['key'], $guest));

        return to_route('advice')->with('message', $this->done('Thank you. Your advice is signed', 'It stands in the file with your name and number. Keep a copy for your own records.'));
    }

    public function decline(Request $request): RedirectResponse
    {
        $this->inside($request, fn (TalkGuest $guest) => app(TalkDesk::class)->decline($guest->talk, $guest));
        $request->session()->forget('talk');

        return to_route('advice')->with('message', $this->done('Thank you for the answer', 'The doctor asks somebody else.'));
    }

    public function photo(Request $request, string $line): Response
    {
        return $this->photoAnswer($request, $this->inside($request, fn (TalkGuest $guest): string => app(TalkDesk::class)->photo($guest->talk, $line)));
    }

    public function close(Request $request): RedirectResponse
    {
        $request->session()->forget('talk');

        return to_route('advice');
    }

    /**
     * @template T
     *
     * @param  Closure(TalkGuest, Centre): T  $work
     * @return T
     */
    private function inside(Request $request, Closure $work): mixed
    {
        // In a list, because a step without an answer is not the same as a closed door.
        $done = $this->door()->inside($request, fn (TalkGuest $guest, Centre $centre): array => [$work($guest, $centre)]) ?? throw new Refusal('This page was open for too long, or the question is finished. Open the link again.');

        return $done[0];
    }

    private function quiet(Response $answer): Response
    {
        $answer->headers->set('X-Robots-Tag', 'noindex');
        $answer->headers->set('Referrer-Policy', 'no-referrer');
        $answer->headers->set('Cache-Control', 'no-store, private');

        return $answer;
    }

    private function door(): TalkDoor
    {
        return app(TalkDoor::class);
    }
}
