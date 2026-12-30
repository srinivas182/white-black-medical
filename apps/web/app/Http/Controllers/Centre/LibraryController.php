<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Library\Choices;
use App\Library\LessonRules;
use App\Library\Lessons;
use App\Library\Library;
use App\Library\LibraryKinds;
use App\Library\LibraryPages;
use App\Library\StarterSets;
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

    /** An own lesson. Everything that goes out stands in the boxes. */
    public function lesson(Request $request, Library $library, LessonRules $rules): RedirectResponse
    {
        $this->lessons($request);
        $said = $request->validate(['title' => ['required', 'string', 'min:3', 'max:80'], 'topic' => ['required', Rule::in(array_keys($rules->topics))], 'about' => ['required', 'string', 'min:20', 'max:400'], 'did' => ['required', 'string', 'min:20', 'max:600'], 'after' => ['required', 'string', 'min:10', 'max:400'], 'known' => ['required', Rule::in(array_keys($rules->known))], 'weeks' => ['required', 'integer', Rule::in($rules->weeks)], 'ours' => ['accepted'], 'nobody' => ['accepted']],
            ['title.*' => 'Give it a name that others understand.', 'topic.*' => 'Choose what it is about.', 'about.*' => 'Write in one or two sentences what went wrong before.', 'did.*' => 'Write what you changed, so that others can do the same.', 'after.*' => 'Write what was different after it. Also when it was not much.', 'known.*' => 'Say if you counted it.', 'weeks.*' => 'Choose for how long you have tried it.', 'ours.*' => 'Tell only what you did yourselves.', 'nobody.*' => 'Read it again first. No patient, no colleague, no phone and no price.']);
        $library->tell($this->plain($said['title']), $this->plain($said['about']), ['topic' => $said['topic'], 'did' => $this->plain($said['did']), 'after' => $this->plain($said['after']), 'known' => $said['known'], 'weeks' => (int) $said['weeks']], $this->centre($request), $this->me($request));

        return to_route('centre.library')->with('message', $this->done('Thank you, we read it now', 'Other centres see it when people of our team have read it. They never see that it comes from you.'));
    }

    /** All things of a starter set at once, as copies that are not in use. */
    public function starter(Request $request, StarterSets $sets): RedirectResponse
    {
        $this->lessons($request);
        $ticked = $request->validate(['items' => ['required', 'array', 'min:1', 'max:'.StarterSets::MOST], 'items.*' => ['uuid']], ['items*' => 'Tick at least one.'])['items'];
        $n = $sets->take($this->named($request, 'starterset'), array_values($ticked), $this->centre($request), $this->me($request));

        return to_route('centre.library')->with('message', $this->done($n === 1 ? 'You have 1 copy more' : "You have {$n} copies more", 'Nothing is in use yet. Open each one, change what is different with you, and switch it on yourself.'));
    }

    /** What other centres with the same package have chosen. */
    public function choices(Request $request, Choices $choices): Response
    {
        $this->lessons($request);

        return Inertia::render('centre/Choices', [...$this->frame($request), 'choices' => $choices->centre($this->centre($request))]);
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
        abort_unless(app(Lessons::class)->opens($this->centre($request), $this->me($request)), 403);
    }

    private function lessons(Request $request): void
    {
        $this->open($request);
        abort_unless(app(Lessons::class)->on($this->centre($request)), 404);
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }
}
