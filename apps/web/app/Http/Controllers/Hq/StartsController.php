<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Centres\Centre;
use App\Start\StartReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Which new centres stand still. HQ sees a step and a number, never what is inside. */
final class StartsController extends HqController
{
    public function index(Request $request, StartReport $report): Response
    {
        $this->allow($request, HqAbility::OpenCentres);

        return Inertia::render('hq/Starts', [...$this->frame($request), 'board' => $report->board()]);
    }

    public function note(Request $request, string $centre, StartReport $report): RedirectResponse
    {
        $this->allow($request, HqAbility::OpenCentres);
        $said = $request->validate(['note' => ['nullable', 'string', 'max:300'], 'next' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today']], ['note.*' => 'Keep it under 300 letters.', 'next.*' => 'Choose a day from today on.']);
        $report->note(Centre::query()->where('status', 'active')->findOrFail($centre), str($said['note'] ?? '')->squish()->toString(), $said['next'] ?? null, $this->me($request)->name);

        return to_route('hq.starts')->with('message', $this->done('Written down', isset($said['next']) ? 'The centre comes up again on that day.' : 'Everybody of HQ who helps new centres sees it.'));
    }
}
