<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\EmergencyBoard\BoardDesk;
use App\EmergencyBoard\BoardPages;
use App\FirstHour\HourFormDesk;
use App\FirstHour\HourRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The board of the emergency department. */
final class EmergencyBoardController extends CentreController
{
    public function index(Request $request, BoardPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/EmergencyBoard', [...$this->frame($request), 'board' => $pages->board($this->centre($request), $this->me($request))]);
    }

    /** For a screen on the wall: no name, and nothing about why somebody came. They are not even sent. */
    public function wall(Request $request, BoardPages $pages): Response
    {
        $this->open($request);
        $board = $pages->board($this->centre($request), $this->me($request));
        $keep = array_flip(['id', 'number', 'minutes', 'bay', 'unknown', 'mustNot', 'late']);
        $rows = array_map(fn (array $r): array => [...array_intersect_key($r, $keep), 'colour' => $r['colour'] === null ? null : [...$r['colour'], 'words' => '', 'by' => ''], 'doctor' => $r['doctor'] === null ? null : ['name' => '', 'at' => $r['doctor']['at']]], $board['rows']);

        return Inertia::render('centre/EmergencyWall', [...$this->frame($request), 'board' => [...array_intersect_key($board, array_flip(['at', 'form', 'bays', 'coming'])), 'rows' => $rows]]);
    }

    public function band(Request $request, BoardPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/ArrivalBand', [...$this->frame($request), 'band' => $pages->band($this->named($request, 'arrival'), $this->centre($request))]);
    }

    public function sort(Request $request, BoardDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['form' => ['required', 'uuid'], 'line' => ['required', 'string', 'max:3'], 'words' => ['nullable', 'string', 'max:200'], 'key' => ['required', 'uuid']], ['line.*' => 'Choose a colour.', 'words.*' => 'At most 200 letters.']);
        $desk->sort($this->named($request, 'arrival'), $said['form'], $said['line'], $this->plain($said['words'] ?? ''), $said['key'], $this->me($request));

        return $this->said('The colour is given', 'With your name and the time. Look again when you see a change.');
    }

    public function doctor(Request $request, BoardDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['name' => ['required', 'string', 'min:2', 'max:100'], 'key' => ['required', 'uuid']], ['name.*' => 'Write which doctor is with the patient.']);
        $desk->doctor($this->named($request, 'arrival'), $this->plain($said['name']), $said['key'], $this->me($request));

        return $this->said('A doctor is there', 'The time to wait for a doctor has ended.');
    }

    public function place(Request $request, BoardDesk $desk): RedirectResponse
    {
        $this->open($request);
        $desk->place($this->named($request, 'arrival'), $request->validate(['bay' => ['present', 'nullable', 'uuid']])['bay'], $this->me($request));

        return $this->said('Moved', 'Everybody sees the new place now.');
    }

    public function ready(Request $request, BoardDesk $desk): RedirectResponse
    {
        $this->open($request);
        $desk->ready($this->named($request, 'arrivalbay'), $this->me($request));

        return $this->said('Ready', 'The next patient can come.');
    }

    public function setup(Request $request, BoardPages $pages): Response
    {
        $this->open($request, $this->me($request)->may(Ability::SignHourForms) ? Ability::SignHourForms : Ability::WriteHourForms);

        return Inertia::render('centre/BoardSetup', [...$this->frame($request), 'page' => $pages->setup($this->centre($request), $this->me($request))]);
    }

    public function write(Request $request, HourFormDesk $forms, HourRules $rules): RedirectResponse
    {
        $this->open($request, Ability::WriteHourForms);
        $minutes = ['nullable', 'integer', 'min:0', "max:{$rules->number('mostMinutes')}"];
        $said = $request->validate(['lines' => ['required', 'array', 'min:2', "max:{$rules->number('mostColours')}"], 'lines.*.colour' => ['required', 'distinct', Rule::in($rules->colours)], 'lines.*.name' => ['required', 'string', 'min:1', 'max:30', 'distinct:ignore_case'], 'lines.*.help' => ['nullable', 'string', 'max:200'], 'lines.*.minutes' => $minutes, 'lines.*.again' => ['nullable', 'integer', 'min:1', "max:{$rules->number('mostMinutes')}"]], [
            'lines.*.colour.distinct' => 'Each colour only once.', 'lines.*.colour.*' => 'Choose a colour.', 'lines.*.name.distinct' => 'Each name only once.', 'lines.*.name.*' => 'Write what your hospital calls it.', 'lines.*.help.*' => 'At most 200 letters.', 'lines.*.minutes.*' => "Whole minutes up to {$rules->number('mostMinutes')}, or empty.", 'lines.*.again.*' => "Whole minutes from 1 to {$rules->number('mostMinutes')}, or empty.", 'lines.min' => 'Write at least two colours.', 'lines.max' => 'Too many colours.', 'lines.*' => 'Write at least two colours.',
        ]);
        $forms->save('sort', null, 'Colours', array_map(fn (array $l): array => ['kind' => (string) $l['colour'], 'words' => $this->plain((string) $l['name']), 'minutes' => isset($l['minutes']) ? (int) $l['minutes'] : null, 'help' => $this->plain((string) ($l['help'] ?? '')), 'must' => false, 'again' => isset($l['again']) ? (int) $l['again'] : null], array_values($said['lines'])), $this->me($request));

        return $this->kept('Saved for the signature', 'A doctor who did not write it has to read and sign it.');
    }

    public function sign(Request $request, HourFormDesk $forms): RedirectResponse
    {
        $this->open($request, Ability::SignHourForms);
        $request->validate(['read' => ['accepted']], ['read.*' => 'Read every colour and every time first, and tick it.']);
        $forms->sign($this->named($request, 'hourform'), $this->me($request));

        return $this->kept('The colours are signed', 'The board uses them from now on. Patients with an old colour have to be looked at again.');
    }

    public function drop(Request $request, HourFormDesk $forms): RedirectResponse
    {
        $this->open($request, Ability::WriteHourForms);
        $forms->off($this->named($request, 'hourform'), $this->me($request));

        return $this->kept('It is taken away', 'Colours that were given stay written down.');
    }

    public function addBay(Request $request, BoardDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::WriteHourForms);
        $said = $request->validate(['name' => ['required', 'string', 'max:30'], 'many' => ['required', 'boolean']], ['name.*' => 'Write the name of the place, at most 30 letters.', 'many.*' => 'Choose for how many people it is.']);
        $desk->addBay($this->plain($said['name']), $request->boolean('many'), $this->me($request));

        return $this->kept('Added', 'It stands on the board.');
    }

    public function dropBay(Request $request, BoardDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::WriteHourForms);
        $desk->dropBay($this->named($request, 'arrivalbay'), $this->me($request));

        return $this->kept('Taken away', 'Who was in it stays written down.');
    }

    private function said(string $title, string $text): RedirectResponse
    {
        return to_route('centre.emergency-board')->with('message', $this->done($title, $text));
    }

    private function kept(string $title, string $text): RedirectResponse
    {
        return to_route('centre.emergency-board.setup')->with('message', $this->done($title, $text));
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function open(Request $request, Ability $ability = Ability::RunFirstHour): void
    {
        $this->allow($request, $ability);
        abort_unless(app(BoardDesk::class)->on($this->centre($request)), 404);
    }
}
