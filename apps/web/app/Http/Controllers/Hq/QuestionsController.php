<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Ask\AskDesk;
use App\Ask\SiteAnswers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Questions without an answer, and the answers that HQ writes for them. */
final class QuestionsController extends HqController
{
    public function index(Request $request, AskDesk $desk, SiteAnswers $helper): Response
    {
        $this->allow($request, HqAbility::WriteWebsite);

        return Inertia::render('hq/Questions', [...$this->frame($request), 'page' => $desk->page($this->me($request)), 'helper' => $helper->page()]);
    }

    public function write(Request $request, AskDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::WriteWebsite);
        $said = $request->validate([
            'side' => ['required', Rule::in(AskDesk::SIDES)], 'question' => ['required', 'string', 'max:120'], 'answer' => ['required', 'string', 'max:500'], 'words' => ['nullable', 'string', 'max:200'],
            'web' => ['nullable', 'string', 'max:60', 'regex:~^/[a-z0-9/-]*$~'],
        ], ['side.*' => 'Choose who asks.', 'question.*' => 'Type the question, up to 120 letters.', 'answer.*' => 'Type the answer, up to 500 letters.', 'words.*' => 'Keep it under 200 letters.', 'web.*' => 'An address of ours, for example /prices.']);
        $desk->write(['side' => $said['side'], 'question' => trim($said['question']), 'answer' => trim($said['answer']), 'words' => trim($said['words'] ?? ''), 'web' => $said['web'] ?? ''], $this->me($request));

        return to_route('hq.questions')->with('message', $this->done('It waits for a second person', 'Everybody gets this answer when somebody else has agreed.'));
    }

    public function decide(Request $request, string $askanswer, AskDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::WriteWebsite);
        $yes = (bool) $request->validate(['yes' => ['required', 'boolean']])['yes'];
        $desk->decide($askanswer, $yes, $this->me($request));

        return to_route('hq.questions')->with('message', $yes ? $this->done('The answer counts', 'It shows within five minutes at the latest.') : $this->done('The answer is gone', 'Nobody sees it any more.'));
    }

    public function forget(Request $request, AskDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::WriteWebsite);
        $said = $request->validate(['side' => ['required', Rule::in(AskDesk::SIDES)], 'words' => ['required', 'string', 'max:120']]);
        $desk->forgetMiss($said['side'], $said['words']);

        return to_route('hq.questions')->with('message', $this->done('It is off the list', 'It comes back when somebody asks it again.'));
    }
}
