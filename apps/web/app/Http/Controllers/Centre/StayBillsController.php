<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Country\Country;
use App\Prices\Money;
use App\Prices\Service;
use App\StayFinal\FinalDesk;
use App\StayFinal\FinalLimits;
use App\StayFinal\FinalPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** One bill for a stay: found by the program, checked and closed by a person. */
final class StayBillsController extends CentreController
{
    public function index(Request $request, FinalPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/StayBills', [...$this->frame($request), 'board' => $pages->board($this->centre($request), $this->me($request))]);
    }

    public function show(Request $request, FinalPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/StayBill', [...$this->frame($request), 'file' => $pages->file($this->named($request, 'billstay'), $this->centre($request), $this->me($request))]);
    }

    public function write(Request $request, FinalDesk $desk, FinalLimits $limits): RedirectResponse
    {
        $this->open($request);
        $most = $limits->number('mostOf');
        $said = $request->validate(['list' => ['required', 'uuid'], 'lines' => ['present', 'array', "max:{$limits->number('mostLines')}"], 'lines.*.item' => ['required', 'uuid'], 'lines.*.count' => ['required', 'integer', 'min:0', "max:{$most}"], 'lines.*.why' => ['nullable', 'string', 'max:200'], 'left' => ['present', 'array'], 'left.*.key' => ['required', 'string', 'max:120'], 'left.*.why' => ['nullable', 'string', 'max:200'], 'words' => ['nullable', 'string', 'max:400'], 'key' => ['required', 'uuid']],
            ['list.*' => 'Choose the price list.', 'lines.*.count.*' => "A whole number from 0 to {$most}.", 'lines.*.why.*' => 'At most 200 letters.', 'left.*.why.*' => 'At most 200 letters.', 'words.*' => 'At most 400 letters.', 'lines.max' => 'Too many lines.']);
        $lines = array_values(array_map(fn (array $l): array => ['item' => (string) $l['item'], 'count' => (int) $l['count'], 'why' => $this->plain((string) ($l['why'] ?? ''))], $said['lines']));
        $left = array_map(fn (array $l): string => $this->plain((string) ($l['why'] ?? '')), array_column($said['left'], null, 'key'));
        $words = $this->plain((string) ($said['words'] ?? ''));
        $desk->write($this->named($request, 'billstay'), ['list' => $said['list'], 'lines' => $lines, 'left' => $left, 'words' => $words === '' ? null : $words, 'key' => $said['key']], $this->centre($request), $this->me($request));

        return $this->one($request, 'The draft is saved', 'The patient does not see it. Now somebody checks and closes it.');
    }

    public function none(Request $request, FinalDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::MakeBills);
        $said = $request->validate(['why' => ['required', 'string', 'min:3', 'max:200'], 'key' => ['required', 'uuid']], ['why.*' => 'Say why, in a few words.']);
        $desk->none($this->named($request, 'billstay'), $this->plain($said['why']), $said['key'], $this->me($request));

        return $this->one($request, 'No bill from here', 'It is off the list. You can still write a bill later.');
    }

    public function close(Request $request, FinalDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::MakeBills);
        $said = $request->validate(['draft' => ['required', 'uuid'], 'read' => ['accepted'], 'others' => ['accepted'], 'billTo' => ['nullable', 'string', 'max:300']], ['read.*' => 'Compare every line first, and tick it.', 'others.*' => 'Look at the other bills first, and tick it.', 'billTo.*' => 'At most 300 letters.']);
        $bill = $desk->close($this->named($request, 'billstay'), $said['draft'], trim((string) ($said['billTo'] ?? '')), $this->centre($request), $this->me($request));

        return $this->one($request, "Bill {$bill->number} is made", 'Nothing went out by itself. Now the deposit, the own part, and how to pay.');
    }

    public function deposit(Request $request, FinalDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::MakeBills);
        $said = $request->validate(['key' => ['required', 'uuid']]);
        $cents = $desk->deposit($this->named($request, 'billstay'), $said['key'], $this->centre($request), $this->me($request));

        return $this->one($request, 'The deposit pays the bill', Money::text($cents, Country::of($this->centre($request)->country)->sign).' went to the bill. What is left goes back on the page of the admission.');
    }

    public function vat(Request $request, FinalDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::ManagePrices);
        $said = $request->validate(['kind' => ['required', Rule::in(Service::VAT_KINDS)]], ['kind.*' => 'Choose one.']);
        $desk->vat($this->named($request, 'stayitem'), $said['kind'], $this->me($request));

        return back()->with('message', $this->done('Written down', 'It counts for the next bills too.'));
    }

    private function one(Request $request, string $title, string $text): RedirectResponse
    {
        return to_route('centre.staybill', $this->named($request, 'billstay'))->with('message', $this->done($title, $text));
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function open(Request $request, ?Ability $ability = null): void
    {
        // Who works with bills reads it too, and does not have to belong to a ward.
        $this->allow($request, $ability ?? Ability::WriteStayBills);
        abort_unless(app(FinalDesk::class)->on($this->centre($request)), 404);
    }
}
