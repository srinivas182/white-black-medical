<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Delivery\Proofs;
use App\Files\Table;
use App\Finance\CentreCost;
use App\Finance\Costs;
use App\Finance\FinanceReport;
use App\Finance\FinanceRules;
use App\Finance\MoneyCheck;
use App\Finance\Months;
use App\Http\Controllers\Vendor\DeliveriesController;
use App\Look\Looks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as File;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Finance: the first page, costs, and the months. */
final class FinanceController extends CentreController
{
    use OpensFinance;

    public function index(Request $request, FinanceReport $report): Response
    {
        $this->open($request);

        return Inertia::render('centre/Finance', [...$this->frame($request), 'money' => $report->page($this->centre($request), $this->me($request))]);
    }

    public function costs(Request $request, Costs $costs): Response
    {
        $this->open($request);

        return Inertia::render('centre/FinanceCosts', [...$this->frame($request), 'page' => $costs->page($this->month($request), $this->centre($request), $this->me($request)), 'today' => $this->country($request)->today()->toDateString()]);
    }

    public function addCost(Request $request, Costs $costs, FinanceRules $rules): RedirectResponse
    {
        $this->open($request);
        $today = $this->country($request)->today();
        $said = $request->validate([
            'key' => ['required', 'uuid'], 'kind' => ['required', Rule::in(array_keys($rules->kinds))], 'name' => ['required', 'string', 'max:80'], 'from' => ['nullable', 'string', 'max:80'], 'words' => ['nullable', 'string', 'max:200'],
            'day' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today->toDateString(), 'after:'.$today->copy()->subYears(2)->toDateString()], 'due' => ['required', 'date_format:Y-m-d', 'after_or_equal:day', 'before:'.$today->copy()->addYears(2)->toDateString()],
            'back' => ['required', 'boolean'], 'repeats' => ['required', 'boolean'], 'photo' => ['nullable', 'file', 'max:8192'],
        ], ['kind.*' => 'Choose what it is for.', 'name.*' => 'Write what it is, up to 80 letters.', 'day.*' => 'Choose the day on the bill. It cannot be a day to come.', 'due.*' => 'Choose the last day to pay. Not before the day of the bill.', 'photo.*' => 'This photo is too big. Take a new one.']);
        $errors = [];
        $cents = $this->cents($request, 'amount', $errors);
        $vat = $this->cents($request, 'vat', $errors, true);

        if ($errors !== []) {
            return back()->withErrors($errors);
        }

        $back = (bool) $said['back'];
        $photo = $request->file('photo');
        $cost = $costs->add([
            'kind' => $said['kind'], 'name' => str($said['name'])->squish()->toString(), 'from' => str($said['from'] ?? '')->squish()->toString(), 'words' => str($said['words'] ?? '')->squish()->toString(),
            'cents' => $back ? -$cents : $cents, 'vat' => $back ? -$vat : $vat, 'day' => $said['day'], 'due' => $said['due'], 'repeats' => ! $back && $said['repeats'], 'key' => $said['key'],
        ], $photo instanceof UploadedFile ? (string) $photo->get() : null, $this->country($request), $this->me($request));

        return $this->toCosts($cost)->with('message', $cost->refresh()->approved_by === null ? $this->done('Written down', 'It counts when the owner or practice manager says yes.') : $this->done('Written down', 'It counts in '.Months::title(Months::of($cost->day)).'.'));
    }

    public function answerCost(Request $request, Costs $costs): RedirectResponse
    {
        $this->open($request, Ability::ApproveCosts);
        $said = $request->validate(['yes' => ['required', 'boolean'], 'why' => ['nullable', 'string', 'max:200']], ['why.*' => 'Use at most 200 letters.']);
        $cost = $costs->answer($this->named($request, 'cost'), (bool) $said['yes'], str($said['why'] ?? '')->squish()->toString(), $this->country($request), $this->me($request));

        return back()->with('message', $said['yes'] ? $this->done('You said yes', 'It counts now. Pay it at your bank.') : $this->done('You said no', "{$cost->about['name']} does not count."));
    }

    public function payCost(Request $request, Costs $costs): RedirectResponse
    {
        $this->open($request);
        $today = $this->country($request)->today()->toDateString();
        $said = $request->validate(['paid' => ['required', 'boolean'], 'day' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.$today]], ['day.*' => 'Choose the day when you paid. Not a day to come.']);
        $costs->paid($this->named($request, 'cost'), $said['paid'] ? ($said['day'] ?? $today) : null, $this->country($request), $this->me($request));

        return back()->with('message', $said['paid'] ? $this->done('Marked as paid', 'We only write it down. The money moves at your bank.') : $this->done('Open again', 'It is back in "To pay".'));
    }

    public function dropCost(Request $request, Costs $costs): RedirectResponse
    {
        $this->open($request);
        $costs->takeOut($this->named($request, 'cost'), $this->why($request), $this->country($request), $this->me($request));

        return back()->with('message', $this->done('Taken out', 'The line stays, crossed out, with your reason.'));
    }

    public function costPhoto(Request $request, Proofs $proofs): File
    {
        $this->open($request);
        $cost = CentreCost::query()->findOrFail($this->named($request, 'cost'));

        return DeliveriesController::picture($cost->photo ? $proofs->readAt($cost->path()) : null);
    }

    public function storeCost(Request $request, Costs $costs): RedirectResponse
    {
        $this->open($request);
        $cost = $costs->fromStore($this->named($request, 'order'), $this->centre($request), $this->me($request));

        return $this->toCosts($cost)->with('message', $this->done('Put in the costs', "{$cost->about['name']} counts in ".Months::title(Months::of($cost->day)).'.'));
    }

    public function returnCost(Request $request, Costs $costs): RedirectResponse
    {
        $this->open($request);
        $cost = $costs->fromReturn($this->named($request, 'return'), $this->centre($request), $this->me($request));

        return $this->toCosts($cost)->with('message', $this->done('Put in the costs', 'The costs are lower by this amount.'));
    }

    public function stopRepeat(Request $request, Costs $costs): RedirectResponse
    {
        $this->open($request);
        $costs->stopRepeat($this->named($request, 'repeat'), $this->country($request), $this->me($request));

        return back()->with('message', $this->done('It does not come back', 'What is written down already stays.'));
    }

    public function monthPage(Request $request, Months $months, MoneyCheck $check): Response
    {
        $this->open($request);
        $month = $this->month($request, true);
        $page = $months->page($month, $this->centre($request), $this->me($request));
        $n = $page['ended'] && $page['closed'] === null && $check->on($this->centre($request)) ? $check->open($month, $this->centre($request)) : 0;
        $n === 0 || $page['checks'][] = ['title' => $n === 1 ? 'One thing of the money check is open' : "{$n} things of the money check are open", 'text' => 'You can close. But look first: after closing, a correction goes into the next month.', 'must' => false, 'path' => "/centre/finance/check?month={$month}"];

        return Inertia::render('centre/FinanceMonth', [...$this->frame($request), 'page' => $page]);
    }

    public function closeMonth(Request $request, Months $months): RedirectResponse
    {
        $this->open($request, Ability::SeeShares);
        $month = $this->month($request, true);
        $request->validate(['sure' => ['accepted']], ['sure.*' => 'Tick that you looked at the numbers.']);
        $months->close($month, $this->centre($request), $this->me($request));

        return to_route('centre.finance.month', ['month' => $month])->with('message', $this->done(Months::title($month).' is closed', 'Its numbers do not move any more. Send the sheet to your accountant.'));
    }

    public function openMonth(Request $request, Months $months): RedirectResponse
    {
        $this->open($request, Ability::OpenMonths);
        $month = $this->month($request, true);
        $months->open($month, $this->why($request), $this->me($request));

        return to_route('centre.finance.month', ['month' => $month])->with('message', $this->done(Months::title($month).' is open again', 'Tell your accountant. Close it when you are finished.'));
    }

    public function monthFile(Request $request, Months $months, ActivityLog $log): File
    {
        $this->open($request, Ability::SeeShares);
        $month = $this->month($request, true);
        $log->centre($this->me($request), 'month.taken', ['month' => Months::title($month)]);

        return Table::download($months->table($month, $this->centre($request)), 'month-'.substr($month, 0, 7));
    }

    public function monthPaper(Request $request, Months $months, Looks $looks): Response
    {
        $this->open($request, Ability::SeeShares);
        $centre = $this->centre($request);
        $now = now()->setTimezone($this->country($request)->timezone);

        return Inertia::render('centre/MonthPaper', ['page' => $months->page($this->month($request, true), $centre, $this->me($request)), 'centre' => $looks->of($centre)->name(), 'look' => $looks->of($centre)->front(), 'made' => $now->toDateString(), 'by' => $this->me($request)->name]);
    }

    private function toCosts(CentreCost $cost): RedirectResponse
    {
        return to_route('centre.finance.costs', ['month' => Months::of($cost->day)]);
    }

    private function why(Request $request): string
    {
        return str($request->validate(['why' => ['required', 'string', 'max:200']], ['why.*' => 'Write why, up to 200 letters.'])['why'])->squish()->toString();
    }
}
