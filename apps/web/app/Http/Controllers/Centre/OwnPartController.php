<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Bills\Bill;
use App\Bills\BillPost;
use App\Country\Country;
use App\OwnPart\OwnMoney;
use App\OwnPart\OwnPartReport;
use App\OwnPart\OwnPartRules;
use App\Prices\Money;
use App\Refusal;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** What patients pay themselves: own parts, and questions about bills. */
final class OwnPartController extends CentreController
{
    public function index(Request $request, OwnPartReport $report): Response
    {
        $this->open($request, Ability::SeeBills);

        return Inertia::render('centre/OwnParts', [...$this->frame($request), 'page' => $report->page($this->centre($request)), 'maySend' => $this->me($request)->may(Ability::MakeBills)]);
    }

    public function store(Request $request, OwnMoney $money, OwnPartRules $rules, BillPost $post): RedirectResponse
    {
        $this->open($request, Ability::MakeBills);
        $said = $request->validate([
            'amount' => ['bail', 'required', 'string', 'max:20', function (string $field, mixed $value, Closure $fail): void {
                try {
                    Money::parse((string) $value);
                } catch (InvalidArgumentException $e) {
                    $fail($e->getMessage());
                }
            }],
            'why' => ['required', Rule::in(array_keys($rules->why))], 'words' => ['nullable', 'string', 'max:300'], 'looked' => ['boolean'], 'send' => ['boolean'],
        ], ['amount.required' => 'Type how much the patient pays.', 'why.*' => 'Choose why.', 'words.*' => 'Use at most 300 letters.']);
        $id = $this->named($request, 'bill');
        $money->set($id, Money::parse($said['amount']), $said['why'], str($said['words'] ?? '')->squish()->toString(), $request->boolean('looked'), $this->me($request));

        if (! $request->boolean('send')) {
            return to_route('centre.bill', $id)->with('message', $this->done('The own part is written down', 'The patient sees it in the account now. No message went out.'));
        }

        try {
            $post->send(Bill::query()->findOrFail($id), Country::of($this->centre($request)->country), $this->me($request));
        } catch (Refusal $no) {
            return to_route('centre.bill', $id)->with('message', ['kind' => 'stopped', 'title' => 'Written down, but not sent', 'text' => $no->getMessage()]);
        }

        return to_route('centre.bill', $id)->with('message', $this->done('Written down, and the message is on its way', 'It says the amount, never what was done.'));
    }

    public function destroy(Request $request, OwnMoney $money): RedirectResponse
    {
        $this->open($request, Ability::MakeBills);
        $money->takeBack($this->named($request, 'bill'), $this->me($request));

        return to_route('centre.bill', $this->named($request, 'bill'))->with('message', $this->done('Taken back', 'The patient pays nothing now. What was paid stays on the bill.'));
    }

    public function answer(Request $request, OwnMoney $money): RedirectResponse
    {
        $this->open($request, Ability::MakeBills);
        $said = $request->validate(['words' => ['required', 'string', 'min:2', 'max:1000'], 'key' => ['required', 'uuid']], ['words.*' => 'Write an answer, at most 1000 letters.']);
        $money->answer($this->named($request, 'bill'), trim($said['words']), $said['key'], $this->me($request));

        return back()->with('message', $this->done('Your answer is there', 'The patient reads it with the bill.'));
    }

    private function open(Request $request, Ability $ability): void
    {
        abort_unless(app(OwnMoney::class)->on($this->centre($request)), 404);
        $this->allow($request, $ability);
    }
}
