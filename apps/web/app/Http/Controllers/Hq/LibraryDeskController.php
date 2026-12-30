<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Country\Country;
use App\Library\Library;
use App\Library\LibraryPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** People of HQ read what centres lend, before anybody else sees it. */
final class LibraryDeskController extends HqController
{
    public function index(Request $request, LibraryPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('hq/Library', [...$this->frame($request), 'page' => $pages->hq($this->me($request))]);
    }

    public function read(Request $request, string $libraryitem, Library $library): RedirectResponse
    {
        $this->open($request);
        $request->validate(['medical' => ['required', 'boolean'], 'read' => ['accepted']], ['medical.*' => 'Say if it is about care.', 'read.*' => 'Read every line first.']);
        $item = $library->read($libraryitem, $request->boolean('medical'), $this->me($request));

        return $item->out_at === null ? $this->to('A doctor reads it next', 'Another person of HQ types who has read it.') : $this->to('Centres see it now', 'They take a copy, and switch it on themselves.');
    }

    public function doctor(Request $request, string $libraryitem, Library $library): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['name' => ['required', 'string', 'min:5', 'max:120'], 'number' => ['required', 'string', 'min:4', 'max:40', 'regex:/\d/'], 'on' => ['required', 'date_format:Y-m-d', 'after:2020-01-01', 'before_or_equal:'.Country::here()->today()->toDateString()]],
            ['name.*' => 'Write first and last name of the doctor.', 'number.*' => 'Type the number at the council, after you have looked it up.', 'on.*' => 'Choose the day.']);
        $library->doctor($libraryitem, trim($said['name']), trim($said['number']), $said['on'], $this->me($request));

        return $this->to('Centres see it now', 'The name of the doctor stands beside it.');
    }

    public function off(Request $request, string $libraryitem, Library $library): RedirectResponse
    {
        $this->open($request);
        $why = $request->validate(['why' => ['required', 'string', 'min:5', 'max:300']], ['why.*' => 'Write why. The centre reads it, and so does everybody who has a copy.'])['why'];
        $library->off($libraryitem, trim($why), $this->me($request));

        return $this->to('It is not offered', 'Who has a copy reads why. The copies themselves stay with the centres.');
    }

    private function open(Request $request): void
    {
        $this->allow($request, HqAbility::HandleHelp);
        abort_unless(app(Library::class)->isThere(), 404);
    }

    private function to(string $title, string $text): RedirectResponse
    {
        return to_route('hq.library')->with('message', $this->done($title, $text));
    }
}
