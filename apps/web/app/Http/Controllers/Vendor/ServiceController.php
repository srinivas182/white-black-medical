<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Country\Country;
use App\Delivery\CrewMember;
use App\Delivery\Proofs;
use App\Machines\MachineRules;
use App\Prices\Money;
use App\Service\Loan;
use App\Service\LoanDesk;
use App\Service\LoanMachine;
use App\Service\ServiceDesk;
use App\Service\ServiceJob;
use App\Service\ServiceReport;
use App\Shop\VendorMember;
use App\Updates\Updates;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as File;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Repairs, services and loans of a vendor. A branch sees only its own. */
final class ServiceController extends VendorController
{
    public function index(Request $request, ServiceReport $report): Response
    {
        $this->mustBeOn($request);

        return Inertia::render('vendor/Service', [...$this->frame($request), ...$report->page($this->me($request))]);
    }

    public function price(Request $request, ServiceDesk $desk): RedirectResponse
    {
        $this->mustBeOn($request);
        $data = $request->validate(['free' => ['required', 'boolean'], 'price' => [Rule::requiredIf(! $request->boolean('free')), 'nullable', 'string', 'max:20'], 'words' => ['required', 'string', 'max:300', 'regex:/\p{L}/u']], ['free.*' => 'Say if it is free.', 'price.*' => 'Type the price, for example 1450.', 'words.*' => 'Say what is in the price, or why it is free.']);
        $cents = $request->boolean('free') ? 0 : $this->cents('price', (string) $data['price']);

        return $this->step($request, $cents === 0 ? 'You come' : 'The price is out', $cents === 0 ? 'Now plan a technician.' : 'The centre says yes or no. You get a message.', fn (ServiceJob $j, VendorMember $me) => $desk->price($j, $cents, trim($data['words']), $me));
    }

    public function refuse(Request $request, ServiceDesk $desk): RedirectResponse
    {
        $this->mustBeOn($request);
        $reason = trim($request->validate(['reason' => ['required', 'string', 'max:300', 'regex:/\p{L}/u']], ['reason.*' => 'Type why. The centre can read it.'])['reason']);

        return $this->step($request, 'You said no', 'The centre reads why.', fn (ServiceJob $j, VendorMember $me) => $desk->refuse($j, $reason, $me));
    }

    public function plan(Request $request, ServiceDesk $desk): RedirectResponse
    {
        $this->mustBeOn($request);
        [$who, $day] = $this->who($request);

        return $this->step($request, 'Planned', "{$who->name} sees it in the delivery app. The centre gets a message.", fn (ServiceJob $j, VendorMember $me) => $desk->plan($j, $who, $day, $me));
    }

    /** Something was not as it should be, and somebody of the office has looked at it. */
    public function solved(Request $request): RedirectResponse
    {
        return $this->step($request, 'Solved', 'It leaves your list.', fn (ServiceJob $j) => $j->update(['problem' => null]));
    }

    public function paper(Request $request, ServiceReport $report): Response
    {
        return Inertia::render('Certificate', ['c' => $report->paper($this->job($request)), 'side' => 'vendor']);
    }

    public function photo(Request $request, Proofs $proofs): File
    {
        $job = $this->job($request);

        return DeliveriesController::picture($job->photo ? $proofs->readAt(ServiceDesk::photo($job)) : null);
    }

    // Loans

    public function offer(Request $request, LoanDesk $desk): RedirectResponse
    {
        $this->mustBeOn($request);
        $data = $request->validate(['machine' => ['required', 'uuid'], 'due' => $this->due()], ['machine.*' => 'Choose a machine.', 'due.*' => 'Choose the day when it comes back, within half a year.']);
        $own = $this->own($request, $data['machine']);

        return $this->step($request, 'Offered', 'The centre reads what counts, and says yes or no.', fn (ServiceJob $j, VendorMember $me) => $desk->offer($j, $own, $data['due'], $me));
    }

    public function planLoan(Request $request, LoanDesk $desk): RedirectResponse
    {
        $this->mustBeOn($request);
        [$who, $day] = $this->who($request);

        return $this->lent($request, 'Planned', "{$who->name} sees it in the delivery app. The centre gets a message.", fn (Loan $l, VendorMember $me) => $desk->plan($l, $who, $day, $me));
    }

    public function longer(Request $request, LoanDesk $desk): RedirectResponse
    {
        $due = $request->validate(['due' => $this->due()], ['due.*' => 'Choose a later day, within half a year.'])['due'];

        return $this->lent($request, 'Longer', 'The centre gets a message with the new day.', fn (Loan $l, VendorMember $me) => $desk->longer($l, $due, $me));
    }

    public function endLoan(Request $request, LoanDesk $desk): RedirectResponse
    {
        return $this->lent($request, 'Taken back', 'The machine is free for somebody else.', fn (Loan $l, VendorMember $me) => $desk->no($l, $me));
    }

    public function lost(Request $request, LoanDesk $desk): RedirectResponse
    {
        return $this->lent($request, 'Written down as lost', 'Talk with the centre about the value. It stands in the terms.', fn (Loan $l, VendorMember $me) => $desk->lost($l, $me));
    }

    public function loanPhoto(Request $request, Proofs $proofs): File
    {
        $loan = $this->loan($request);
        $way = $this->named($request, 'way');

        return DeliveriesController::picture($loan->getAttribute("{$way}_photo") ? $proofs->readAt(LoanDesk::photo($loan, $way)) : null);
    }

    public function addMachine(Request $request, LoanDesk $desk): RedirectResponse
    {
        return $this->saveMachine($request, $desk, null);
    }

    public function changeMachine(Request $request, LoanDesk $desk): RedirectResponse
    {
        return $this->saveMachine($request, $desk, $this->own($request, $this->named($request, 'own')));
    }

    private function saveMachine(Request $request, LoanDesk $desk, ?LoanMachine $own): RedirectResponse
    {
        $this->mustBeOn($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160', 'regex:/\p{L}/u'], 'serial' => ['required', 'string', 'max:60', 'regex:/[\p{L}\p{N}]/u'], 'value' => ['required', 'string', 'max:20'], 'good' => ['required', 'date_format:Y-m-d', 'after:today'], 'data' => ['boolean'], 'branch' => ['required', 'uuid'], 'stage' => ['nullable', Rule::in(['home', 'repair', 'gone'])],
        ], ['name.*' => 'Type what it is.', 'serial.*' => 'Type the serial number on the plate.', 'value.*' => 'Type what a machine like this costs now.', 'good.*' => 'Type the day of its own next service. It has to be in the future.', 'branch.*' => 'Choose the branch.']);
        $branch = $this->vendor($request)->branches()->when($this->me($request)->branch_id, fn ($q, string $id) => $q->whereKey($id))->findOrFail((string) $data['branch']);
        DB::transaction(fn () => $desk->save($own, $branch, ['name' => trim($data['name']), 'serial' => trim($data['serial']), 'value_cents' => $this->cents('value', $data['value']), 'good_until' => $data['good'], 'keeps_data' => $request->boolean('data'), ...($own === null || ! isset($data['stage']) ? [] : ['stage' => $data['stage']])], $this->me($request)));

        return back()->with('message', $this->done('Saved', 'You can offer it with a repair.'));
    }

    /** @return array{CrewMember, string} */
    private function who(Request $request): array
    {
        $today = now(Country::zone());
        $data = $request->validate(['who' => ['required', 'uuid'], 'day' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(), 'before:'.$today->copy()->addYear()->toDateString()]], ['who.*' => 'Choose who goes there.', 'day.*' => 'Choose today or a later day.']);

        return [CrewMember::query()->where('vendor_id', $this->vendor($request)->id)->when($this->me($request)->branch_id, fn ($q, string $b) => $q->where('branch_id', $b))->findOrFail((string) $data['who']), (string) $data['day']];
    }

    /** @return list<string> */
    private function due(): array
    {
        $today = now(Country::zone());

        return ['required', 'date_format:Y-m-d', 'after:'.$today->toDateString(), 'before_or_equal:'.$today->copy()->addDays(app(MachineRules::class)->number('mostLoanDays'))->toDateString()];
    }

    private function cents(string $field, string $typed): int
    {
        try {
            $cents = Money::parse($typed);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }

        return $cents > 0 ? $cents : throw ValidationException::withMessages([$field => 'Type a price above 0.']);
    }

    private function job(Request $request): ServiceJob
    {
        return $this->mine($request, ServiceJob::query()->with(['vendor', 'technician']))->findOrFail($this->named($request, 'job'));
    }

    private function loan(Request $request): Loan
    {
        return $this->mine($request, Loan::query()->with(['machine', 'job']))->findOrFail($this->named($request, 'loan'));
    }

    private function own(Request $request, string $id): LoanMachine
    {
        return $this->mine($request, LoanMachine::query())->findOrFail($id);
    }

    /**
     * @template M of Model
     *
     * @param  Builder<M>  $all
     * @return Builder<M>
     */
    private function mine(Request $request, Builder $all): Builder
    {
        return $all->where('vendor_id', $this->vendor($request)->id)->when($this->me($request)->branch_id, fn ($q, string $b) => $q->where('branch_id', $b));
    }

    /** @param  Closure(ServiceJob, VendorMember): mixed  $work */
    private function step(Request $request, string $title, string $text, Closure $work): RedirectResponse
    {
        DB::transaction(fn () => $work($this->job($request), $this->me($request)));

        return back()->with('message', $this->done($title, $text));
    }

    /** @param  Closure(Loan, VendorMember): mixed  $work */
    private function lent(Request $request, string $title, string $text, Closure $work): RedirectResponse
    {
        DB::transaction(fn () => $work($this->loan($request), $this->me($request)));

        return back()->with('message', $this->done($title, $text));
    }

    private function mustBeOn(Request $request): void
    {
        abort_unless(app(Updates::class)->has(ServiceDesk::UPDATE, $this->vendor($request)), 404);
    }
}
