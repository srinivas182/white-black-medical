<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\AfterCare\AfterCarePages;
use App\AfterCare\CareFirst;
use App\Bills\Bill;
use App\Bills\BillMaker;
use App\Bills\BillPost;
use App\Bills\BillReport;
use App\Bills\BillSettings;
use App\Bills\CashDesk;
use App\Bills\Payment;
use App\Claims\Claim;
use App\Claims\ClaimDesk;
use App\Country\Country;
use App\Finance\MoneyCheck;
use App\Http\Requests\BillRequest;
use App\Http\Requests\PaymentRequest;
use App\Http\Requests\RefundRequest;
use App\LocalMoney\WayDesk;
use App\Look\Looks;
use App\Online\OnlinePayment;
use App\Online\PayLinks;
use App\Online\Refund;
use App\Online\Refunds;
use App\OwnPart\OwnMoney;
use App\OwnPart\OwnPartReport;
use App\Patients\Patient;
use App\Safety\MoneyChanges;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class BillsController extends CentreController
{
    public function index(Request $request, BillReport $report, MoneyChanges $changes): Response
    {
        $this->allow($request, Ability::SeeBills);
        $open = $request->boolean('open');
        $me = $this->me($request);
        $settings = BillSettings::current();

        return Inertia::render('centre/Bills', [
            ...$this->frame($request), ...$report->overview($this->centre($request), $open),
            'changes' => $changes->report($me, $this->country($request)),
            // Null: not here.
            'own' => app(OwnMoney::class)->on($this->centre($request)) ? app(OwnPartReport::class)->waiting($this->centre($request)) : null,
            'localMoney' => app(WayDesk::class)->on($this->centre($request)), 'onlyOpen' => $open, 'mayApprove' => $me->may(Ability::ApproveDiscounts),
            'settings' => $me->may(Ability::SetBills) ? ['address' => $settings->address ?? '', 'bank' => $settings->bank_details ?? '', 'percent' => (string) ($settings->free_discount / 100)] : null,
        ]);
    }

    public function create(Request $request, string $patient, BillReport $report): Response|RedirectResponse
    {
        $this->allow($request, Ability::MakeBills);
        $of = Patient::query()->findOrFail($patient);

        if (($why = app(CareFirst::class)->why($of->id)) !== null) {
            return to_route('centre.patient', $of->id)->with('message', ['kind' => 'stopped', 'title' => 'Not now', 'text' => $why]);
        }

        $after = $request->query('after');

        return Inertia::render('centre/NewBill', [...$this->frame($request), 'unnamed' => app(CareFirst::class)->on($this->centre($request)) ? app(AfterCarePages::class)->unnamed() : 0, 'after' => is_string($after) && str()->isUuid($after) ? app(AfterCarePages::class)->forBill($after, $of->id) : null, ...$report->form(Patient::query()->findOrFail($patient), $this->centre($request), str()->isUuid($request->query('visit')) ? $request->string('visit')->toString() : null)]);
    }

    public function store(BillRequest $request, string $patient, BillMaker $maker): RedirectResponse
    {
        $this->allow($request, Ability::MakeBills);
        $made = $maker->make($request->draft($patient), $this->centre($request), $this->me($request));

        return $made instanceof Bill
            ? to_route('centre.bill', $made->id)->with('message', $this->done("Bill {$made->number} is ready", 'Now write down how it is paid.'))
            : to_route('centre.bills')->with('message', $this->done('The discount is sent for a yes', 'The bill is made as soon as the owner or practice manager agrees.'));
    }

    public function show(Request $request, string $bill, BillReport $report): Response
    {
        $this->allow($request, Ability::SeeBills);

        return Inertia::render('centre/Bill', [
            ...$this->frame($request), 'bill' => $report->full(Bill::query()->findOrFail($bill)),
            // Null: no claim, or not for this person.
            'claim' => $this->me($request)->may(Ability::WorkClaims) && app(ClaimDesk::class)->on($this->centre($request)) ? Claim::query()->where('bill_id', $bill)->value('id') : null,
            'own' => app(OwnMoney::class)->on($this->centre($request)) ? app(OwnPartReport::class)->side(Bill::query()->findOrFail($bill), $this->centre($request)) : null,
            'ways' => app(WayDesk::class)->ready($this->centre($request)),
            'payLink' => $request->session()->get('payLink'), 'mayGiveBack' => $this->me($request)->may(Ability::GiveMoneyBack),
            'mayReceive' => $this->me($request)->may(Ability::MakeBills), 'mayCorrect' => $this->me($request)->may(Ability::CorrectBills),
        ]);
    }

    /** The paper itself, with only the name of the centre on it. */
    public function paper(Request $request, string $bill, BillReport $report, Looks $looks): Response
    {
        $this->allow($request, Ability::SeeBills);

        return Inertia::render('centre/BillPaper', ['look' => $looks->of($this->centre($request))->front(), 'bill' => $report->full(Bill::query()->findOrFail($bill)), 'ways' => app(WayDesk::class)->ready($this->centre($request))]);
    }

    public function pay(PaymentRequest $request, string $bill, CashDesk $desk): RedirectResponse
    {
        $this->allow($request, Ability::MakeBills);
        $payment = $desk->receive(Bill::query()->findOrFail($bill), $request->way(), $request->cents(), $request->string('key')->toString(), $this->country($request), $this->me($request));

        return to_route('centre.bill', $bill)->with('message', $this->done('The payment is written down', "Receipt {$payment->number} is on the bill."));
    }

    public function send(Request $request, string $bill, BillPost $post): RedirectResponse
    {
        $this->allow($request, Ability::MakeBills);
        $post->send(Bill::query()->findOrFail($bill), $this->country($request), $this->me($request));

        return to_route('centre.bill', $bill)->with('message', $this->done('The message is on its way', 'It says the amount, never what was done.'));
    }

    /** The link and a picture for the phone of a patient at the desk. */
    public function payLink(Request $request, string $bill, PayLinks $links): RedirectResponse
    {
        $this->allow($request, Ability::MakeBills);
        $found = Bill::query()->findOrFail($bill);
        app(CareFirst::class)->stop($found->patient_id);
        $address = $links->make($found);

        return to_route('centre.bill', $bill)->with('payLink', ['address' => $address, 'picture' => 'data:image/svg+xml;base64,'.base64_encode(PayLinks::picture($address))]);
    }

    public function giveBack(RefundRequest $request, string $bill, string $online, Refunds $refunds): RedirectResponse
    {
        $this->allow($request, Ability::MakeBills);
        $refund = $refunds->ask(OnlinePayment::query()->where('bill_id', $bill)->findOrFail($online), $request->cents(), $request->string('reason')->squish()->toString(), $request->string('key')->toString(), $this->country($request), $this->me($request));

        return to_route('centre.bill', $bill)->with('message', $refund->state === 'waiting' ? $this->done('Sent for a yes', 'The money goes back when the owner or practice manager agrees.') : $this->done('The money goes back', 'It can take some days until the patient sees it.'));
    }

    /** The centre gave money back in cash, by card or by bank transfer. We only write it down. */
    public function handBack(PaymentRequest $request, string $bill, CashDesk $desk, MoneyCheck $check): RedirectResponse
    {
        $this->allow($request, Ability::CorrectBills);
        $found = Bill::query()->findOrFail($bill);
        $why = str($request->validate(['why' => ['nullable', 'string', 'max:200']], ['why.*' => 'Write why, up to 200 letters.'])['why'] ?? '')->squish()->toString();

        if ($why === '' && $check->on($this->centre($request)) && $request->cents() > CashDesk::sameWay($found, $request->way())) {
            return back()->withErrors(['why' => 'The money came in another way. Give it back the same way, or write why not. Somebody else will look at it.']);
        }

        $desk->handBack($found, $request->way(), $request->cents(), $why === '' ? 'Given back' : "Given back another way: {$why}", $request->string('key')->toString(), $this->country($request), $this->me($request));

        return to_route('centre.bill', $bill)->with('message', $this->done('Written down', 'The bill shows what went back.'));
    }

    public function answerRefund(Request $request, string $refund, Refunds $refunds): RedirectResponse
    {
        $this->allow($request, Ability::GiveMoneyBack);
        $yes = (bool) $request->validate(['yes' => ['required', 'boolean']])['yes'];
        $refunds->answer(Refund::query()->findOrFail($refund), $yes, $this->country($request), $this->me($request));

        return to_route('centre.bills')->with('message', $yes ? $this->done('The money goes back', 'It can take some days until the patient sees it.') : $this->done('You said no', 'No money goes back.'));
    }

    public function undo(Request $request, string $bill, string $payment, CashDesk $desk): RedirectResponse
    {
        $this->allow($request, Ability::CorrectBills);
        $reason = $this->reason($request);
        $desk->undo(Payment::query()->where('bill_id', $bill)->findOrFail($payment), $reason, $this->country($request), $this->me($request));

        return to_route('centre.bill', $bill)->with('message', $this->done('The payment is undone', 'Both lines stay on the bill, so everybody can see what happened.'));
    }

    public function cancel(Request $request, string $bill, BillMaker $maker): RedirectResponse
    {
        $this->allow($request, Ability::CorrectBills);
        $found = Bill::query()->findOrFail($bill);
        $note = $maker->credit($found, $this->reason($request), $this->centre($request), $this->me($request));

        return to_route('centre.bill', $bill)->with('message', $this->done("Bill {$found->number} is cancelled", "Credit note {$note->number} takes it back."));
    }

    public function decide(Request $request, string $discount, BillMaker $maker): RedirectResponse
    {
        $this->allow($request, Ability::ApproveDiscounts);
        $yes = (bool) $request->validate(['yes' => ['required', 'boolean']])['yes'];
        $bill = $maker->decide($discount, $yes, $this->centre($request), $this->me($request));

        return to_route('centre.bills')->with('message', $bill === null ? $this->done('You said no', 'No bill was made. Reception can make one without the discount.') : $this->done("Bill {$bill->number} is made", 'With the discount you agreed to.'));
    }

    public function settings(Request $request, ActivityLog $log, MoneyChanges $changes): RedirectResponse
    {
        $this->allow($request, Ability::SetBills);
        $request->merge(['percent' => str_replace(',', '.', $request->string('percent')->toString())]);
        $data = $request->validate([
            'address' => ['nullable', 'string', 'max:300'], 'bank' => ['nullable', 'string', 'max:300'], 'percent' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
        ], ['percent.*' => 'Type a percentage from 0 to 100.', 'address.*' => 'Keep the address under 300 letters.', 'bank.*' => 'Keep the bank details under 300 letters.']);
        $settings = BillSettings::current();
        $new = ['address' => $data['address'] ?? null, 'bank_details' => $data['bank'] ?? null, 'free_discount' => (int) round((float) $data['percent'] * 100)];
        $change = null;

        if ($settings->bank_details !== $new['bank_details'] && $changes->needed('bank')) {
            $change = $changes->ask('bank', ['bank' => $new['bank_details']], $this->me($request));
            $new['bank_details'] = $settings->bank_details;
        }

        $names = ['address' => 'address', 'bank_details' => 'bank details', 'free_discount' => 'discount limit'];
        $changed = array_values(array_filter(array_keys($new), fn (string $k): bool => $settings->getAttribute($k) !== $new[$k]));

        if ($changed !== []) {
            $settings->fill($new)->save();
            $log->centre($this->me($request), 'bill.settings', ['what' => implode(', ', array_map(fn (string $k): string => $names[$k], $changed))]);
        }

        return to_route('centre.bills')->with('message', $change !== null ? $this->changeWords($change->state) : $this->done('Saved', 'New bills use it. Old bills stay as they were.'));
    }

    private function reason(Request $request): string
    {
        return trim($request->validate(['reason' => ['required', 'string', 'max:200']], ['reason.*' => 'Type the reason.'])['reason']);
    }

    private function country(Request $request): Country
    {
        return Country::of($this->centre($request)->country);
    }
}
