<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Http\Controllers\ReviewerController;
use App\SafetyReview\ReviewDesk;
use App\SafetyReview\ReviewPages;
use App\SafetyReview\ReviewRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Somebody from outside looks, we repair, and somebody else says that it is good. Of HQ, for the whole program, so it has no switch. */
final class SafetyReviewController extends HqController
{
    public function index(Request $request): Response
    {
        $this->allow($request, HqAbility::HandleSafety);

        return Inertia::render('hq/SafetyReview', [...$this->frame($request), 'page' => app(ReviewPages::class)->page($this->me($request)), 'invited' => $request->session()->get('reviewer_door')]);
    }

    public function invite(Request $request, ReviewDesk $desk, ReviewRules $rules): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleSafety);
        $said = $request->validate([
            'kind' => ['required', Rule::in(array_keys($rules->kinds))], 'name' => ['required', 'string', 'min:3', 'max:80'], 'company' => ['required', 'string', 'min:2', 'max:100'], 'work' => ['required', 'string', 'min:5', 'max:200'], 'scope' => ['required', 'string', 'min:10', 'max:1000'], 'days' => ['required', 'integer', Rule::in($rules->days)], 'outside' => ['accepted'],
        ], ['kind.*' => 'Choose what this person looks at.', 'name.*' => 'Type the first and last name.', 'company.*' => 'Type where this person works.', 'work.*' => 'Say why this person can judge it.', 'scope.*' => 'Say what to look at, and where the test system is.', 'days.*' => 'Choose how long.', 'outside.*' => 'Only somebody who does not work for us and has not built it. Tick it, if that is true.']);
        $door = $desk->invite(['kind' => $said['kind'], 'name' => str($said['name'])->squish()->toString(), 'company' => str($said['company'])->squish()->toString(), 'work' => str($said['work'])->squish()->toString(), 'scope' => trim($said['scope']), 'days' => (int) $said['days']], $this->me($request));

        return to_route('hq.safety-review')->with('reviewer_door', $door)->with('message', $this->done('The page is open', 'Send the link, and tell the code another way.'));
    }

    public function stop(Request $request, ReviewDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleSafety);
        $desk->stop($this->named($request, 'safetyreview'), $this->me($request));

        return back()->with('message', $this->done('Closed', 'What this person has found stays.'));
    }

    public function found(Request $request, ReviewDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleSafety);
        $desk->found(ReviewerController::point($request), $this->me($request));

        return to_route('hq.safety-review')->with('message', $this->done('Written down', 'Nobody can change it or take it away.'));
    }

    public function step(Request $request, string $reviewpoint, string $step, ReviewDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleSafety);
        $said = $request->validate(['words' => ['required', 'string', 'min:10', 'max:2000'], 'key' => ['required', 'uuid'], 'proof' => [Rule::requiredIf($step === 'fixed'), 'nullable', 'string', 'min:3', 'max:500'], 'until' => [Rule::requiredIf($step === 'keep'), 'nullable', 'date_format:Y-m-d'], 'good' => [Rule::requiredIf($step === 'judge'), 'nullable', 'boolean']],
            ['words.*' => 'Say it in a sentence or two.', 'proof.*' => 'Say what shows it, for example the name of a test.', 'until.*' => 'Choose until when.', 'good.*' => 'Choose one.']);
        [$words, $me] = [trim($said['words']), $this->me($request)];
        match ($step) {
            'fixed' => $desk->fixed($reviewpoint, $words, trim((string) ($said['proof'] ?? '')), $said['key'], $me), 'keep' => $desk->keep($reviewpoint, $words, (string) ($said['until'] ?? ''), $said['key'], $me), default => $desk->judge($reviewpoint, $request->boolean('good'), $words, $said['key'], $me),
        };

        return back()->with('message', $this->done('Written down', $step === 'fixed' ? 'Now somebody else looks if it is good.' : 'It has your name and the time.'));
    }
}
