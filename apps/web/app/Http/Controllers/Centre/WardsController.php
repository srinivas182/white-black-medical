<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Country\Country;
use App\LastDays\WordDesk;
use App\Theatre\TheatrePages;
use App\Wards\DutyDesk;
use App\Wards\StayDesk;
use App\Wards\WardBook;
use App\Wards\WardReport;
use App\Wards\WardRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Wards, beds, stays, and who works where. */
final class WardsController extends CentreController
{
    public function index(Request $request): Response
    {
        $this->open($request, Ability::SeeBeds);

        return Inertia::render('centre/Beds', [...$this->frame($request), 'board' => app(WardReport::class)->board($this->centre($request), $this->me($request), $request->boolean('names'))]);
    }

    public function asking(Request $request): Response
    {
        $this->open($request, Ability::AskStay);

        return Inertia::render('centre/BedAsk', [...$this->frame($request), 'page' => app(WardReport::class)->ask($this->centre($request))]);
    }

    public function ask(Request $request): RedirectResponse
    {
        $this->open($request, Ability::AskStay);
        $said = $request->validate(['visit' => ['required', 'uuid'], 'ward' => ['nullable', 'uuid'], 'why' => ['required', 'string', 'min:3', 'max:500'], 'key' => ['required', 'uuid']], ['visit.*' => 'Choose the patient.', 'why.*' => 'Write in a few words why this person has to stay.']);
        $stay = app(StayDesk::class)->ask($said['visit'], $this->plain($said['why']), $said['ward'] ?? null, $said['key'], $this->me($request));

        return to_route('centre.stay', $stay->id)->with('message', $this->done('A bed is asked for', 'Whoever gives beds sees it at once.'));
    }

    public function stay(Request $request): Response
    {
        $this->open($request, Ability::SeeStays);

        return Inertia::render('centre/Stay', [...$this->frame($request), 'stay' => app(WardReport::class)->stay($this->named($request, 'stay'), $this->centre($request), $this->me($request)), 'decision' => app(WordDesk::class)->on($this->centre($request)) && $this->me($request)->may(Ability::NurseWards) ? app(WordDesk::class)->short($this->named($request, 'stay'), Country::of($this->centre($request)->country)) : null, 'theatre' => app(TheatrePages::class)->ofStay($this->named($request, 'stay'), $this->me($request), $this->centre($request))]);
    }

    public function withdraw(Request $request): RedirectResponse
    {
        $this->open($request, Ability::AskStay);
        app(StayDesk::class)->withdraw($this->named($request, 'stay'), $this->words($request, 'Write why no bed is needed.'), $this->me($request));

        return to_route('centre.stay', $this->named($request, 'stay'))->with('message', $this->done('No bed is needed', 'It is off the list.'));
    }

    public function give(Request $request): RedirectResponse
    {
        $this->open($request, Ability::GiveBeds);
        $said = $request->validate(['bed' => ['required', 'uuid'], 'why' => ['nullable', 'string', 'max:200'], 'over' => ['nullable', 'string', 'max:200']], ['bed.*' => 'Choose a bed.']);
        $done = app(StayDesk::class)->give($this->named($request, 'stay'), $said['bed'], $this->plain($said['why'] ?? ''), $this->centre($request), $this->me($request), $this->plain($said['over'] ?? ''));
        $text = $done['first'] ? ($done['visitOpen'] ? 'The visit is not finished yet: a step is still open there.' : 'The visit has become a stay.') : 'The old bed has to be cleaned now.';

        return to_route('centre.stay', $this->named($request, 'stay'))->with('message', $this->done($done['bed'], $text));
    }

    public function ready(Request $request): RedirectResponse
    {
        $this->open($request, Ability::AskStay);
        $yes = $request->validate(['yes' => ['required', 'boolean']])['yes'];
        app(StayDesk::class)->ready($this->named($request, 'stay'), (bool) $yes, $this->me($request));

        return to_route('centre.stay', $this->named($request, 'stay'))->with('message', $yes ? $this->done('This patient may go', 'It stands on the board, with your name.') : $this->done('Taken back', 'This patient stays.'));
    }

    public function end(Request $request, WardRules $rules): RedirectResponse
    {
        $this->open($request, Ability::EndStays);
        $said = $request->validate(['way' => ['required', Rule::in(array_keys($rules->ways))], 'words' => ['nullable', 'string', 'max:500']], ['way.*' => 'Choose how the stay ends.']);
        $stay = app(StayDesk::class)->end($this->named($request, 'stay'), $said['way'], $this->plain($said['words'] ?? ''), $this->me($request));

        // No cheer when somebody has died.
        return to_route('centre.stay', $stay->id)->with('message', $said['way'] === 'died' ? $this->calmly('It is written down', 'The bed is off the board until somebody says that it can be used. Nothing is sent to this phone any more.') : $this->done('It is written down', 'The bed has to be cleaned now.'));
    }

    public function state(Request $request, WardRules $rules): RedirectResponse
    {
        $this->open($request, Ability::CleanBeds);
        $said = $request->validate(['state' => ['required', Rule::in(array_keys($rules->states))], 'why' => [Rule::requiredIf(in_array($request->input('state'), ['repair', 'closed'], true)), 'nullable', 'string', 'max:120']], ['why.*' => 'Write what is wrong with the bed. Nothing about a patient.']);
        $bed = app(WardBook::class)->state($this->named($request, 'bed'), $said['state'], $this->plain($said['why'] ?? ''), $this->me($request));

        return back()->with('message', $this->done("Bed {$bed->name}: ".mb_strtolower($rules->states[$bed->state]['title']), 'Everybody sees it on the board.'));
    }

    public function setup(Request $request): Response
    {
        $this->open($request, Ability::SetUpWards);

        return Inertia::render('centre/BedSetup', [...$this->frame($request), 'page' => app(WardReport::class)->setup($this->centre($request), $this->me($request))]);
    }

    public function addWard(Request $request): RedirectResponse
    {
        $this->open($request, Ability::SetUpWards);
        $this->saveWard($request, null);

        return back()->with('message', $this->done('The ward is there', 'Now add its beds.'));
    }

    public function changeWard(Request $request): RedirectResponse
    {
        $this->open($request, Ability::SetUpWards);
        $this->saveWard($request, $this->named($request, 'ward'));

        return back()->with('message', $this->done('Saved', 'The board shows it now.'));
    }

    public function addBeds(Request $request, WardRules $rules): RedirectResponse
    {
        $this->open($request, Ability::SetUpWards);
        $typed = $request->validate(['beds' => ['required', 'string', 'max:600']], ['beds.*' => 'Write the names of the beds, for example 1-12 or A, B, C.'])['beds'];
        $names = self::names($typed, $rules->mostBeds);
        $names === [] && throw ValidationException::withMessages(['beds' => "Write names like 1-12, or A, B, C. At most {$rules->mostBeds}, and each name at most 20 signs."]);
        app(WardBook::class)->addBeds($this->named($request, 'ward'), $names, $this->me($request));

        return back()->with('message', $this->done(count($names) === 1 ? 'One bed is there' : count($names).' beds are there', 'They are free on the board.'));
    }

    public function outBed(Request $request): RedirectResponse
    {
        $this->open($request, Ability::SetUpWards);
        app(WardBook::class)->out($this->named($request, 'bed'), $this->me($request));

        return back()->with('message', $this->done('The bed is gone from the board', 'Who lay in it stays written down.'));
    }

    public function addShift(Request $request): RedirectResponse
    {
        $this->open($request, Ability::SetUpWards);
        $time = ['required', 'date_format:H:i'];
        $said = $request->validate(['name' => ['required', 'string', 'max:40'], 'starts' => $time, 'ends' => [...$time, 'different:starts']], ['name.*' => 'Write a name, for example Day.', 'starts.*' => 'Write when it begins, like 07:00.', 'ends.*' => 'Write when it ends, like 19:00. Not the same as the beginning.']);
        app(DutyDesk::class)->shift($this->plain($said['name']), $said['starts'], $said['ends'], $this->me($request));

        return back()->with('message', $this->done('The shift is there', 'Now you can plan people into it.'));
    }

    public function shiftOff(Request $request): RedirectResponse
    {
        $this->open($request, Ability::SetUpWards);
        app(DutyDesk::class)->shiftOff($this->named($request, 'shift'), $this->me($request));

        return back()->with('message', $this->done('The shift is closed', 'Old plans keep it.'));
    }

    public function need(Request $request): RedirectResponse
    {
        $this->open($request, Ability::SetUpWards);
        $said = $request->validate(['ward' => ['required', 'uuid'], 'shift' => ['required', 'uuid'], 'many' => ['required', 'integer', 'between:0,99']], ['many.*' => 'Write a number from 0 to 99.']);
        app(DutyDesk::class)->need($said['ward'], $said['shift'], (int) $said['many'], $this->me($request));

        return back()->with('message', $this->done('Written down', 'The plan shows who is missing.'));
    }

    public function duty(Request $request): Response
    {
        $this->open($request, Ability::SeeBeds);
        $said = $request->validate(['ward' => ['nullable', 'uuid'], 'week' => ['nullable', 'date_format:Y-m-d']]);

        return Inertia::render('centre/WardPlan', [...$this->frame($request), 'plan' => app(WardReport::class)->duty($this->centre($request), $this->me($request), $said['ward'] ?? null, $said['week'] ?? null)]);
    }

    public function plan(Request $request): RedirectResponse
    {
        $this->open($request, Ability::PlanWards);
        $said = $request->validate(['ward' => ['required', 'uuid'], 'shift' => ['required', 'uuid'], 'day' => ['required', 'date_format:Y-m-d'], 'person' => ['required', 'uuid'], 'leads' => ['required', 'boolean']], ['person.*' => 'Choose who works.']);
        $facts = app(DutyDesk::class)->plan($said['ward'], $said['shift'], $said['day'], $said['person'], (bool) $said['leads'], Country::of($this->centre($request)->country), $this->me($request));

        return back()->with('message', $this->done('Planned', $facts === '' ? 'The person sees it on this page.' : "Please look: {$facts}"));
    }

    public function planOff(Request $request): RedirectResponse
    {
        $this->open($request, Ability::PlanWards);
        app(DutyDesk::class)->off($this->named($request, 'duty'), $this->me($request));

        return back()->with('message', $this->done('Out of the plan', 'Tell this person. No message goes out.'));
    }

    /** @return list<string> "1-4, 7a" becomes 1, 2, 3, 4, 7a. Empty: not to be read */
    public static function names(string $typed, int $most): array
    {
        $names = [];

        foreach (preg_split('/[,;\n]+/', $typed) ?: [] as $part) {
            $part = str($part)->squish()->toString();

            if (preg_match('/^(\d{1,4})\s*-\s*(\d{1,4})$/', $part, $m) === 1) {
                if ((int) $m[2] < (int) $m[1] || (int) $m[2] - (int) $m[1] >= $most) {
                    return [];
                }

                array_push($names, ...array_map(strval(...), range((int) $m[1], (int) $m[2])));
            } elseif ($part !== '') {
                $names[] = $part;
            }
        }

        $names = array_values(array_intersect_key($names, array_unique(array_map(mb_strtolower(...), $names))));

        return count($names) > $most || array_filter($names, fn (string $n): bool => mb_strlen($n) > 20) !== [] ? [] : $names;
    }

    private function saveWard(Request $request, ?string $id): void
    {
        $said = $request->validate(['name' => ['required', 'string', 'max:60'], 'kind' => ['nullable', 'string', 'max:60'], 'active' => ['required', 'boolean']], ['name.*' => 'Write the name of the ward.']);
        app(WardBook::class)->ward($id, $this->plain($said['name']), $this->plain($said['kind'] ?? ''), (bool) $said['active'], $this->me($request));
    }

    private function words(Request $request, string $ask): string
    {
        return $this->plain((string) $request->validate(['why' => ['required', 'string', 'min:3', 'max:200']], ['why.*' => $ask])['why']);
    }

    private function plain(string $typed): string
    {
        return str($typed)->squish()->toString();
    }

    private function open(Request $request, Ability $ability): void
    {
        $this->allow($request, $ability);
        abort_unless(app(WardBook::class)->on($this->centre($request)), 404);
    }
}
