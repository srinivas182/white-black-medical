<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\TestWords\ReaderDesk;
use App\TestWords\TestWordDesk;
use App\TestWords\TestWordReport;
use App\Words\WordRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Words about common tests, and who reads them. Ready before the first centre gets them, so this page has no switch. */
final class TestWordsController extends HqController
{
    public function index(Request $request): Response
    {
        $this->allow($request, HqAbility::CheckWords);

        return Inertia::render('hq/TestWords', [...$this->frame($request), 'page' => app(TestWordReport::class)->page(), 'invited' => $request->session()->get('reader_door')]);
    }

    public function write(Request $request, string $text): RedirectResponse
    {
        $this->allow($request, HqAbility::CheckWords);
        $said = $request->validate(['about' => ['required', 'string', 'max:1000'], 'why' => ['required', 'string', 'max:1000'], 'mark' => ['required', 'string', 'size:16'], 'old' => ['required', Rule::in(['stay', 'wrong'])]], ['old.*' => 'Say what happens to the old words.', 'about.*' => 'Write what the test looks at.', 'why.*' => 'Write what it is for.']);
        app(TestWordDesk::class)->write($text, $said['about'], $said['why'], $said['mark'], $this->me($request)->name, wrong: $said['old'] === 'wrong');

        return back()->with('message', $this->done('Saved', 'A doctor has to sign these words before a patient on the live system sees them.'));
    }

    public function back(Request $request, string $text): RedirectResponse
    {
        $this->allow($request, HqAbility::CheckWords);
        $said = $request->validate(['why' => ['required', 'string', 'min:3', 'max:200'], 'mark' => ['required', 'string', 'size:16']], ['why.*' => 'Say what is wrong, in a few words.']);
        app(TestWordDesk::class)->back($text, str($said['why'])->squish()->toString(), $said['mark'], $this->me($request)->name);

        return back()->with('message', $this->done('Taken back', 'No patient on the live system sees it now.'));
    }

    public function invite(Request $request, WordRules $rules): RedirectResponse
    {
        $this->allow($request, HqAbility::CheckWords);
        $said = $request->validate([
            'kind' => ['required', Rule::in(['doctor', 'speaker'])], 'name' => ['required', 'string', 'max:80'], 'number' => ['required_if:kind,doctor', 'nullable', 'string', 'min:4', 'max:30', 'regex:/\d{3}/'], 'looked' => ['exclude_unless:kind,doctor', 'accepted'], 'lang' => ['required_if:kind,speaker', 'nullable', Rule::in(array_keys($rules->languages()))],
        ], ['kind.*' => 'Choose who reads.', 'name.*' => 'Type the first and last name.', 'number.*' => 'Type the registration number, with its letters.', 'looked.*' => 'Look the number up in the register first, then tick the box.', 'lang.*' => 'Choose the language.']);
        $door = app(ReaderDesk::class)->invite($said['kind'], $said['name'], (string) ($said['number'] ?? ''), (string) ($said['lang'] ?? ''), $this->me($request)->name);

        return to_route('hq.test-words')->with('reader_door', $door)->with('message', $this->done('The page is open', 'Send the link, and tell the code another way.'));
    }

    public function stop(Request $request): RedirectResponse
    {
        $this->allow($request, HqAbility::CheckWords);
        app(ReaderDesk::class)->stop($this->named($request, 'reader'));

        return back()->with('message', $this->done('Closed', 'What this person has read stays read.'));
    }
}
