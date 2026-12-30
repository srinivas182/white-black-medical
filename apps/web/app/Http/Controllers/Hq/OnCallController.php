<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Failures\NightDesk;
use App\Watch\AlarmDesk;
use App\Watch\WatchReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** What is broken, who has it, and who is called next. */
final class OnCallController extends HqController
{
    public function index(Request $request, WatchReport $report): Response
    {
        $this->allow($request, HqAbility::KeepRunning);

        return Inertia::render('hq/OnCall', [...$this->frame($request), 'page' => $report->page($this->me($request))]);
    }

    public function take(Request $request, string $alarm, AlarmDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::KeepRunning);
        $taken = $desk->take($alarm, $this->me($request));

        return $taken->kind === 'test' ? $this->back('We can reach you', 'The test is over.') : $this->back('You have it', 'Nobody else is called now. Follow the steps, and write down what you find.');
    }

    public function note(Request $request, string $alarm, AlarmDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::KeepRunning);
        $desk->note($alarm, $this->words($request, 3), $this->me($request));

        return $this->back('Written down', 'Everybody who is on call can read it.');
    }

    public function explain(Request $request, string $alarm, AlarmDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::KeepRunning);
        $desk->explain($alarm, $this->words($request, 10), $this->me($request));

        return $this->back('Thank you', 'The next person who has this finds your words.');
    }

    /** Only for the call of a hospital. */
    public function over(Request $request, string $alarm, NightDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::KeepRunning);
        $desk->overByHq($alarm, $this->words($request, 10), $this->me($request));

        return $this->back('It is over', 'The hospital reads your words.');
    }

    public function test(Request $request, AlarmDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::KeepRunning);
        $desk->test($this->me($request));

        return $this->back('The test alarm is on its way', 'It is over when somebody taps I take it.');
    }

    public function plan(Request $request, string $week, AlarmDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleUpdates);
        $data = $request->validate(['first' => ['required', 'uuid'], 'second' => ['nullable', 'uuid']], ['first.*' => 'Choose who is called first.', 'second.*' => 'Choose a person from the list.']);
        $desk->plan($week, $data['first'], $data['second'] ?? null, $this->me($request));

        return $this->back('Planned', 'The week changes on Monday at 08:00.');
    }

    private function words(Request $request, int $least): string
    {
        return trim($request->validate(['words' => ['required', 'string', "min:{$least}", 'max:500']], ['words.max' => 'Not more than 500 letters.', 'words.*' => $least > 3 ? 'Say in a sentence what it was, and what helped.' : 'Write a few words.'])['words']);
    }

    private function back(string $title, string $text): RedirectResponse
    {
        return to_route('hq.on-call')->with('message', $this->done($title, $text));
    }
}
