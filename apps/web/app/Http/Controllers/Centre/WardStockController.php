<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Country\Country;
use App\Shelf\ShelfRules;
use App\WardStock\ChargeDesk;
use App\WardStock\CupboardDesk;
use App\WardStock\CupboardPages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Cupboards of the wards, what was taken for a patient, and which price belongs to it. Website and care app. */
final class WardStockController extends CentreController
{
    private const string MOST = 'max:100000';

    public function index(Request $request): Response|JsonResponse
    {
        $this->open($request, Ability::SeeCupboards);
        $page = app(CupboardPages::class)->board($this->centre($request), $this->me($request));

        return $this->app($request) ? response()->json(['page' => $page]) : Inertia::render('centre/Cupboards', [...$this->frame($request), 'board' => $page]);
    }

    public function show(Request $request): Response|JsonResponse
    {
        $this->open($request, Ability::SeeCupboards);
        $page = app(CupboardPages::class)->cupboard($this->named($request, 'cupboard'), $this->centre($request), $this->me($request));

        return $this->app($request) ? response()->json(['page' => $page]) : Inertia::render('centre/Cupboard', [...$this->frame($request), 'cupboard' => $page]);
    }

    public function stay(Request $request): Response|JsonResponse
    {
        $this->open($request, $this->me($request)->may(Ability::CountStays) ? Ability::CountStays : Ability::SeeCupboards);
        $page = app(CupboardPages::class)->stay($this->named($request, 'stay'), $this->centre($request), $this->me($request));

        return $this->app($request) ? response()->json(['page' => $page]) : Inertia::render('centre/StayItems', [...$this->frame($request), 'items' => $page]);
    }

    public function prices(Request $request): Response
    {
        $this->money($request);

        return Inertia::render('centre/CupboardPrices', [...$this->frame($request), 'list' => app(CupboardPages::class)->prices($this->centre($request))]);
    }

    public function link(Request $request, ChargeDesk $desk): RedirectResponse
    {
        $this->money($request);
        $said = $request->validate(['item' => ['required', 'uuid'], 'free' => ['boolean'], 'price' => ['nullable', 'required_unless:free,true,1', 'uuid'], 'key' => ['required', 'uuid']], ['price.*' => 'Choose a price, or say that nothing is charged for it.', 'item.*' => 'Choose what it is.']);
        $desk->link($said['item'], $request->boolean('free') ? null : (string) $said['price'], $said['key'], $this->me($request));

        return to_route('centre.cupboardprices')->with('message', $this->done('Saved', 'It counts for everything that was used, also before.'));
    }

    public function openCupboard(Request $request, CupboardDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetUpCupboards);
        $said = $request->validate(['ward' => ['required', 'uuid'], 'name' => ['required', 'string', 'min:3', 'max:60'], 'locked' => ['required', 'boolean']], ['ward.*' => 'Choose a ward.', 'name.*' => 'Write a name, 3 to 60 letters.', 'locked.*' => 'Choose what kind of cupboard it is.']);
        $place = $desk->open($said['ward'], $this->plain($said['name']), (bool) $said['locked'], $this->me($request));

        return to_route('centre.cupboard', $place->id)->with('message', $this->done('The cupboard is open', 'Now write what should lie in it.'));
    }

    public function close(Request $request, CupboardDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetUpCupboards);
        $desk->close($this->cupboard($request, $desk), $this->me($request));

        return to_route('centre.cupboards')->with('message', $this->done('Closed', 'Its lines stay in the book.'));
    }

    public function level(Request $request, CupboardDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetUpCupboards);
        $said = $request->validate(['item' => ['required', 'uuid'], 'least' => ['required', 'integer', 'min:0', self::MOST], 'full' => ['required', 'integer', 'min:0', self::MOST], 'key' => ['required', 'uuid']], ['item.*' => 'Choose what it is.', 'least.*' => 'Write a whole number.', 'full.*' => 'Write a whole number.']);
        $desk->level($this->cupboard($request, $desk), $said['item'], (int) $said['least'], (int) $said['full'], $said['key'], $this->me($request));

        return $this->toCupboard($request, 'Saved', 'It counts from now on.');
    }

    public function send(Request $request, CupboardDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::FillCupboards);
        $desk->send($this->cupboard($request, $desk), $this->amounts($request, 'item'), $this->key($request), Country::of($this->centre($request)->country), $this->me($request));

        return $this->toCupboard($request, 'It is on the way', 'Somebody of the ward counts it and receives it.');
    }

    public function back(Request $request, CupboardDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::UseCupboards);
        $said = $request->validate(['stock' => ['required', 'uuid'], 'amount' => ['required', 'integer', 'min:1', self::MOST]], ['amount.*' => 'Write how many, as a whole number.']);
        $desk->back($this->cupboard($request, $desk), $said['stock'], (int) $said['amount'], $this->key($request), $this->me($request));

        return $this->toCupboard($request, 'It is on the way back', 'Somebody of the shelf counts it and receives it.');
    }

    public function receive(Request $request, CupboardDesk $desk): RedirectResponse|JsonResponse
    {
        $this->open($request, $this->me($request)->may(Ability::UseCupboards) ? Ability::UseCupboards : Ability::FillCupboards);
        $said = $request->validate(['received' => ['required', 'integer', 'min:0', self::MOST], 'words' => ['nullable', 'string', 'max:200']], ['received.*' => 'Write how many you have counted.', 'words.*' => 'At most 200 letters.']);
        $desk->receive($this->named($request, 'stocktrip'), (int) $said['received'], $this->plain($said['words'] ?? ''), $this->centre($request), $this->me($request));

        return $this->backTo($request, 'Received', 'Your name stands beside it.');
    }

    public function settle(Request $request, CupboardDesk $desk): RedirectResponse|JsonResponse
    {
        $this->open($request, Ability::FillCupboards);
        $words = $request->validate(['words' => ['required', 'string', 'min:3', 'max:200']], ['words.*' => 'Write what came out, 3 to 200 letters.'])['words'];
        $found = $request->route('end') === 'found';
        $desk->settle($this->named($request, 'stocktrip'), $found, $this->plain($words), (string) str()->uuid(), $this->me($request));

        return $this->backTo($request, $found ? 'Found' : 'Written off', $found ? 'It lies on the shelf again.' : 'It stands in the book as lost on the way.');
    }

    public function second(Request $request, CupboardDesk $desk): RedirectResponse|JsonResponse
    {
        $this->open($request, $this->me($request)->may(Ability::UseCupboards) ? Ability::UseCupboards : Ability::FillCupboards);
        $desk->second((int) $this->named($request, 'stockmove'), $this->centre($request), $this->me($request));

        return $this->backTo($request, 'Your name stands there too', 'The line is complete.');
    }

    public function take(Request $request, CupboardDesk $desk): RedirectResponse|JsonResponse
    {
        $this->open($request, Ability::UseCupboards);
        $cupboard = $request->validate(['cupboard' => ['required', 'uuid']], ['cupboard.*' => 'Choose a cupboard.'])['cupboard'];
        $desk->take($this->named($request, 'stay'), $cupboard, $this->amounts($request, 'stock'), $this->key($request), $this->centre($request), $this->me($request));

        return $request->input('to') === 'cupboard' && ! $this->app($request) ? to_route('centre.cupboard', $cupboard)->with('message', $this->done('Written down', 'The cupboard has counted down.')) : $this->toStay($request, 'Written down', 'The cupboard has counted down.');
    }

    public function undo(Request $request, CupboardDesk $desk): RedirectResponse|JsonResponse
    {
        $this->open($request, Ability::UseCupboards);
        $words = $request->validate(['words' => ['required', 'string', 'min:3', 'max:200']], ['words.*' => 'Write why, 3 to 200 letters.'])['words'];
        $desk->undo($this->named($request, 'stay'), $this->named($request, 'stockuse'), $this->plain($words), (string) str()->uuid(), $this->me($request));

        return $this->toStay($request, 'Taken back', 'Put it into the cupboard again. The book counts it there.');
    }

    public function count(Request $request, CupboardDesk $desk): RedirectResponse|JsonResponse
    {
        $this->open($request, Ability::UseCupboards);
        $said = $request->validate(['lines' => ['required', 'array', 'max:500'], 'lines.*.found' => ['nullable', 'integer', 'min:0', self::MOST], 'lines.*.why' => ['nullable', 'string', 'max:200']], ['lines.required' => 'Count at least one line.', 'lines.*.found.*' => 'Write a whole number.', 'lines.*.why.*' => 'At most 200 letters.']);
        $lines = [];

        foreach ($said['lines'] ?? [] as $id => $l) {
            str()->isUuid((string) $id) && $lines[(string) $id] = ['found' => isset($l['found']) ? (int) $l['found'] : null, 'why' => $this->plain($l['why'] ?? '')];
        }

        $different = $desk->count($this->cupboard($request, $desk), $lines, $this->key($request), $this->me($request));
        [$title, $text] = $different === 0 ? ['Counted', 'Everything fits.'] : ['Counted', $different === 1 ? 'One line did not fit. It stands in the book, with your reason.' : "{$different} lines did not fit. They stand in the book, with your reasons."];

        return $this->app($request) ? response()->json(['message' => $this->done($title, $text)]) : $this->toCupboard($request, $title, $text);
    }

    public function waste(Request $request, CupboardDesk $desk, ShelfRules $rules): RedirectResponse
    {
        $this->open($request, Ability::UseCupboards);
        $said = $request->validate(['stock' => ['required', 'uuid'], 'amount' => ['required', 'integer', 'min:1', self::MOST], 'why' => ['required', Rule::in($rules->wasteKeys())], 'words' => ['nullable', 'string', 'max:200']], ['amount.*' => 'Write how many, as a whole number.', 'why.*' => 'Choose why.', 'words.*' => 'At most 200 letters.']);
        $desk->waste($this->cupboard($request, $desk), $said['stock'], (int) $said['amount'], $said['why'], $this->plain($said['words'] ?? ''), $this->key($request), $this->me($request));

        return $this->toCupboard($request, 'Written down', 'It does not count any more.');
    }

    /** Of a ward that this person may see. */
    private function cupboard(Request $request, CupboardDesk $desk): string
    {
        $id = $this->named($request, 'cupboard');
        abort_unless($desk->sees($id, $this->centre($request), $this->me($request)), 404);

        return $id;
    }

    /** @return array<string, int> By item or by stock. An empty line does not count */
    private function amounts(Request $request, string $what): array
    {
        $said = $request->validate(['lines' => ['required', 'array', 'list', 'max:60'], "lines.*.{$what}" => ['required', 'uuid'], 'lines.*.amount' => ['required', 'integer', 'min:1', self::MOST]], ['lines.required' => 'Choose at least one thing.', 'lines.max' => 'At most 60 things at one time.', 'lines.*.amount.*' => 'Write how many, as a whole number.']);
        $out = [];

        foreach ($said['lines'] as $l) {
            $out[$l[$what]] = ($out[$l[$what]] ?? 0) + (int) $l['amount'];
        }

        return $out;
    }

    private function key(Request $request): string
    {
        return $request->validate(['key' => ['required', 'uuid']])['key'];
    }

    private function backTo(Request $request, string $title, string $text): RedirectResponse|JsonResponse
    {
        if ($this->app($request)) {
            return response()->json(['message' => $this->done($title, $text)]);
        }

        $to = $request->input('to');

        return (is_string($to) && str()->isUuid($to) ? to_route('centre.cupboard', $to) : to_route('centre.cupboards'))->with('message', $this->done($title, $text));
    }

    private function toStay(Request $request, string $title, string $text): RedirectResponse|JsonResponse
    {
        return $this->app($request) ? response()->json(['message' => $this->done($title, $text)]) : to_route('centre.stayitems', $this->named($request, 'stay'))->with('message', $this->done($title, $text));
    }

    private function toCupboard(Request $request, string $title, string $text): RedirectResponse
    {
        return to_route('centre.cupboard', $this->named($request, 'cupboard'))->with('message', $this->done($title, $text));
    }

    private function app(Request $request): bool
    {
        return $request->expectsJson() && ! $request->hasHeader('X-Inertia');
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function money(Request $request): void
    {
        abort_unless(app(ChargeDesk::class)->on($this->centre($request)), 404);
        $this->allow($request, Ability::WriteStayPrices);
    }

    private function open(Request $request, Ability $needs): void
    {
        abort_unless(app(CupboardDesk::class)->on($this->centre($request)), 404);
        $this->allow($request, $needs);
    }
}
