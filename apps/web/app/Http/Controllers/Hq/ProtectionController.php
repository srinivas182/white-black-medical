<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Country\Country;
use App\Protection\Protection;
use App\Protection\ProtectionReport;
use App\Protection\ProtectionRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** For the person of HQ who looks after compliance and privacy. */
final class ProtectionController extends HqController
{
    public function index(Request $request, Protection $protection, ProtectionReport $report): Response
    {
        $this->may($request, $protection);

        return Inertia::render('hq/Protection', [...$this->frame($request), ...$report->page($request), 'mayEnd' => $this->me($request)->may(HqAbility::ManageSettings), 'myself' => $this->me($request)->id]);
    }

    public function write(Request $request, Protection $protection): RedirectResponse
    {
        $this->may($request, $protection);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'], 'words' => ['required', 'string', 'min:10', 'max:4000'], 'whose' => ['required', Rule::in(['centres', 'own', 'both'])],
            'day' => ['required', 'date_format:Y-m-d'], 'time' => ['required', 'date_format:H:i'], 'key' => ['required', 'uuid'],
        ], ['title.*' => 'Type a short title.', 'words.*' => 'Say in one or two sentences what happened.', 'whose.*' => 'Choose whose data it is.', 'day.*' => 'Choose the day.', 'time.*' => 'Type the time, for example 14:30.']);
        $found = Carbon::createFromFormat('Y-m-d H:i', "{$data['day']} {$data['time']}", Country::zone()) ?? abort(422);

        if ($found->isFuture() || $found->isBefore(now()->subYears(2))) {
            return back()->withErrors(['day' => $found->isFuture() ? 'This time is still to come.' : 'This is more than two years ago.']);
        }

        $protection->write(trim($data['title']), trim($data['words']), $data['whose'], $found->utc(), $data['key'], $this->me($request));

        return to_route('hq.protection')->with('message', $this->done('The breach is written down', 'Start with the first step.'));
    }

    public function step(Request $request, string $breach, string $step, Protection $protection): RedirectResponse
    {
        $this->may($request, $protection);
        $data = $request->validate(['words' => ['required', 'string', 'min:3', 'max:2000'], 'skipped' => ['required', 'boolean']], ['words.*' => $request->boolean('skipped') ? 'Say why it is not needed.' : 'Say what was done.']);
        $protection->step($breach, $step, (bool) $data['skipped'], trim($data['words']), $this->me($request));

        return to_route('hq.protection')->with('message', $this->done($data['skipped'] ? 'Written down as not needed' : 'The step is done', 'It has your name and the time.'));
    }

    public function drill(Request $request, Protection $protection, ProtectionRules $rules): RedirectResponse
    {
        $this->may($request, $protection);
        $data = $request->validate([
            'kind' => ['required', Rule::in($rules->byHand())], 'day' => ['required', 'date_format:Y-m-d', 'after:'.now()->subYears(2)->toDateString()], 'ok' => ['required', 'boolean'],
            'minutes' => ['required', 'integer', 'min:1', 'max:20000'], 'words' => ['required', 'string', 'min:3', 'max:2000'], 'key' => ['required', 'uuid'],
        ], ['day.*' => 'Choose the day it was done.', 'minutes.*' => 'Type how many minutes it took.', 'words.*' => 'Say what you saw, and what has to change.', 'ok.*' => 'Choose if it went well.']);

        if ($data['day'] > now(Country::zone())->toDateString()) {
            return back()->withErrors(['day' => 'This day is still to come.']);
        }

        $protection->drill($data['kind'], $data['day'], (bool) $data['ok'], (int) $data['minutes'], trim($data['words']), $data['key'], $this->me($request));

        return to_route('hq.protection')->with('message', $this->done('The practice is written down', $data['ok'] ? 'You see here when it is time again.' : 'It stays open until it went well.'));
    }

    public function end(Request $request, string $member, Protection $protection): RedirectResponse
    {
        $this->may($request, $protection);
        $this->allow($request, HqAbility::ManageSettings);
        $why = trim($request->validate(['why' => ['required', 'string', 'min:3', 'max:200']], ['why.*' => 'Say why, for example: works somewhere else now.'])['why']);
        $protection->endAccess($member, $why, $this->me($request));

        return to_route('hq.protection')->with('message', $this->done('This person cannot come in any more', 'All open sessions have ended too.'));
    }

    private function may(Request $request, Protection $protection): void
    {
        $this->allow($request, HqAbility::HandleSafety);
        abort_unless($protection->on(), 404);
    }
}
