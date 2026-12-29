<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Country\Country;
use App\Prices\Money;
use App\Wards\EstimateDesk;
use App\Wards\PriceDesk;
use App\Wards\PriceReport;
use App\Wards\WardRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** What a stay costs: the lists of the hospital, its rule for deposits, and estimates. */
final class StayPricesController extends CentreController
{
    public function index(Request $request): Response
    {
        $this->open($request, Ability::CountStays, Ability::WriteStayPrices);

        return Inertia::render('centre/StayPrices', [...$this->frame($request), 'board' => app(PriceReport::class)->board($this->centre($request), $this->me($request))]);
    }

    public function addItem(Request $request, WardRules $rules): RedirectResponse
    {
        $this->open($request, Ability::WriteStayPrices);
        $said = $request->validate(['name' => ['required', 'string', 'min:2', 'max:100'], 'unit' => ['required', Rule::in(array_keys($rules->units))], 'ward' => ['nullable', 'uuid']], ['name.*' => 'Write what it is, in your own words.', 'unit.*' => 'Choose how it is counted.']);
        app(PriceDesk::class)->item($this->plain($said['name']), $said['unit'], $said['ward'] ?? null, $this->me($request));

        return back()->with('message', $this->done('It is there', 'Now write its price in a list.'));
    }

    public function itemOff(Request $request): RedirectResponse
    {
        $this->open($request, Ability::WriteStayPrices);
        app(PriceDesk::class)->itemOff($this->named($request, 'piece'), $this->me($request));

        return back()->with('message', $this->done('Not sold any more', 'Old lists and estimates keep it.'));
    }

    public function rule(Request $request): RedirectResponse
    {
        $this->open($request, Ability::AgreeStayPrices);
        $said = $request->validate([
            'who' => ['required', Rule::in(['own', 'aid'])], 'way' => ['required', Rule::in(['none', 'part', 'fixed'])], 'percent' => ['required_if:way,part', 'nullable', 'integer', 'between:1,100'], 'cents' => ['required_if:way,fixed', 'nullable', 'string', 'max:15'],
        ], ['percent.*' => 'Write a number from 1 to 100.', 'cents.*' => 'Write an amount.']);
        $cents = $said['way'] === 'fixed' ? $this->money('cents', (string) $said['cents']) : null;
        $cents === 0 && throw ValidationException::withMessages(['cents' => 'Write an amount, or choose "Ask for nothing".']);
        app(PriceDesk::class)->rule($said['who'], $said['way'], isset($said['percent']) ? (int) $said['percent'] : null, $cents, $this->me($request));

        return back()->with('message', $this->done('The rule is saved', 'It only proposes an amount. A person asks for it, and nobody is sent away.'));
    }

    public function start(Request $request): RedirectResponse
    {
        $this->open($request, Ability::WriteStayPrices);
        $said = $request->validate([
            'own' => ['required', 'boolean'], 'scheme' => ['nullable', 'string', 'max:80'], 'plan' => ['nullable', 'string', 'max:80'], 'from' => ['required', 'date_format:Y-m-d'], 'copy' => ['nullable', 'uuid'], 'raise' => ['nullable', 'string', 'max:6', 'regex:/^-?\d{1,2}([.,]\d{1,2})?$/'],
        ], ['from.*' => 'Choose the first day.', 'raise.*' => 'Write a percentage, like 5 or 4,5.']);
        $scheme = $said['own'] ? null : $this->plain($said['scheme'] ?? '');
        $scheme === '' && throw ValidationException::withMessages(['scheme' => 'Write the name of the medical aid, as it stands in the files of your patients.']);
        $plan = $scheme === null ? '' : $this->plain($said['plan'] ?? '');
        $list = app(PriceDesk::class)->start($scheme, $plan === '' ? null : $plan, $said['from'], $said['copy'] ?? null, (int) round((float) str_replace(',', '.', $said['raise'] ?? '0') * 100), $this->country($request), $this->me($request));

        return to_route('centre.pricelist', $list->id)->with('message', $this->done('The list is there', 'Write the prices. Nobody uses it before a second person said yes.'));
    }

    public function show(Request $request): Response
    {
        $this->open($request, Ability::CountStays, Ability::WriteStayPrices);

        return Inertia::render('centre/StayPriceList', [...$this->frame($request), 'sheet' => app(PriceReport::class)->list($this->named($request, 'pricelist'), $this->centre($request), $this->me($request))]);
    }

    public function prices(Request $request): RedirectResponse
    {
        $this->open($request, Ability::WriteStayPrices);
        $said = $request->validate(['prices' => ['required', 'array', 'max:600'], 'prices.*' => ['nullable', 'string', 'max:15'], 'from' => ['nullable', 'date_format:Y-m-d']]);
        $prices = [];

        foreach ($said['prices'] as $item => $typed) {
            str((string) $item)->isUuid() || abort(404);
            $prices[$item] = trim((string) $typed) === '' ? null : $this->money("prices.{$item}", (string) $typed);
        }

        isset($said['from']) && app(PriceDesk::class)->day($this->named($request, 'pricelist'), $said['from'], $this->country($request), $this->me($request));
        app(PriceDesk::class)->prices($this->named($request, 'pricelist'), $prices, $this->me($request));

        return $this->back($request, 'The prices are saved', 'Look at them once more, then send the list.');
    }

    public function paste(Request $request): RedirectResponse
    {
        $this->open($request, Ability::WriteStayPrices);
        $text = (string) $request->validate(['text' => ['required', 'string', 'max:100000']], ['text.*' => 'Paste the lines first.'])['text'];
        $many = app(PriceDesk::class)->paste($this->named($request, 'pricelist'), $text, $this->me($request));

        return $this->back($request, $many === 1 ? '1 price is taken' : "{$many} prices are taken", 'Compare a few of them with your own file.');
    }

    public function step(Request $request): RedirectResponse
    {
        $step = $request->validate(['step' => ['required', Rule::in(['send', 'agree', 'back', 'drop'])], 'why' => ['required_if:step,back', 'nullable', 'string', 'min:3', 'max:200']], ['why.*' => 'Write what has to change.']);
        $this->open($request, ...($step['step'] === 'agree' ? [Ability::AgreeStayPrices] : [Ability::WriteStayPrices, Ability::AgreeStayPrices]));
        $desk = app(PriceDesk::class);
        [$id, $me] = [$this->named($request, 'pricelist'), $this->me($request)];

        match ($step['step']) {
            'send' => $desk->send($id, $me),
            'agree' => $desk->agree($id, $this->country($request), $me),
            'back' => $desk->sendBack($id, $this->plain((string) $step['why']), $me),
            default => $desk->drop($id, $me),
        };

        return $step['step'] === 'drop' ? to_route('centre.stayprices')->with('message', $this->done('The list is gone', 'Nobody had used it.')) : $this->back($request, ...match ($step['step']) {
            'send' => ['It waits for a yes', 'Tell a second person. Until then the old prices count.'],
            'agree' => ['The list is agreed', 'It counts from its first day on. Nobody can change it any more.'],
            default => ['It can be changed again', 'The old prices still count.'],
        });
    }

    public function estimate(Request $request): Response
    {
        $this->open($request, Ability::CountStays);

        return Inertia::render('centre/Estimate', [...$this->frame($request), 'page' => app(PriceReport::class)->estimate($this->named($request, 'coming'), $this->centre($request), $this->me($request))]);
    }

    public function make(Request $request): RedirectResponse
    {
        $this->open($request, Ability::CountStays);
        $said = $request->validate([
            'list' => ['required', 'uuid'], 'counts' => ['required', 'array', 'min:1', 'max:100'], 'counts.*' => ['required', 'integer', 'min:0', 'max:100000'], 'least' => ['required', 'string', 'max:15'], 'most' => ['required', 'string', 'max:15'], 'words' => ['nullable', 'string', 'max:300'], 'key' => ['required', 'uuid'],
        ], ['list.*' => 'Choose a price list.', 'counts.*' => 'Choose what this stay will have, with whole numbers.', 'least.*' => 'Write what the patient pays at least. 0 is fine.', 'most.*' => 'Write what the patient pays at most.']);
        array_all(array_keys($said['counts']), fn (int|string $k): bool => str((string) $k)->isUuid()) || abort(404);
        app(EstimateDesk::class)->make($this->named($request, 'coming'), $said['list'], array_map(intval(...), $said['counts']), $this->money('least', $said['least']), $this->money('most', $said['most']), $this->plain($said['words'] ?? ''), $said['key'], $this->me($request));

        return to_route('centre.estimate', $this->named($request, 'coming'))->with('message', $this->done('The patient can see it now', 'As an estimate, never as a promise.'));
    }

    public function bills(Request $request): RedirectResponse
    {
        $this->open($request, Ability::CountStays);
        $said = $request->validate(['bills' => ['present', 'array', 'max:60'], 'bills.*' => ['uuid']]);
        app(EstimateDesk::class)->bills($this->named($request, 'coming'), array_values($said['bills']), $this->me($request));

        return to_route('centre.estimate', $this->named($request, 'coming'))->with('message', $this->done('Written down', 'Now you see how close the estimate was.'));
    }

    private function back(Request $request, string $title, string $text): RedirectResponse
    {
        return to_route('centre.pricelist', $this->named($request, 'pricelist'))->with('message', $this->done($title, $text));
    }

    private function money(string $field, string $typed): int
    {
        if (preg_match('/^0+([.,]0+)?$/', trim($typed)) === 1) {
            return 0;
        }

        try {
            return Money::parse(trim($typed));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }

    private function plain(string $typed): string
    {
        return str($typed)->squish()->toString();
    }

    private function country(Request $request): Country
    {
        return Country::of($this->centre($request)->country);
    }

    private function open(Request $request, Ability ...$one): void
    {
        abort_unless(array_any($one, fn (Ability $a): bool => $this->me($request)->may($a)), 403);
        abort_unless(app(PriceDesk::class)->on($this->centre($request)), 404);
    }
}
