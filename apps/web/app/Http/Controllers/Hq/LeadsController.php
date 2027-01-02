<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Access\RoleBook;
use App\Ask\Lead;
use App\Ask\Leads;
use App\Country\Country;
use App\Identity\Phone;
use App\Packages\PackageWords;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Places that may become customers: talk, show, offer, order. */
final class LeadsController extends HqController
{
    public function index(Request $request, Leads $leads): Response
    {
        $this->allow($request, HqAbility::KeepPartners);
        $show = $request->query('show');

        return Inertia::render('hq/Leads', [...$this->frame($request), 'page' => $leads->page(in_array($show, ['mine', 'done'], true) ? $show : 'open', $this->me($request))]);
    }

    public function show(Request $request, string $lead, Leads $leads, PackageWords $packages): Response
    {
        $this->allow($request, HqAbility::KeepPartners);

        return Inertia::render('hq/Lead', [...$this->frame($request), 'lead' => $leads->one(Lead::query()->with('owner')->findOrFail($lead), $packages), 'mayOpen' => $this->me($request)->may(HqAbility::OpenCentres)]);
    }

    public function store(Request $request, Leads $leads): RedirectResponse
    {
        $this->allow($request, HqAbility::KeepPartners);
        $said = $request->validate([
            'name' => ['required', 'string', 'max:120', 'regex:/\p{L}/u'], 'phone' => ['required', 'string', 'max:30'], 'kind' => ['required', Rule::in(Leads::KINDS)], 'place' => ['nullable', 'string', 'max:120'], 'town' => ['nullable', 'string', 'max:80'], 'units' => ['nullable', 'integer', 'between:1,5000'],
        ], ['name.*' => 'Type the name.', 'phone.*' => 'Type the phone number.', 'kind.*' => 'Choose what it is.', 'units.*' => 'Type a number.']);

        try {
            $phone = Phone::from($said['phone'], config()->string('platform.country'));
        } catch (InvalidArgumentException) {
            return back()->withErrors(['phone' => 'Check the number. '.Phone::hint()]);
        }

        $l = $leads->add(['name' => trim($said['name']), 'kind' => $said['kind'], 'place' => trim($said['place'] ?? ''), 'town' => trim($said['town'] ?? ''), 'units' => isset($said['units']) ? (int) $said['units'] : null, 'words' => null], $phone, $this->me($request));

        return $this->to($l->id, 'It is on the list', 'Write down what you talked about.');
    }

    public function note(Request $request, string $lead, Leads $leads): RedirectResponse
    {
        $this->allow($request, HqAbility::KeepPartners);
        $today = Country::of(config()->string('platform.country'))->today();
        $said = $request->validate(['words' => ['required', 'string', 'min:2', 'max:1000'], 'next' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(), 'before:'.$today->copy()->addYear()->toDateString()]], ['words.*' => 'Write what you talked about.', 'next.*' => 'Choose a day from today, within a year.']);
        $leads->note(Lead::query()->findOrFail($lead), trim($said['words']), $said['next'] ?? null, $this->me($request));

        return $this->to($lead, 'Written down', isset($said['next']) ? 'It comes back on that day.' : 'No day is set. Without one it is easily forgotten.');
    }

    public function mine(Request $request, string $lead, Leads $leads): RedirectResponse
    {
        $this->allow($request, HqAbility::KeepPartners);
        $leads->take(Lead::query()->findOrFail($lead), $this->me($request));

        return $this->to($lead, 'You look after it', 'Your colleagues see your name there.');
    }

    public function move(Request $request, string $lead, Leads $leads): RedirectResponse
    {
        $this->allow($request, HqAbility::KeepPartners);
        $said = $request->validate(['stage' => ['required', Rule::in(Lead::STAGES)], 'why' => ['nullable', 'string', 'max:300']], ['why.*' => 'Keep it under 300 letters.']);
        $leads->move(Lead::query()->findOrFail($lead), $said['stage'], trim($said['why'] ?? ''), $this->me($request));

        return $this->to($lead, $said['stage'] === 'lost' ? 'Closed' : 'Moved on', $said['stage'] === 'lost' ? 'The reason helps us to do better.' : 'Set a day for the next step.');
    }

    public function order(Request $request, string $lead, Leads $leads, RoleBook $roles): RedirectResponse
    {
        $this->allow($request, HqAbility::KeepPartners);
        $country = Country::of(config()->string('platform.country'));
        $request->merge(['practice_number' => preg_replace('/\s/', '', $request->string('practice_number')->toString())]);
        $said = $request->validate([
            'package' => ['required', Rule::in(array_column($roles->packages(), 'key'))], 'centre_name' => ['required', 'string', 'max:120', 'regex:/\p{L}/u'], 'town' => ['required', 'string', 'max:80', 'regex:/\p{L}/u'], 'practice_number' => ['nullable', "regex:/{$country->practiceNumber}/"],
        ], ['package.*' => 'Choose the package.', 'centre_name.*' => 'Type the name of the centre.', 'town.*' => 'Type the town.', 'practice_number.*' => $country->practiceNumberHint]);
        $leads->order(Lead::query()->findOrFail($lead), ['package' => $said['package'], 'centre_name' => trim($said['centre_name']), 'town' => trim($said['town']), 'practice_number' => ($said['practice_number'] ?? '') === '' ? null : $said['practice_number']], $this->me($request));

        return $this->to($lead, 'The order is made', 'It stands under Requests now. After the checks the centre opens.');
    }

    public function times(Request $request, Leads $leads): RedirectResponse
    {
        $this->allow($request, HqAbility::KeepPartners);
        $said = $request->validate(['days' => ['required', 'array', 'min:1', 'max:7'], 'days.*' => ['integer', 'between:1,7', 'distinct'], 'from' => ['required', 'date_format:H:i'], 'until' => ['required', 'date_format:H:i'], 'atOnce' => ['required', 'integer', 'between:1,20']],
            ['days.*' => 'Choose at least one day.', 'from.*' => 'Type a time, for example 09:00.', 'until.*' => 'Type a time, for example 16:00.', 'atOnce.*' => 'Type how many people talk at the same time, 1 to 20.']);
        $leads->setHours(array_map(intval(...), array_values($said['days'])), $said['from'], $said['until'], (int) $said['atOnce'], $this->me($request));

        return to_route('hq.leads')->with('message', $this->done('The times are saved', 'The website offers them from now on.'));
    }

    private function to(string $lead, string $title, string $text): RedirectResponse
    {
        return to_route('hq.lead', $lead)->with('message', $this->done($title, $text));
    }
}
