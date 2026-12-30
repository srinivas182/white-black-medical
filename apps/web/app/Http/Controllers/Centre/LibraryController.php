<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Library\Library;
use App\Library\LibraryKinds;
use App\Library\LibraryPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Ways of working that centres lend to each other. */
final class LibraryController extends CentreController
{
    public function index(Request $request, LibraryPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/Library', [...$this->frame($request), 'page' => $pages->centre($this->centre($request), $this->me($request)), 'before' => null]);
    }

    /** What would go out, word for word. Nothing is sent by looking at it. */
    public function before(Request $request, string $kind, string $thing, LibraryPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/Library', [...$this->frame($request), 'page' => $pages->centre($this->centre($request), $this->me($request)), 'before' => $pages->before($kind, $thing, $this->centre($request), $this->me($request))]);
    }

    public function send(Request $request, Library $library): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['kind' => ['required', Rule::in(LibraryKinds::ALL)], 'thing' => ['required', 'uuid'], 'title' => ['required', 'string', 'min:3', 'max:80'], 'about' => ['required', 'string', 'min:20', 'max:400'], 'seen' => ['required', 'string', 'size:64'], 'ours' => ['accepted'], 'nobody' => ['accepted']],
            ['title.*' => 'Give it a name that others understand.', 'about.*' => 'Write in one or two sentences for whom it is, and what is better with it.', 'ours.*' => 'Send only what you wrote yourselves. Lists that somebody sells or owns may not go out.', 'nobody.*' => 'Read every line first. No patient, no colleague, no phone and no price.']);
        $library->send($said['kind'], $said['thing'], $this->plain($said['title']), $this->plain($said['about']), $said['seen'], $this->centre($request), $this->me($request));

        return to_route('centre.library')->with('message', $this->done('Thank you, we read it now', 'Other centres see it when people of our team have read it. They never see that it comes from you.'));
    }

    public function back(Request $request, Library $library): RedirectResponse
    {
        $this->open($request);
        $library->back($this->named($request, 'libraryitem'), $this->centre($request), $this->me($request));

        return to_route('centre.library')->with('message', $this->done('Taken back', 'Nobody new can take it. Copies that others have made are theirs.'));
    }

    public function take(Request $request, Library $library): RedirectResponse
    {
        $this->open($request);
        $name = $request->validate(['name' => ['required', 'string', 'min:2', 'max:80', 'regex:/\p{L}/u']], ['name.*' => 'Give your copy a name.'])['name'];

        return redirect($library->take($this->named($request, 'libraryitem'), $this->plain($name), $this->centre($request), $this->me($request)))
            ->with('message', $this->done('This is your copy', 'It is not in use yet. Read each line, change what is different with you, and switch it on yourself.'));
    }

    public function say(Request $request, Library $library): RedirectResponse
    {
        $this->open($request);
        $says = $request->validate(['says' => ['required', 'in:yes,partly,no']], ['says.*' => 'Choose one of the three.'])['says'];
        $library->say($this->named($request, 'libraryitem'), $says, $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('Thank you', 'Nobody sees who has said it.'));
    }

    private function open(Request $request): void
    {
        abort_unless(app(Library::class)->on($this->centre($request)), 404);
        $this->allow($request, Ability::UseLibrary);
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }
}
