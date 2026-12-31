<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\CellSetup\CellPlans;
use App\Country\Country;
use App\Hosting\CellGrowth;
use App\Identity\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** The way to the next cells: how many, what they cost, and one of them prepared with a button. */
final class CellPlanController extends HqController
{
    public function index(Request $request, CellGrowth $growth, CellPlans $plans): Response
    {
        $this->allow($request, HqAbility::HandleUpdates);
        $to = (int) ($request->validate(['to' => ['nullable', 'integer', Rule::in(CellGrowth::STEPS)]])['to'] ?? 10_000);

        return Inertia::render('hq/CellPlans', [...$this->frame($request), 'page' => $growth->page($to), 'plans' => $plans->rows($this->me($request)), 'here' => rtrim(config()->string('app.url'), '/'),
            'countries' => array_values(array_map(fn (Country $c): array => [$c->code, $c->title], Country::all())), 'country' => Country::here()->code, 'code' => $request->session()->get('cell_code')]);
    }

    public function store(Request $request, CellPlans $plans): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleUpdates);
        $https = app()->isProduction() ? 'https' : 'https?';
        $said = $request->validate([
            'name' => ['required', 'string', 'regex:/^[a-z0-9-]{2,30}$/'], 'title' => ['required', 'string', 'max:80', 'not_regex:/[|"]/'], 'address' => ['required', 'string', 'max:200', "regex:~^{$https}://[a-z0-9.-]+(:\\d{2,5})?$~"],
            'country' => ['required', 'string', Rule::in(array_keys(Country::all()))], 'place' => ['required', 'string', 'min:3', 'max:120', 'regex:/^[A-Za-z0-9 .,:\/+-]+$/'], 'test' => ['required', 'boolean'],
            'person' => ['required', 'string', 'max:120', 'regex:/\p{L}/u'], 'phone' => ['required', 'string', 'max:30'],
        ], [
            'name.*' => 'Small letters, numbers and a line, for example za-2.', 'title.*' => 'Give it a name that people understand.', 'address.*' => 'Type the address without a page, for example https://za2.example.co.za', 'country.*' => 'Choose the country.',
            'place.*' => 'Say where the servers stand, in simple letters, for example Cape Town, South Africa.', 'test.*' => 'Say who comes in.', 'person.*' => 'Type the name of the first person of HQ there.', 'phone.*' => 'Type the phone number of this person.',
        ]);

        try {
            $phone = Phone::from($said['phone'], $said['country']);
        } catch (InvalidArgumentException) {
            return back()->withErrors(['phone' => 'Check the number. '.Phone::hint()]);
        }

        $plans->prepare(['name' => $said['name'], 'title' => trim($said['title']), 'address' => $said['address'], 'country' => $said['country'], 'place' => trim($said['place']), 'test' => $request->boolean('test'), 'person' => trim($said['person'])], $phone, $this->me($request));

        return to_route('hq.cell-plans')->with('message', $this->done('The cell is prepared', 'Now another super admin allows it. Nothing is started and nothing is paid.'));
    }

    public function allowed(Request $request, string $cellplan, CellPlans $plans): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleUpdates);

        return $this->code($plans->allow($cellplan, $this->me($request)), 'It is allowed');
    }

    public function again(Request $request, string $cellplan, CellPlans $plans): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleUpdates);

        return $this->code($plans->again($cellplan, $this->me($request)), 'There is a new code');
    }

    public function drop(Request $request, string $cellplan, CellPlans $plans): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleUpdates);
        $plans->drop($cellplan, trim($request->validate(['why' => ['required', 'string', 'min:5', 'max:300']], ['why.*' => 'Say why, in a few words.'])['why']), $this->me($request));

        return to_route('hq.cell-plans')->with('message', $this->done('Taken back', 'The code does not work any more.'));
    }

    private function code(string $code, string $title): RedirectResponse
    {
        return to_route('hq.cell-plans')->with('cell_code', $code)->with('message', $this->done($title, 'You see the code only now. It works for one server and for '.CellPlans::CODE_HOURS.' hours.'));
    }
}
