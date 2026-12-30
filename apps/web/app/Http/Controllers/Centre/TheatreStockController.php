<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\TheatreStock\TheatreStockDesk;
use App\TheatreStock\TheatreStockPages;
use App\TheatreStock\TheatreStockRules;
use App\Wards\PriceDesk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** What an operation used: implants by batch, things that were opened, and the time. */
final class TheatreStockController extends CentreController
{
    private const array KEY = ['key' => ['required', 'uuid']];

    public function index(Request $request, TheatreStockPages $pages): Response
    {
        $this->open($request);
        $find = $request->validate(['find' => ['nullable', 'string', 'max:200']])['find'] ?? '';

        return Inertia::render('centre/TheatreStock', [...$this->frame($request), 'board' => $pages->board(trim((string) $find), $this->centre($request), $this->me($request))]);
    }

    public function show(Request $request, TheatreStockPages $pages): Response
    {
        $this->open($request, Ability::SeeTheatre);

        return Inertia::render('centre/TheatreUsed', [...$this->frame($request), 'file' => $pages->case($this->named($request, 'theatrecase'), $this->centre($request), $this->me($request))]);
    }

    public function look(Request $request, TheatreStockDesk $desk): JsonResponse
    {
        $this->open($request, Ability::UseTheatreThings);
        $said = $request->validate(['code' => ['required', 'string', 'max:200'], 'side' => ['nullable', 'string', 'max:5']]);

        return new JsonResponse(['thing' => $desk->look($said['code'], $this->centre($request), $said['side'] ?? null)]);
    }

    public function write(Request $request, TheatreStockDesk $desk, TheatreStockRules $rules): RedirectResponse
    {
        $this->open($request, Ability::UseTheatreThings);
        $brought = $request->input('stock') === null;
        $said = $request->validate([...self::KEY, 'way' => ['required', Rule::in(array_keys($rules->ways))], 'amount' => ['required', 'integer', 'min:1', "max:{$rules->number('most')}"], 'stock' => ['nullable', 'uuid'], 'item' => ['nullable', 'uuid'], 'name' => [Rule::requiredIf($brought && $request->input('item') === null), 'nullable', 'string', 'min:3', 'max:120'], 'code' => ['nullable', 'digits_between:8,14'], 'batch' => ['nullable', 'string', 'max:40'], 'ends' => ['nullable', 'date_format:Y-m-d'], 'brought' => [Rule::requiredIf($brought), 'nullable', 'string', 'min:2', 'max:120'], 'serial' => ['nullable', 'string', 'max:40'], 'place' => ['nullable', 'string', 'max:120'], 'over' => ['nullable', 'string', 'max:300'], 'scanned' => ['required', 'boolean']],
            ['way.*' => 'Choose what happened with it.', 'amount.*' => "How many? 1 to {$rules->number('most')}.", 'name.*' => 'Write what it is, as it stands on the label.', 'brought.*' => 'Write who brought it.', 'batch.*' => 'At most 40 letters.', 'serial.*' => 'At most 40 letters.', 'ends.*' => 'Choose the end date from the label.', 'place.*' => 'At most 120 letters.', 'over.*' => 'At most 300 letters.']);
        $words = fn (string $k): string => $this->plain((string) ($said[$k] ?? ''));
        $desk->write($id = $this->named($request, 'theatrecase'), ['way' => $said['way'], 'amount' => (int) $said['amount'], 'stock' => $said['stock'] ?? null, 'item' => $said['item'] ?? null, 'name' => $words('name'), 'code' => $said['code'] ?? null, 'batch' => $words('batch'), 'ends' => $said['ends'] ?? null, 'brought' => $words('brought'), 'serial' => $words('serial'), 'place' => $words('place'), 'over' => $words('over'), 'scanned' => (bool) $said['scanned'], 'key' => $said['key']], $this->centre($request), $this->me($request));

        return $this->one($id, 'Written down', $said['way'] === 'stays' ? 'It can be found by its batch. The patient reads it when the note is signed.' : 'The shelf counts it too.');
    }

    public function undo(Request $request, TheatreStockDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::UseTheatreThings);
        $said = $request->validate(['words' => ['required', 'string', 'min:3', 'max:200']], ['words.*' => 'Write why it was wrong.']);
        $desk->undo($id = $this->named($request, 'theatrecase'), $this->named($request, 'theatreuse'), $this->plain($said['words']), $this->centre($request), $this->me($request));

        return $this->one($id, 'Taken back', 'The line stays readable.');
    }

    public function out(Request $request, TheatreStockDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::UseTheatreThings);
        $said = $request->validate(['words' => ['required', 'string', 'min:3', 'max:200']], ['words.*' => 'Write why it came out, and where it went.']);
        $desk->out($id = $this->named($request, 'theatrecase'), $this->named($request, 'theatreuse'), $this->plain($said['words']), $this->me($request));

        return $this->one($id, 'Written down as taken out', 'It is not on the list of the patient any more.');
    }

    public function time(Request $request, TheatreStockDesk $desk, TheatreStockRules $rules): RedirectResponse
    {
        $this->open($request, Ability::UseTheatreThings);
        $said = $request->validate([...self::KEY, 'moment' => ['required', Rule::in(array_keys($rules->moments))], 'at' => ['nullable', 'date_format:Y-m-d H:i']], ['at.*' => 'Choose the day and the time.']);
        $desk->time($id = $this->named($request, 'theatrecase'), $said['moment'], $said['at'] ?? null, $said['key'], $this->centre($request), $this->me($request));

        return $this->one($id, 'The time is written down', $rules->moments[$said['moment']].'.');
    }

    public function settle(Request $request, TheatreStockDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SettleTheatreThings);
        $said = $request->validate(['words' => ['required', 'string', 'min:2', 'max:200']], ['words.*' => 'Write the number of the order or the bill.']);
        $desk->settle($this->named($request, 'theatreuse'), $this->plain($said['words']), $this->me($request));

        return $this->kept('Off the list', 'With your name and the number.');
    }

    public function rule(Request $request, TheatreStockDesk $desk, TheatreStockRules $rules): RedirectResponse
    {
        $this->open($request, Ability::WriteStayPrices);
        abort_unless(app(PriceDesk::class)->on($this->centre($request)), 404);
        $free = $request->boolean('free');
        $moment = [Rule::requiredIf(! $free), 'nullable', Rule::in(array_keys($rules->moments))];
        $said = $request->validate([...self::KEY, 'free' => ['required', 'boolean'], 'item' => [Rule::requiredIf(! $free), 'nullable', 'uuid'], 'since' => $moment, 'till' => $moment, 'step' => [Rule::requiredIf(! $free), 'nullable', 'integer', 'min:1', "max:{$rules->number('mostStep')}"], 'least' => ['nullable', 'integer', 'min:0', "max:{$rules->number('mostLeast')}"]], ['item.*' => 'Choose the price.', 'since.*' => 'Choose when it begins.', 'till.*' => 'Choose when it ends.', 'step.*' => "1 to {$rules->number('mostStep')} minutes.", 'least.*' => "0 to {$rules->number('mostLeast')} minutes."]);
        $desk->rule($free ? null : ['item' => $said['item'], 'since' => $said['since'], 'till' => $said['till'], 'step' => (int) $said['step'], 'least' => (int) ($said['least'] ?? 0)], $said['key'], $this->me($request));

        return $this->kept('Saved', $free ? 'Time is not offered for the costs any more.' : 'It counts for every operation that is counted from now on.');
    }

    private function one(string $id, string $title, string $text): RedirectResponse
    {
        return to_route('centre.theatre.used', $id)->with('message', $this->done($title, $text));
    }

    private function kept(string $title, string $text): RedirectResponse
    {
        return to_route('centre.theatre.things')->with('message', $this->done($title, $text));
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function open(Request $request, Ability $ability = Ability::FindImplants): void
    {
        $this->allow($request, $ability);
        abort_unless(app(TheatreStockDesk::class)->on($this->centre($request)), 404);
    }
}
