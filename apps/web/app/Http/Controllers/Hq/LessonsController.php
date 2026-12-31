<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Access\RoleBook;
use App\Country\Country;
use App\Library\LessonPages;
use App\Library\Lessons;
use App\Library\StarterSets;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** What all centres have learned, in sums, and the starter sets for new ones. */
final class LessonsController extends HqController
{
    public function index(Request $request, LessonPages $pages): Response
    {
        $this->open($request);
        $country = $request->query('country');
        $country = is_string($country) && isset(Country::all()[$country]) ? $country : Country::here()->code;

        return Inertia::render('hq/Lessons', [...$this->frame($request), 'page' => $pages->hq($country, $this->me($request)), 'packages' => $this->packages()]);
    }

    public function make(Request $request, StarterSets $sets): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['title' => ['required', 'string', 'min:3', 'max:80'], 'about' => ['required', 'string', 'min:20', 'max:400'], 'country' => ['required', Rule::in(array_keys(Country::all()))], 'packages' => ['required', 'array', 'min:1'], 'packages.*' => ['distinct', Rule::in(array_keys($this->packages()))], 'items' => ['required', 'array', 'min:2', 'max:'.StarterSets::MOST], 'items.*' => ['uuid', 'distinct']],
            ['title.*' => 'Give the set a name.', 'about.*' => 'Write for whom it is, and what is in it.', 'country.*' => 'Choose the country.', 'packages*' => 'Choose for which centres it is.', 'items*' => 'Choose 2 to '.StarterSets::MOST.' things from the shelf.']);
        $sets->make(trim($said['title']), trim($said['about']), $said['country'], array_values($said['packages']), array_values($said['items']), $this->me($request));

        return $this->to($said['country'], 'The set is written', 'Another person of HQ reads it and agrees. Before that no centre sees it.');
    }

    public function agree(Request $request, string $starterset, StarterSets $sets): RedirectResponse
    {
        $this->open($request);
        $sets->agree($starterset, $this->me($request));

        return back()->with('message', $this->done('Centres see it now', 'They take copies, and switch them on themselves.'));
    }

    public function off(Request $request, string $starterset, StarterSets $sets): RedirectResponse
    {
        $this->open($request);
        $why = $request->validate(['why' => ['required', 'string', 'min:5', 'max:300']], ['why.*' => 'Write why, so that others of HQ understand it later.'])['why'];
        $sets->off($starterset, trim($why), $this->me($request));

        return back()->with('message', $this->done('The set is not offered any more', 'Copies that centres have made are theirs.'));
    }

    private function open(Request $request): void
    {
        $this->allow($request, HqAbility::HandleHelp);
        abort_unless(app(Lessons::class)->isThere(), 404);
    }

    /** @return array<string, string> */
    private function packages(): array
    {
        return app(RoleBook::class)->packageTitles();
    }

    private function to(string $country, string $title, string $text): RedirectResponse
    {
        return to_route('hq.lessons', ['country' => $country])->with('message', $this->done($title, $text));
    }
}
