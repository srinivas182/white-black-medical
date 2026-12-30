<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Country\Country;
use App\Country\CountryKit;
use App\LocalLab\TestNames;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** How laboratory tests are called in a country. */
final class CountryTestsController extends HqController
{
    public function index(Request $request, string $land, TestNames $names): Response
    {
        $this->open($request);

        return Inertia::render('hq/CountryTests', [...$this->frame($request), 'page' => $names->page($land, $this->me($request))]);
    }

    public function store(Request $request, string $land, TestNames $names): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['title' => ['required', 'string', 'min:2', 'max:80'], 'names' => ['nullable', 'string', 'max:600'], 'source' => ['required', 'string', 'min:3', 'max:300']],
            ['title.*' => 'Write the name that most people use.', 'names.*' => 'Use at most 600 letters.', 'source.*' => 'Write where it stands, for example the handbook of a laboratory there.']);
        $all = array_map(fn (string $n): string => str($n)->squish()->toString(), preg_split('/[,;\n]/', $said['names'] ?? '') ?: []);

        if (count(array_filter($all)) > 12 || array_any($all, fn (string $n): bool => mb_strlen($n) > 60)) {
            return back()->withErrors(['names' => 'At most 12 names, each with at most 60 letters. A comma stands between them.']);
        }

        $names->add($land, str($said['title'])->squish()->toString(), $all, str($said['source'])->squish()->toString(), $this->me($request));

        return $this->to($land, 'Written down', 'No centre sees it yet. Somebody who works in a laboratory there has to read it.');
    }

    public function check(Request $request, string $land, string $countrytest, TestNames $names): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['expert' => ['required', 'string', 'min:5', 'max:120'], 'is' => ['required', 'string', 'min:3', 'max:120'], 'on' => ['required', 'date_format:Y-m-d', 'after:2020-01-01', 'before_or_equal:'.Country::here()->today()->toDateString()]],
            ['expert.*' => 'Write first and last name.', 'is.*' => 'Write what this person does there.', 'on.*' => 'Choose the day.']);
        $names->check($land, $countrytest, trim($said['expert']), trim($said['is']), $said['on'], $this->me($request));

        return $this->to($land, 'Centres can use it now', 'Each centre says itself which of its tests this is.');
    }

    public function off(Request $request, string $land, string $countrytest, TestNames $names): RedirectResponse
    {
        $this->open($request);
        $names->off($land, $countrytest, $this->me($request));

        return $this->to($land, 'Not used any more', 'Tests and results of centres stay as they are. Only these names are gone.');
    }

    private function open(Request $request): void
    {
        $this->allow($request, HqAbility::KeepCountries);
        abort_unless(app(CountryKit::class)->on(), 404);
    }

    private function to(string $land, string $title, string $text): RedirectResponse
    {
        return to_route('hq.country.tests', $land)->with('message', $this->done($title, $text));
    }
}
