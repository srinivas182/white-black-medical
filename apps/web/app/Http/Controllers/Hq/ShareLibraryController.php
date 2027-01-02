<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Agents\Agents;
use App\Agents\ShareLibrary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** HQ looks after the posts that agents send. One person writes, another one agrees. */
final class ShareLibraryController extends HqController
{
    public function index(Request $request, ShareLibrary $library): Response
    {
        $this->open($request);
        $kind = $request->query('for');
        $kind = is_string($kind) && in_array($kind, array_column($library->kinds(), 'key'), true) ? $kind : 'everybody';

        return Inertia::render('hq/ShareLibrary', [...$this->frame($request), 'page' => $library->desk($kind, $this->me($request))]);
    }

    public function store(Request $request, ShareLibrary $library): RedirectResponse
    {
        $this->open($request);
        $most = ShareLibrary::book()['most'];
        $request->merge(['tag' => '#'.ltrim($request->string('tag')->trim()->toString(), '#')]);
        $said = $request->validate([
            'key' => ['nullable', 'string', 'regex:/^[a-z0-9-]{3,40}$/'], 'for' => ['required', 'string', 'max:20'], 'title' => ['required', 'string', "max:{$most['title']}"], 'text' => ['exclude_if:kind,tips', 'required', 'string', "max:{$most['text']}"],
            'ask' => ['required', 'string', "max:{$most['ask']}"], 'tag' => ['required', 'regex:/^#[\p{L}\p{N}_]{2,39}$/u'],
            'kind' => ['required', Rule::in(['challenge', 'solution', 'tips'])], 'look' => ['required', 'string', 'regex:/^[a-z]{3,10}$/'], 'things' => ['present', 'array', 'max:2'], 'things.*' => ['string', 'regex:/^[a-z]{3,12}$/'],
            'photo' => ['sometimes', Rule::in(['none', ...ShareLibrary::photos()])],
            'tips' => ['exclude_unless:kind,tips', 'required', 'array', 'size:3'], 'tips.*' => ['exclude_unless:kind,tips', 'required', 'string', "max:{$most['tip']}"],
        ], ['kind.*' => 'Choose what it is.', 'photo.*' => 'Choose a photo, or take a drawing.', 'tips.*' => 'Write three tips.', 'tips.*.*' => "Write three tips of up to {$most['tip']} letters.", 'title.*' => "Type a headline of up to {$most['title']} letters.", 'text.*' => "Type up to {$most['text']} letters.", 'ask.*' => 'End with a question, so people answer.', 'tag.*' => 'One word without spaces, for example #NurseLife.']);
        $library->write($said['key'] ?? null, $said['for'], ['kind' => $said['kind'], 'title' => trim($said['title']), 'text' => trim($said['text'] ?? ''), 'ask' => trim($said['ask']), 'tag' => $said['tag'], 'look' => $said['look'], 'things' => array_values($said['things']), 'tips' => array_values(array_map(trim(...), $said['tips'] ?? [])), 'photo' => $said['photo'] ?? ''], false, $this->me($request));

        return $this->to($said['for'], 'It waits for a second person', 'Agents see it when somebody else of HQ has agreed.');
    }

    public function turn(Request $request, string $post, ShareLibrary $library): RedirectResponse
    {
        $this->open($request);
        $hidden = $request->validate(['hidden' => ['required', 'boolean']])['hidden'];
        $library->turn($post, (bool) $hidden, $this->me($request));

        return back()->with('message', $this->done('It waits for a second person', $hidden ? 'Agents see it until somebody else has agreed.' : 'It comes back when somebody else has agreed.'));
    }

    public function decide(Request $request, string $sharepost, ShareLibrary $library): RedirectResponse
    {
        $this->open($request);
        $yes = (bool) $request->validate(['yes' => ['required', 'boolean']])['yes'];
        $library->decide($sharepost, $yes, $this->me($request));

        return back()->with('message', $yes ? $this->done('It counts now', 'All agents see it.') : $this->done('The change is gone', 'The post stays as it was.'));
    }

    private function open(Request $request): void
    {
        abort_unless(app(Agents::class)->isThere(), 404);
        $this->allow($request, HqAbility::WriteWebsite);
    }

    private function to(string $kind, string $title, string $text): RedirectResponse
    {
        return to_route('hq.share', ['for' => $kind])->with('message', $this->done($title, $text));
    }
}
