<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Country\Country;
use App\Delivery\Proofs;
use App\Http\Controllers\Vendor\DeliveriesController;
use App\Http\Requests\BuyRequestForm;
use App\Machines\CentreMachine;
use App\Machines\MachineBook;
use App\Machines\MachineReport;
use App\Machines\MachineRules;
use App\Refusal;
use App\Service\Loan;
use App\Service\LoanDesk;
use App\Service\ServiceDesk;
use App\Service\ServiceJob;
use App\Service\ServiceReport;
use App\Shop\Vendor;
use App\Updates\Updates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as File;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The machines of a centre: list, out of use, help of a vendor, loans and reports. Website and care app. */
final class MachinesController extends CentreController
{
    public function index(Request $request): Response
    {
        $this->open($request);

        return Inertia::render('centre/Machines', [...$this->frame($request), 'board' => app(MachineReport::class)->board($this->centre($request), $this->me($request))]);
    }

    public function create(Request $request): Response
    {
        $this->open($request, Ability::KeepMachines);

        return Inertia::render('centre/MachineForm', [...$this->frame($request), 'machine' => null, 'helpers' => app(MachineReport::class)->helpers()]);
    }

    public function edit(Request $request): Response
    {
        $this->open($request, Ability::KeepMachines);

        return Inertia::render('centre/MachineForm', [...$this->frame($request), 'machine' => app(MachineReport::class)->file($this->machine($request), $this->centre($request), $this->me($request)), 'helpers' => app(MachineReport::class)->helpers()]);
    }

    public function store(Request $request, MachineBook $book): RedirectResponse
    {
        $this->open($request, Ability::KeepMachines);
        $machine = $book->add($this->facts($request), $this->me($request));

        return to_route('centre.machine', $machine->id)->with('message', $this->done('It stands in the list', 'We remind you 30 and 7 days before somebody has to come.'));
    }

    public function update(Request $request, MachineBook $book): RedirectResponse
    {
        $this->open($request, Ability::KeepMachines);
        $machine = $this->machine($request);
        $book->change($machine, $this->facts($request), $this->me($request));

        return to_route('centre.machine', $machine->id)->with('message', $this->done('Saved', 'The old facts are not lost: the change stands in its life.'));
    }

    /** Machines that technicians set up before this list was there. */
    public function takeOver(Request $request, MachineReport $report, MachineBook $book): RedirectResponse
    {
        $this->open($request, Ability::KeepMachines);
        $found = $report->certificates($this->centre($request));
        $found->each(fn ($job) => $book->fromCertificate($job, $this->centre($request)));

        return to_route('centre.machines')->with('message', $this->done($found->count() === 1 ? 'One machine added' : "{$found->count()} machines added", 'With their serial numbers and the next service.'));
    }

    public function show(Request $request): Response
    {
        $this->open($request);

        return Inertia::render('centre/Machine', [...$this->frame($request), 'machine' => app(MachineReport::class)->file($this->machine($request), $this->centre($request), $this->me($request))]);
    }

    public function stop(Request $request): RedirectResponse
    {
        $this->takeOut($request);

        return back()->with('message', $this->done('Nobody may use it now', 'Put a note on the machine too. Then ask for a repair.'));
    }

    public function work(Request $request, MachineBook $book): RedirectResponse
    {
        $this->open($request, Ability::KeepMachines);
        $book->use($this->machine($request), $this->why($request, 'Say why it is safe again.'), $this->me($request));

        return back()->with('message', $this->done('It is in use again', 'Your name stands beside it.'));
    }

    public function visited(Request $request, MachineBook $book, MachineRules $rules): RedirectResponse
    {
        $this->open($request, Ability::KeepMachines);
        $today = Country::of($this->centre($request)->country)->today();
        $data = $request->validate(['kind' => ['required', Rule::in($rules->keys('kinds'))], 'day' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today->toDateString(), 'after:'.$today->copy()->subYears(5)->toDateString()], 'who' => ['required', 'string', 'max:120', 'regex:/\p{L}/u'], 'good' => ['required', 'boolean'], 'words' => [Rule::requiredIf(! $request->boolean('good')), 'nullable', 'string', 'max:300'], 'next' => ['nullable', 'date_format:Y-m-d', 'after:'.$today->toDateString()]],
            ['kind.*' => 'Choose what was done.', 'day.*' => 'Choose the day. It cannot be in the future.', 'who.*' => 'Type the name of the person and the company.', 'good.*' => 'Say if it is safe now.', 'words.required' => 'Say what is wrong.', 'words.*' => 'Use at most 300 letters.', 'next.*' => 'The next day is in the future.']);
        $book->visited($this->machine($request), ['kind' => $data['kind'], 'day' => $data['day'], 'who' => trim($data['who']), 'good' => $request->boolean('good'), 'words' => trim($data['words'] ?? ''), 'next' => $data['next'] ?? null], $this->me($request));

        return back()->with('message', $request->boolean('good') ? $this->done('Written down', 'Keep the paper of the technician too.') : $this->done('Nobody may use it now', 'It stands in the list as not safe.'));
    }

    public function gone(Request $request, MachineBook $book): RedirectResponse
    {
        $this->open($request, Ability::KeepMachines);
        $book->gone($this->machine($request), $this->why($request, 'Say where it went.'), $request->boolean('erased'), $this->me($request));

        return to_route('centre.machines')->with('message', $this->done('It left the list', 'Its life stays saved.'));
    }

    public function ask(BuyRequestForm $request, ServiceDesk $desk, MachineRules $rules): RedirectResponse
    {
        $this->open($request, Ability::KeepMachines);
        $data = $request->validate(['kind' => ['required', Rule::in($rules->keys('kinds'))], 'words' => ['required', 'string', 'min:3', 'max:500'], 'stop' => ['boolean']], ['kind.*' => 'Choose what you need.', 'words.*' => 'Say what you see. Never write about a patient.']);
        $machine = $this->machine($request);
        $desk->ask($machine, $data['kind'], trim($data['words']), $request->delivery(), $request->boolean('stop'), $this->centre($request), $this->me($request));

        return to_route('centre.machine', $machine->id)->with('message', $this->done('The vendor has your message', 'You get the answer here, and a message.'));
    }

    // Work of a vendor

    public function yes(Request $request, ServiceDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::ApproveBuying);
        $desk->yes($this->job($request), (int) $request->validate(['price' => ['required', 'integer', 'min:1']])['price'], $this->me($request));

        return back()->with('message', $this->done('You said yes', 'The vendor plans a technician. You pay the vendor, not us.'));
    }

    public function no(Request $request, ServiceDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::KeepMachines);
        $desk->no($this->job($request), $this->why($request, 'Type why. The vendor can read it.'), $this->me($request));

        return back()->with('message', $this->done('You said no', 'Nothing is to pay.'));
    }

    public function cancel(Request $request, ServiceDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::KeepMachines);
        $desk->cancel($this->job($request), $this->me($request));

        return back()->with('message', $this->done('Cancelled', 'The vendor gets a message.'));
    }

    public function sign(Request $request, ServiceDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::KeepMachines);
        $desk->sign($this->job($request), $this->me($request));

        return back()->with('message', $this->done('Signed', 'The report is ready to print.'));
    }

    public function paper(Request $request, ServiceReport $report): Response
    {
        $this->open($request);

        return Inertia::render('Certificate', ['c' => $report->paper($this->job($request)), 'side' => 'centre']);
    }

    public function photo(Request $request, Proofs $proofs): File
    {
        $this->open($request);
        $job = $this->job($request);

        return DeliveriesController::picture($job->photo ? $proofs->readAt(ServiceDesk::photo($job)) : null);
    }

    // Loans

    public function takeLoan(Request $request, LoanDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::ApproveBuying);
        $request->validate(['read' => ['accepted']], ['read.*' => 'Read what counts, then tick it.']);
        $desk->yes($this->loan($request), $this->me($request));

        return back()->with('message', $this->done('You take it', 'The vendor plans who brings it.'));
    }

    public function noLoan(Request $request, LoanDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::KeepMachines);
        $desk->no($this->loan($request), $this->me($request));

        return back()->with('message', $this->done('No loan machine', 'The repair goes on.'));
    }

    public function signLoan(Request $request, LoanDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::KeepMachines);
        $desk->sign($this->loan($request), $this->me($request));

        return back()->with('message', $this->done('Signed', 'Both sides see the same state now.'));
    }

    public function loanPhoto(Request $request, Proofs $proofs): File
    {
        $this->open($request);
        $loan = $this->loan($request);
        $way = $this->named($request, 'way');

        return DeliveriesController::picture($loan->getAttribute("{$way}_photo") ? $proofs->readAt(LoanDesk::photo($loan, $way)) : null);
    }

    // The care app

    public function list(Request $request): JsonResponse
    {
        $this->open($request);

        return response()->json(['board' => app(MachineReport::class)->board($this->centre($request), $this->me($request))]);
    }

    public function stopInApp(Request $request): JsonResponse
    {
        $this->takeOut($request);

        return $this->list($request);
    }

    private function takeOut(Request $request): void
    {
        $this->open($request);
        $data = $request->validate(['why' => ['required', Rule::in(app(MachineRules::class)->keys('outWhys'))], 'words' => ['nullable', 'string', 'max:300']], ['why.*' => 'Choose why.', 'words.*' => 'Use at most 300 letters.']);
        app(MachineBook::class)->out($this->machine($request), $data['why'], trim($data['words'] ?? ''), $this->me($request));
    }

    /** @return array<string, mixed> */
    private function facts(Request $request): array
    {
        $day = ['nullable', 'date_format:Y-m-d', 'after:2000-01-01', 'before:'.now()->addYears(15)->toDateString()];
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160', 'regex:/\p{L}/u'], 'serial' => ['nullable', 'string', 'max:60'], 'place' => ['nullable', 'string', 'max:60'], 'radiation' => ['boolean'], 'data' => ['boolean'], 'vendor' => ['nullable', 'uuid'], 'helper' => ['nullable', 'string', 'max:160'], 'got' => $day, 'warranty' => $day,
            'service_months' => ['required', 'integer', 'between:0,120'], 'service' => $day, 'check_months' => ['required', 'integer', 'between:0,120'], 'check' => $day,
        ], ['name.*' => 'Type what it is.', 'serial.*' => 'Use at most 60 letters.', 'place.*' => 'Use at most 60 letters.', 'service_months.*' => 'Type a number of months. 0 means never.', 'check_months.*' => 'Type a number of months. 0 means never.', '*.date_format' => 'Choose a day.', '*.after' => 'Choose a later day.', '*.before' => 'Choose an earlier day.']);
        $vendor = isset($data['vendor']) ? Vendor::query()->where('stage', 'active')->whereKey($data['vendor'])->first() : null;
        isset($data['vendor']) && ! app(ServiceDesk::class)->helps($vendor) && throw new Refusal('This vendor does not help here now. Choose another one, or type who does.');

        // A machine that needs no service has no day for it.
        return [
            'name' => trim($data['name']), 'serial' => trim($data['serial'] ?? ''), 'place' => trim($data['place'] ?? ''), 'radiation' => $request->boolean('radiation'), 'keeps_data' => $request->boolean('data'), 'vendor_id' => $vendor?->id, 'helper' => trim($data['helper'] ?? ''), 'got_on' => $data['got'] ?? null, 'warranty_until' => $data['warranty'] ?? null,
            'service_months' => (int) $data['service_months'], 'service_on' => (int) $data['service_months'] === 0 ? null : ($data['service'] ?? null), 'check_months' => (int) $data['check_months'], 'check_on' => (int) $data['check_months'] === 0 ? null : ($data['check'] ?? null),
        ];
    }

    private function machine(Request $request): CentreMachine
    {
        return CentreMachine::query()->findOrFail($this->named($request, 'machine'));
    }

    private function job(Request $request): ServiceJob
    {
        return ServiceJob::ofCentre($this->centre($request)->id)->with(['vendor', 'technician'])->findOrFail($this->named($request, 'job'));
    }

    private function loan(Request $request): Loan
    {
        return Loan::query()->with(['machine', 'job'])->where('for_centre_id', $this->centre($request)->id)->findOrFail($this->named($request, 'loan'));
    }

    private function why(Request $request, string $words): string
    {
        return trim($request->validate(['reason' => ['required', 'string', 'max:300', 'regex:/\p{L}/u']], ['reason.*' => $words])['reason']);
    }

    private function open(Request $request, Ability $ability = Ability::SeeMachines): void
    {
        $this->allow($request, $ability);
        abort_unless(app(Updates::class)->has(MachineBook::UPDATE, $this->centre($request)), 404);
    }
}
