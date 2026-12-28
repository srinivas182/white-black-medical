<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Hosting\CostDesk;
use App\Hosting\HostingRules;
use App\Hosting\RoomReport;
use App\Prices\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** How full this cell is, and what one centre costs. */
final class RoomController extends HqController
{
    public function index(Request $request, RoomReport $report, CostDesk $costs): Response
    {
        $this->allow($request, HqAbility::SeeCosts);

        return Inertia::render('hq/Room', [...$this->frame($request), 'page' => $report->page($this->me($request)->may(HqAbility::ManageSettings)), 'costs' => $costs->page($this->me($request)->may(HqAbility::ManageSettings))]);
    }

    public function store(Request $request, HostingRules $rules, RoomReport $report): RedirectResponse
    {
        $this->allow($request, HqAbility::ManageSettings);
        $said = $request->validate(['key' => ['required', Rule::in(array_keys($rules->numbers))], 'value' => ['nullable', 'string', 'max:15'], 'source' => ['required', 'string', 'min:3', 'max:200']], ['source.*' => 'Say where it comes from: the offer, the invoice or the test, with its day.']);
        $report->set($said['key'], $this->number($rules->numbers[$said['key']]['kind'], trim((string) ($said['value'] ?? ''))), str($said['source'])->squish()->toString(), $this->me($request));

        return back()->with('message', $this->done('Written down', 'The page has counted again.'));
    }

    private function number(string $kind, string $typed): ?int
    {
        if ($typed === '') {
            return null;
        }

        if ($kind === 'number') {
            return preg_match('/^[1-9]\d{0,6}$/', $typed) === 1 ? (int) $typed : throw ValidationException::withMessages(['value' => 'Type a whole number, without a sign.']);
        }

        // Nothing to pay is an answer too.
        if (preg_match('/^0+([.,]0+)?$/', $typed) === 1) {
            return 0;
        }

        try {
            return Money::parse($typed);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['value' => $e->getMessage()]);
        }
    }
}
