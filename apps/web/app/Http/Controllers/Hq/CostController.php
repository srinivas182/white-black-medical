<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Country\Country;
use App\Hosting\CostDesk;
use App\Prices\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** What a month may cost, and the bills of the hosting. Part of the page Room and cost. */
final class CostController extends HqController
{
    public function limit(Request $request, CostDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::ManageSettings);
        $said = $request->validate(['cell' => ['present', 'nullable', 'string', 'max:30'], 'value' => ['nullable', 'string', 'max:15'], 'source' => ['required', 'string', 'min:3', 'max:200']], ['source.*' => 'Say who decided it, or where it stands.']);
        $value = trim((string) ($said['value'] ?? ''));
        $desk->limit((string) $said['cell'], $value === '' ? null : $this->money($value), str($said['source'])->squish()->toString(), $this->me($request));

        return back()->with('message', $this->done('Written down', $value === '' ? 'Nobody gets a message about it any more.' : 'The person on call gets a message before it is reached.'));
    }

    public function charge(Request $request, CostDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::SeeCosts);
        $now = Country::here()->today();
        $said = $request->validate([
            'cell' => ['present', 'nullable', 'string', 'max:30'], 'month' => ['required', 'date_format:Y-m', 'after_or_equal:'.$now->copy()->startOfMonth()->subMonthsNoOverflow(11)->format('Y-m'), 'before_or_equal:'.$now->format('Y-m')],
            'value' => ['required', 'string', 'max:15'], 'source' => ['required', 'string', 'min:3', 'max:200'], 'key' => ['required', 'uuid'],
        ], ['month.*' => 'Choose the month that the bill is for.', 'value.*' => 'Type the amount without VAT.', 'source.*' => 'Say which bill it is, for example its number and day.']);
        $desk->charge((string) $said['cell'], $said['month'], $this->money(trim($said['value'])), str($said['source'])->squish()->toString(), $said['key'], $this->me($request));

        return back()->with('message', $this->done('The bill is written down', 'The page has counted again.'));
    }

    public function takeBack(Request $request, int $charge, CostDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::SeeCosts);
        $desk->takeBack($charge, str($request->validate(['why' => ['required', 'string', 'min:5', 'max:200']], ['why.*' => 'Say why, in a few words.'])['why'])->squish()->toString(), $this->me($request));

        return back()->with('message', $this->done('Taken back', 'The old line stays, with your reason beside it.'));
    }

    private function money(string $typed): int
    {
        try {
            return Money::parse($typed);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['value' => $e->getMessage()]);
        }
    }
}
