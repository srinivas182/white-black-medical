<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Country\CountryKit;
use App\CountryCell\CellPath;
use App\CountryCell\CellRules;
use App\CountryCell\CountryPack;
use App\CountryCell\DataPlaces;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** A country on its way to an own cell: what is ready, where data stands, and what other cells know. */
final class CountryCellController extends HqController
{
    public function index(Request $request, string $land, CellPath $path): Response
    {
        $this->open($request);

        return Inertia::render('hq/CountryCell', [...$this->frame($request), 'page' => $path->page($land, $this->me($request))]);
    }

    public function place(Request $request, string $land, DataPlaces $places, CellRules $rules): RedirectResponse
    {
        $this->open($request);
        $flow = $request->validate(['flow' => ['required', Rule::in(['rule', ...array_keys($rules->flows)])]])['flow'];
        $rule = $flow === 'rule';
        $rule || $request->merge(['answer' => preg_match('/^[A-Za-z]{2}$/', $given = $request->string('answer')->trim()->toString()) === 1 ? mb_strtoupper($given) : $given]);
        $none = $request->input('answer') === 'none';
        $said = $request->validate([
            'answer' => ['required', $rule ? Rule::in(array_keys($rules->rules)) : 'regex:/^([A-Z]{2}|many|none)$/'], 'words' => [$none ? 'nullable' : 'required', 'string', 'min:3', 'max:300'], 'source' => [$none ? 'nullable' : 'required', 'string', 'min:3', 'max:300'],
        ], ['answer.*' => $rule ? 'Choose what the law says.' : 'Say in which country it stands, with two letters.', 'words.*' => $rule ? 'Write what the lawyer has said, in simple words.' : 'Write the company and the place.', 'source.*' => $rule ? 'Write which law, or which letter of the lawyer.' : 'Write which contract or page says so.']);
        $places->write($land, $flow, $said['answer'], trim($said['words'] ?? '') ?: 'We do not use it', trim($said['source'] ?? '') ?: 'Our own decision', $this->me($request));

        return $this->to($land, 'Written down', 'It counts when a second person has read the contract or the letter.');
    }

    public function placeStep(Request $request, string $land, string $dataplace, string $step, DataPlaces $places): RedirectResponse
    {
        $this->open($request);
        $step === 'check' ? $places->check($land, $dataplace, $this->me($request)) : $places->off($land, $dataplace, $this->me($request));

        return $step === 'check' ? $this->to($land, 'Checked', 'The answer before it stays in the history.') : $this->to($land, 'Taken out', 'This line is open again, or the one before it still counts.');
    }

    public function fetch(Request $request, string $land, CountryPack $pack): RedirectResponse
    {
        $this->open($request);
        $cell = $request->validate(['cell' => ['required', 'string', 'regex:/^[a-z0-9-]{2,30}$/']], ['cell.*' => 'Choose a cell.'])['cell'];
        $pack->fetch($land, $cell, $this->me($request));

        return $this->to($land, 'It is here, and nothing of it counts yet', 'Another person compares it, and says yes.');
    }

    public function packStep(Request $request, string $land, string $countrypack, string $step, CountryPack $pack): RedirectResponse
    {
        $this->open($request);

        if ($step === 'off') {
            $pack->off($land, $countrypack, $this->me($request));

            return $this->to($land, 'Thrown away', 'Nothing was changed here.');
        }

        $many = $pack->take($land, $countrypack, $this->me($request));

        return $this->to($land, $many === 1 ? 'One thing was taken over' : "{$many} things were taken over", 'What was here already is unchanged.');
    }

    private function open(Request $request): void
    {
        $this->allow($request, HqAbility::KeepCountries);
        abort_unless(app(CountryKit::class)->on(), 404);
    }

    private function to(string $land, string $title, string $text): RedirectResponse
    {
        return to_route('hq.country.cell', $land)->with('message', $this->done($title, $text));
    }
}
