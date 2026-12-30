<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Bills\Bill;
use App\Country\Country;
use App\LocalMoney\LocalMoneyPages;
use App\LocalMoney\WayDesk;
use App\Prices\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Money of the own country: other ways to pay, with the own number, and a tax that changes. */
final class LocalMoneyController extends CentreController
{
    public function index(Request $request, LocalMoneyPages $pages): Response
    {
        $this->open($request, Ability::SeeBills);

        return Inertia::render('centre/LocalMoney', [...$this->frame($request), 'page' => $pages->centre($this->centre($request), $this->me($request))]);
    }

    public function ask(Request $request, WayDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetBills);
        $said = $request->validate(['number' => ['required', 'string', 'min:3', 'max:40'], 'name' => ['required', 'string', 'min:3', 'max:80']], ['number.*' => 'Type your number there.', 'name.*' => 'Type in whose name it is. The patient sees this name when paying.']);
        $new = $desk->ask($this->named($request, 'countryway'), $this->plain($said['number']), $this->plain($said['name']), $this->centre($request), $this->me($request));

        return back()->with('message', $new->state === 'agreed' && $new->starts_at?->isFuture() !== true ? $this->done('It stands on your bills now', 'Pay a small amount yourself first, and look if it arrives.') : $this->changeWords($new->state));
    }

    public function answer(Request $request, WayDesk $desk): RedirectResponse
    {
        $yes = $request->route('step') === 'yes';
        $this->open($request, $yes || ! $this->me($request)->may(Ability::SetBills) ? Ability::AgreeToMoneyChange : Ability::SetBills);
        $yes ? $desk->agree($this->named($request, 'centreway'), $this->me($request)) : $desk->stop($this->named($request, 'centreway'), $this->me($request));

        return back()->with('message', $yes ? $this->done('You said yes', 'It starts in 24 hours. Until then everybody can still stop it.') : $this->done('Stopped', 'This number is not shown to anybody now.'));
    }

    public function receive(Request $request, string $bill, WayDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::MakeBills);
        $said = $request->validate(['way' => ['required', 'uuid'], 'code' => ['required', 'string', 'max:40'], 'amount' => ['required', 'string', 'max:20'], 'seen' => ['accepted'], 'key' => ['required', 'uuid']],
            ['way.*' => 'Choose how the money came in.', 'code.*' => 'Type the code of the message.', 'amount.*' => 'Type the amount.', 'seen.*' => 'Look at your own phone or list first. A message on the phone of the patient can be old or made up.']);
        $payment = $desk->receive(Bill::query()->findOrFail($bill), $said['way'], $said['code'], $this->cents('amount', $said['amount']), $said['key'], $this->centre($request), $this->me($request));

        return to_route('centre.bill', $bill)->with('message', $this->done('The payment is written down', "Receipt {$payment->number} is on the bill."));
    }

    public function compare(Request $request, WayDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::MakeBills);
        $today = Country::of($this->centre($request)->country)->today();
        $said = $request->validate(['day' => ['required', 'date_format:Y-m-d', 'before:'.$today->toDateString(), 'after:'.$today->copy()->subDays(60)->toDateString()], 'there' => ['required', 'string', 'max:20'], 'words' => ['nullable', 'string', 'max:300']], ['day.*' => 'Choose a day that is over.', 'there.*' => 'Type the sum that the list of the service shows.', 'words.*' => 'At most 300 letters.']);
        $same = $desk->compare($this->named($request, 'countryway'), $said['day'], $this->cents('there', $said['there']), $this->plain($said['words'] ?? ''), $this->centre($request), $this->me($request));

        return back()->with('message', $same ? $this->done('The same', 'This day is finished.') : ['kind' => 'stopped', 'title' => 'It is not the same', 'text' => 'It is written down. Look at each code of this day before the next one begins.']);
    }

    private function cents(string $field, string $typed): int
    {
        try {
            return trim($typed) === '0' ? 0 : Money::parse($typed);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }

    private function open(Request $request, Ability $ability): void
    {
        $this->allow($request, $ability);
        abort_unless(app(WayDesk::class)->on($this->centre($request)), 404);
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }
}
