<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Lab\LabBench;
use App\Lab\LabPhrase;
use App\Lab\LabSigning;
use App\Lab\LabWork;
use App\Lab\Signatures;
use App\Lab\SignReport;
use App\Updates\Updates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The pathologist: usual results together, the others one by one, and words for the doctor. */
final class SignController extends CentreController
{
    public function index(Request $request, SignReport $report): Response
    {
        $this->here($request, Ability::ReleaseResults);

        return Inertia::render('centre/BenchSign', [...$this->frame($request), 'page' => $report->page($this->centre($request), $this->me($request))]);
    }

    public function together(Request $request, LabSigning $signing): RedirectResponse
    {
        $this->here($request, Ability::ReleaseResults);
        $said = $request->validate(['rows' => ['required', 'array', 'min:1', 'max:200'], 'rows.*.id' => ['required', 'uuid', 'distinct'], 'rows.*.seen' => ['required', 'integer', 'min:1'], 'compared' => ['accepted']], ['rows.*' => 'Choose at least one result.', 'compared.*' => 'Look at each line, then tick the box.']);
        $r = $signing->together(array_values(array_map(fn (array $x): array => ['id' => (string) $x['id'], 'seen' => (int) $x['seen']], $said['rows'])), $this->centre($request), $this->me($request));

        return back()->with('message', $r['signed'] === 0
            ? ['kind' => 'stopped', 'title' => 'Nothing is signed', 'text' => 'They have changed since you opened the page, or need a look one by one. The list is new now.']
            : $this->done($r['signed'] === 1 ? '1 result is signed' : "{$r['signed']} results are signed", $r['left'] === 0 ? 'The people who asked can read them now.' : "Not signed: {$r['left']}. They have changed, or need a look one by one."));
    }

    public function later(Request $request, LabSigning $signing): RedirectResponse
    {
        $this->here($request, Ability::SignResults);
        $said = $request->validate(['seen' => ['required', 'integer', 'min:1'], 'words' => ['nullable', 'string', 'max:500']], ['words.*' => 'Use at most 500 letters.']);
        $signing->later($this->one($request), $this->plain($said['words'] ?? ''), (int) $said['seen'], $this->me($request));

        return back()->with('message', $this->done('Signed', 'Your name stands under the result.'));
    }

    public function more(Request $request, LabSigning $signing): RedirectResponse
    {
        $this->here($request, Ability::ReleaseResults);
        $said = $request->validate(['seen' => ['required', 'integer', 'min:1'], 'words' => ['required', 'string', 'min:3', 'max:500']], ['words.*' => 'Write at least a few words, at most 500 letters.']);
        $signing->add($this->one($request), $this->plain($said['words']), (int) $said['seen'], $this->me($request));

        return back()->with('message', $this->done('Added', 'The doctor sees the result as new again.'));
    }

    public function phrase(Request $request): RedirectResponse
    {
        $this->here($request, Ability::ReleaseResults);
        $said = $request->validate(['title' => ['required', 'string', 'min:2', 'max:60'], 'words' => ['required', 'string', 'min:3', 'max:500']], ['title.*' => 'Type a short name for it.', 'words.*' => 'Type the sentence, at most 500 letters.']);
        LabPhrase::query()->updateOrCreate(['title' => $this->plain($said['title']), 'gone' => false], ['words' => $this->plain($said['words']), 'made_by' => $this->me($request)->id]);

        return back()->with('message', $this->done('Saved', 'It can be put under a result with one tap.'));
    }

    public function phraseGone(Request $request): RedirectResponse
    {
        $this->here($request, Ability::ReleaseResults);
        LabPhrase::query()->findOrFail($this->named($request, 'phrase'))->update(['gone' => true]);

        return back()->with('message', $this->done('Taken away', 'Results that are signed keep their words.'));
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function one(Request $request): LabWork
    {
        return LabWork::query()->findOrFail($this->named($request, 'work'));
    }

    private function here(Request $request, Ability $ability): void
    {
        $this->allow($request, $ability);
        $centre = $this->centre($request);
        abort_unless(app(Updates::class)->has(LabBench::UPDATE, $centre) && app(Signatures::class)->on($centre), 404);
    }
}
