<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Country\Country;
use App\Country\CountryKit;
use App\Country\FreeDays;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Countries: what is known, what is missing, and who has checked it. No country opens from here. */
final class CountriesController extends HqController
{
    public function index(Request $request): Response
    {
        return Inertia::render('hq/Countries', [...$this->frame($request), 'page' => $this->kit($request)->board()]);
    }

    public function show(Request $request, string $land): Response
    {
        return Inertia::render('hq/Country', [...$this->frame($request), 'page' => $this->kit($request)->page($land, $this->me($request))]);
    }

    public function paper(Request $request, string $land, string $who): Response
    {
        return Inertia::render('hq/CountryPaper', ['page' => $this->kit($request)->paper($land, $who)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $kit = $this->kit($request);
        $request->merge(['code' => mb_strtoupper($request->string('code')->trim()->toString())]);
        $data = $request->validate(['code' => ['required', 'regex:/^[A-Z]{2}$/'], 'title' => ['required', 'string', 'min:3', 'max:80']], ['code.*' => 'Two letters, as in the address of websites there. For Kenya it is KE.', 'title.*' => 'Type the name of the country.']);
        $kit->add($data['code'], trim($data['title']), $this->me($request));

        return to_route('hq.country', $data['code'])->with('message', $this->done('It is on the list', 'All points are empty. Nothing is taken over from another country.'));
    }

    public function say(Request $request, string $land, string $point): RedirectResponse
    {
        $kit = $this->kit($request);
        $kind = $request->validate(['kind' => ['required', Rule::in(['said', 'checked', 'doubt'])], 'mark' => ['required', 'string', 'size:64']])['kind'];
        $check = $kind !== 'said';
        $data = $request->validate([
            'words' => [$kind === 'checked' ? 'nullable' : 'required', 'string', 'min:2', 'max:1000'], 'person' => [$check ? 'required' : 'nullable', 'string', 'min:3', 'max:120'],
            'source' => ['required', 'string', 'min:3', 'max:300'], 'on' => [$check ? 'required' : 'nullable', 'date_format:Y-m-d', 'after:2020-01-01', 'before_or_equal:'.Country::here()->today()->toDateString()],
        ], [
            'words.*' => $kind === 'said' ? 'Write the answer, in simple words.' : 'Write what is wrong.', 'person.*' => 'Write the name of the person who has checked it.',
            'source.*' => 'Write where it stands: a law, a page or a letter.', 'on.*' => 'Choose the day. It cannot be in the future.',
        ]);
        $kit->say($land, $point, ['kind' => $kind, 'words' => trim($data['words'] ?? ''), 'person' => trim($data['person'] ?? ''), 'source' => trim($data['source']), 'on' => $data['on'] ?? null, 'mark' => $request->string('mark')->toString()], $this->me($request));

        return back()->with('message', match ($kind) {
            'said' => $this->done('Written down', 'Now somebody who knows it has to check it.'),
            'checked' => $this->done('Checked', 'It counts until the answer changes.'),
            default => $this->done('Written down as wrong', 'It stays open until there is a better answer.'),
        });
    }

    public function freeDay(Request $request, string $land, FreeDays $days): RedirectResponse
    {
        $this->kit($request);
        $said = $request->validate(['day' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.Country::here()->today()->toDateString()], 'title' => ['required', 'string', 'min:3', 'max:80'], 'source' => ['required', 'string', 'min:3', 'max:300']], ['day.*' => 'Choose today or a day to come.', 'title.*' => 'Write the name of the day.', 'source.*' => 'Write where it stands: a law, a page or a letter.']);
        $days->add($land, $said['day'], trim($said['title']), trim($said['source']), $this->me($request));

        return to_route('hq.country', $land)->with('message', $this->done('Written down', 'It counts when a second person has looked at the source.'));
    }

    public function freeDayStep(Request $request, string $land, string $freeday, string $step, FreeDays $days): RedirectResponse
    {
        $this->kit($request);
        $step === 'check' ? $days->check($land, $freeday, $this->me($request)) : $days->off($land, $freeday, $this->me($request));

        return to_route('hq.country', $land)->with('message', $step === 'check' ? $this->done('The day is free now', 'Patients see it when they book. It is not counted as a working day.') : $this->done('Taken out', 'It is an ordinary day again.'));
    }

    private function kit(Request $request): CountryKit
    {
        $this->allow($request, HqAbility::KeepCountries);
        abort_unless(app(CountryKit::class)->on(), 404);

        return app(CountryKit::class);
    }
}
