<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\ResultWatch\ResultWatch;
use App\ResultWatch\ResultWatchReport;
use App\ResultWatch\ResultWatchRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Results for everyone: who has which function, what holds a centre back, and if the next ones may get it. */
final class ResultWatchController extends HqController
{
    public function index(Request $request): Response
    {
        $me = $this->me($request);
        abort_unless($me->may(HqAbility::HandleUpdates) || $me->may(HqAbility::CheckWords), 403);

        return Inertia::render('hq/Results', [...$this->frame($request), 'page' => app(ResultWatchReport::class)->page($me->may(HqAbility::ManageSettings), $me->may(HqAbility::HandleUpdates))]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->allow($request, HqAbility::ManageSettings);
        $said = $request->validate(['key' => ['required', Rule::in(array_keys(app(ResultWatchRules::class)->numbers))], 'value' => ['nullable', 'integer', 'between:0,100'], 'source' => ['required', 'string', 'min:5', 'max:200']], ['value.*' => 'Type a whole number from 0 to 100.', 'source.*' => 'Say who decided it, and when.']);
        app(ResultWatch::class)->set($said['key'], isset($said['value']) ? (int) $said['value'] : null, str($said['source'])->squish()->toString(), $this->me($request));

        return back()->with('message', $this->done('Written down', 'It counts for the next step at once.'));
    }
}
