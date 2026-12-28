<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Centres\StaffMember;
use App\Teaching\ChampionDesk;
use App\Teaching\TeachDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Short lessons about the program, answers, and the champion. For everybody of the team, about the own work only. */
final class TeachController extends CentreController
{
    public function index(Request $request): Response
    {
        return Inertia::render('centre/Learn', [...$this->frame($request), 'page' => $this->desk($request)->page($this->centre($request), $this->me($request)), 'open' => $request->string('open')->limit(30, '')->toString()]);
    }

    public function learn(Request $request): RedirectResponse
    {
        $data = $request->validate(['step' => ['required', 'string', 'max:20'], 'answer' => ['required', 'integer', 'between:0,9']], ['answer.*' => 'Choose one.']);
        $desk = $this->desk($request);
        $desk->learn($this->centre($request), $this->me($request), $data['step'], (int) $data['answer']) || throw ValidationException::withMessages(['answer' => 'Not this one. Read it once more, and try again. Nobody sees this.']);
        $desk->count($this->centre($request));

        return back()->with('message', $this->done('That is right', 'It stands on your list as done.'));
    }

    public function vote(Request $request): RedirectResponse
    {
        $data = $request->validate(['article' => ['required', 'string', 'max:20'], 'helped' => ['required', 'boolean']]);
        $this->desk($request)->vote($this->centre($request), $this->me($request), $data['article'], (bool) $data['helped']);

        return back()->with('message', $this->done('Thank you', $data['helped'] ? 'We count how many say yes, not who.' : 'We count how many say no, not who. You can ask a person in Help.'));
    }

    public function missed(Request $request): RedirectResponse
    {
        $data = $request->validate(['words' => ['required', 'string', 'max:60']], ['words.*' => 'Write what you looked for.']);
        $this->desk($request)->missed($this->me($request), $data['words']);

        return back()->with('message', $this->done('Thank you', 'HQ sees these words only when several people in several centres look for the same.'));
    }

    public function ask(Request $request, ChampionDesk $champions): RedirectResponse
    {
        $this->desk($request);
        $data = $request->validate(['person' => ['required', 'uuid']], ['person.*' => 'Choose somebody.']);
        $of = StaffMember::query()->whereKey($data['person'])->firstOrFail();
        $champions->ask($of, $this->me($request));

        return back()->with('message', $this->done("{$of->name} is asked", 'It stands on My day of this person, who can say yes or no.'));
    }

    public function answer(Request $request, ChampionDesk $champions): RedirectResponse
    {
        $this->desk($request);
        $data = $request->validate(['yes' => ['required', 'boolean']]);
        $champions->answer((bool) $data['yes'], $this->me($request));

        return to_route('centre.learn')->with('message', $data['yes'] ? $this->done('You are the champion', 'HQ sees your name and your centre now. You can stop at any time.') : $this->done('You said no', 'That is fine. HQ does not learn of it.'));
    }

    public function stop(Request $request, ChampionDesk $champions): RedirectResponse
    {
        $this->desk($request);
        $champions->stop($this->me($request));

        return back()->with('message', $this->done('It is ended', 'HQ does not see the name any more.'));
    }

    private function desk(Request $request): TeachDesk
    {
        $desk = app(TeachDesk::class);
        abort_unless($desk->on($this->centre($request)), 404);

        return $desk;
    }
}
