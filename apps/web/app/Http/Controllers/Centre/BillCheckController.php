<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\BillCheck\CheckDesk;
use App\BillCheck\CheckPages;
use App\BillCheck\CheckRules;
use App\Prices\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Every bill of a stay beside the bill of the system of before. */
final class BillCheckController extends CentreController
{
    public function index(Request $request, CheckPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/BillCheck', [...$this->frame($request), 'board' => $pages->board($this->centre($request), $this->me($request))]);
    }

    public function show(Request $request, CheckPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/BillCheckStay', [...$this->frame($request), 'file' => $pages->file($this->named($request, 'billstay'), $request->boolean('aids'), $this->centre($request), $this->me($request))]);
    }

    public function say(Request $request, CheckDesk $desk, CheckRules $rules): RedirectResponse
    {
        $this->open($request);
        $most = $rules->number('mostCount');
        $said = $request->validate(['lines' => ['required', 'array', "max:{$rules->number('mostLines')}"], 'lines.*.words' => ['required', 'string', 'max:120'], 'lines.*.count' => ['nullable', 'integer', 'min:0', "max:{$most}"], 'lines.*.amount' => ['required', 'string', 'max:30'], 'lines.*.item' => ['required', 'string', 'max:40'], 'total' => ['required', 'string', 'max:30'], 'key' => ['required', 'uuid']],
            ['lines.required' => 'Write at least one line.', 'lines.max' => 'Too many lines.', 'lines.*.words.*' => 'Write what it is, at most 120 letters.', 'lines.*.count.*' => 'A whole number, or empty when the old bill shows none.', 'lines.*.amount.*' => 'Type the amount of this line.', 'lines.*.item.*' => 'Choose what it is here.', 'total.*' => 'Type the total that stands on the old bill.']);
        $errors = $lines = [];

        foreach (array_values($said['lines']) as $i => $l) {
            $cents = $this->cents((string) $l['amount']);
            $cents === null && $errors["lines.{$i}.amount"] = 'Type it like 2450 or 2450,50. A discount has a minus in front.';
            $item = (string) $l['item'];
            $item === 'none' || str($item)->isUuid() || $errors["lines.{$i}.item"] = 'Choose what it is here.';
            $lines[] = ['words' => $this->plain((string) $l['words']), 'count' => isset($l['count']) ? (int) $l['count'] : null, 'cents' => $cents ?? 0, 'item' => $item === 'none' ? null : $item];
        }

        $total = $this->cents((string) $said['total']) ?? 0;
        $this->cents((string) $said['total']) === null && $errors['total'] = 'Type it like 2450 or 2450,50.';
        $errors === [] || throw ValidationException::withMessages($errors);
        $desk->say($this->named($request, 'billstay'), $lines, $total, $said['key'], $this->me($request));

        return $this->one($request, 'The old bill is written down', 'Now you see both side by side.');
    }

    public function reason(Request $request, CheckDesk $desk, CheckRules $rules): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['print' => ['required', 'string', 'size:64'], 'reason' => ['required', Rule::in(array_keys($rules->reasons))], 'words' => ['nullable', 'string', 'min:3', 'max:300']], ['reason.*' => 'Choose why.', 'words.*' => 'Write 3 to 300 letters.']);
        $desk->reason($this->named($request, 'billstay'), $said['print'], $said['reason'], $this->plain((string) ($said['words'] ?? '')) ?: null, $this->me($request));

        return $this->one($request, 'Written down', $rules->reasons[$said['reason']]['next']);
    }

    public function again(Request $request, CheckDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::WriteStayBills);
        $desk->again($this->named($request, 'billstay'), $request->validate(['key' => ['required', 'uuid']])['key'], $this->centre($request), $this->me($request));

        return $this->one($request, 'Written again with the repaired prices', 'It is a draft. The old draft stays readable.');
    }

    public function fix(Request $request, CheckDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['list' => ['required', 'uuid'], 'item' => ['required', 'uuid'], 'cents' => ['required', 'string', 'max:30'], 'words' => ['required', 'string', 'min:3', 'max:300'], 'key' => ['required', 'uuid']], ['cents.*' => 'Type the right price.', 'words.*' => 'Write where the right price stands, 3 to 300 letters.']);
        $desk->fix($said['list'], $said['item'], $this->price($said['cents']), $this->plain($said['words']), $said['key'], $this->me($request));

        return to_route('centre.billcheck')->with('message', $this->done('A second person has to say yes', 'Until then the old price counts.'));
    }

    public function step(Request $request, CheckDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::AgreeStayPrices);
        $id = $this->named($request, 'pricefix');

        if ($request->route('step') === 'no') {
            $desk->no($id, $this->plain($request->validate(['words' => ['required', 'string', 'min:3', 'max:300']], ['words.*' => 'Say why not, 3 to 300 letters.'])['words']), $this->me($request));

            return to_route('centre.billcheck')->with('message', $this->done('The price stays', 'Your words stand beside it.'));
        }

        $desk->yes($id, $this->price($request->validate(['cents' => ['required', 'string', 'max:30']], ['cents.*' => 'Type the price from the paper.'])['cents']), $this->me($request));

        return to_route('centre.billcheck')->with('message', $this->done('The price is repaired', 'Drafts can be written again now. Bills that are made stay as they are.'));
    }

    private function price(string $typed): int
    {
        $cents = $this->cents($typed);

        return $cents !== null && $cents >= 0 ? $cents : throw ValidationException::withMessages(['cents' => 'Type it like 2450 or 2450,50.']);
    }

    /** Null: not readable. "1,520" could be one or one thousand, so nobody guesses. */
    private function cents(string $typed): ?int
    {
        $typed = trim($typed);
        $minus = str_starts_with($typed, '-');

        try {
            return ($minus ? -1 : 1) * Money::parse($minus ? substr($typed, 1) : $typed);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    private function one(Request $request, string $title, string $text): RedirectResponse
    {
        return to_route('centre.billcheckstay', $this->named($request, 'billstay'))->with('message', $this->done($title, $text));
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function open(Request $request, Ability $ability = Ability::CheckBills): void
    {
        $this->allow($request, $ability);
        abort_unless(app(CheckDesk::class)->on($this->centre($request)), 404);
    }
}
