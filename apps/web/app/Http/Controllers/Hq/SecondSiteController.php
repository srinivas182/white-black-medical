<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\SecondSite\SiteReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Shows and writes down. The switch itself is a command on the second site, never a button. */
final class SecondSiteController extends HqController
{
    public function index(Request $request, SiteReport $report): Response
    {
        $this->allow($request, HqAbility::KeepRunning);

        return Inertia::render('hq/SecondSite', [...$this->frame($request), 'page' => $report->page($this->me($request))]);
    }

    public function practised(Request $request, SiteReport $report): RedirectResponse
    {
        $this->allow($request, HqAbility::KeepRunning);
        /** @var array{day: string, minutes: string|float, lost?: ?string, ok: bool, real: bool, words: string, key: string} $data */
        $data = $request->validate(['day' => ['required', 'date_format:Y-m-d'], 'minutes' => ['required', 'numeric', 'min:0.1', 'max:10000'], 'lost' => ['nullable', 'integer', 'min:0', 'max:1000000'], 'ok' => ['required', 'boolean'], 'real' => ['required', 'boolean'], 'words' => ['required', 'string', 'min:10', 'max:300'], 'key' => ['required', 'uuid']],
            ['day.*' => 'Choose the day.', 'minutes.*' => 'Type the minutes, for example 4 or 3.5.', 'lost.*' => 'Type a number, or leave it empty.', 'ok.*' => 'Did it work?', 'real.*' => 'Where was it?', 'words.*' => 'Say in a sentence what went well and what did not.']);
        $report->practised([...$data, 'minutes' => (float) $data['minutes'], 'lost' => isset($data['lost']) ? (int) $data['lost'] : null, 'words' => trim($data['words'])], $this->me($request));

        return $this->back('Written down', 'The next one is due in 90 days.');
    }

    private function back(string $title, string $text): RedirectResponse
    {
        return back()->with('message', ['kind' => 'done', 'title' => $title, 'text' => $text]);
    }
}
