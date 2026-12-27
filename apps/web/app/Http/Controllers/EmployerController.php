<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Centres\Centre;
use App\Employers\Employer;
use App\Employers\EmployerDesk;
use App\Employers\EmployerInvoice;
use App\Employers\EmployerPerson;
use App\Employers\EmployerReport;
use App\Employers\FitDesk;
use App\Employers\GroupDesk;
use App\Look\Looks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/** The pages of an employer: the own list of people, times for a group, papers with a yes, and invoices. Nothing else of the centre. */
final class EmployerController extends Controller
{
    public function home(Request $request): Response
    {
        return Inertia::render('employer/Home', [...$this->frame($request), 'page' => app(EmployerReport::class)->home($this->employer($request), $this->centre($request))]);
    }

    public function book(Request $request): Response
    {
        return Inertia::render('employer/Book', [...$this->frame($request), 'page' => app(EmployerReport::class)->book($this->employer($request), $this->centre($request))]);
    }

    public function workers(Request $request): RedirectResponse
    {
        $typed = $request->validate(['list' => ['required', 'string', 'max:40000']], ['list.*' => 'Type or paste at least one person.'])['list'];
        $desk = app(GroupDesk::class);
        $new = $desk->addWorkers($this->employer($request)->id, $desk->lines($typed, $this->centre($request)->country), $this->centre($request));

        return to_route('employer.book')->with('message', $this->done($new === 1 ? '1 person is new in the list' : "{$new} people are new in the list", 'Who stood there already is not written twice.'));
    }

    public function workerOff(Request $request): RedirectResponse
    {
        app(GroupDesk::class)->workerOff($this->employer($request)->id, $this->named($request, 'hand'), $this->centre($request));

        return to_route('employer.book')->with('message', $this->done('Taken off the list', 'Times to come are free again.'));
    }

    public function give(Request $request): RedirectResponse
    {
        $people = $request->validate(['people' => ['required', 'array', 'min:1', 'max:200'], 'people.*' => ['uuid', 'distinct']], ['people.*' => 'Choose at least one person.'])['people'];
        $many = app(GroupDesk::class)->book($this->employer($request)->id, $this->named($request, 'group'), array_values($people), 'employer', $this->centre($request));

        return to_route('employer.book')->with('message', $this->done($many === 1 ? '1 person has a time' : "{$many} people have a time", 'Who has a phone number in the list gets a message with day and time.'));
    }

    public function move(Request $request): RedirectResponse
    {
        $at = $request->validate(['at' => ['required', 'date_format:H:i']], ['at.*' => 'Choose a time.'])['at'];
        app(GroupDesk::class)->move($this->employer($request)->id, $this->named($request, 'seat'), $at, $this->centre($request));

        return to_route('employer.book')->with('message', $this->done('The time is changed', "It is {$at} now."));
    }

    public function off(Request $request): RedirectResponse
    {
        app(GroupDesk::class)->off($this->employer($request)->id, $this->named($request, 'seat'));

        return to_route('employer.book')->with('message', $this->done('The time is free again', 'Tell this person yourself.'));
    }

    public function papers(Request $request): Response
    {
        return Inertia::render('employer/Papers', [...$this->frame($request), 'page' => app(EmployerReport::class)->papers($this->employer($request), $this->person($request), $this->centre($request))]);
    }

    public function paper(Request $request): Response
    {
        $paper = app(FitDesk::class)->shown($this->employer($request)->id)->findOrFail($this->named($request, 'fitness'));
        app(FitDesk::class)->looked([$paper->id], $this->person($request), $this->centre($request));

        return Inertia::render('FitPaper', ['paper' => app(EmployerReport::class)->paper($paper, $this->centre($request)), 'look' => app(Looks::class)->of($this->centre($request))->front(), 'back' => '/employer/papers']);
    }

    public function invoices(Request $request): Response
    {
        $report = app(EmployerReport::class);
        $home = $report->home($this->employer($request), $this->centre($request));

        return Inertia::render('employer/Invoices', [...$this->frame($request), 'rows' => $report->bills($this->employer($request)->id, app(EmployerDesk::class)->today($this->centre($request))), 'numbers' => $home['numbers']]);
    }

    public function invoice(Request $request): Response
    {
        $invoice = EmployerInvoice::query()->where('employer_id', $this->employer($request)->id)->findOrFail($this->named($request, 'account'));

        return Inertia::render('EmployerInvoicePaper', ['invoice' => app(EmployerReport::class)->invoice($invoice), 'look' => app(Looks::class)->of($this->centre($request))->front(), 'back' => '/employer/invoices', 'may' => null]);
    }

    /** @return array{frame: array<string, mixed>} */
    private function frame(Request $request): array
    {
        $look = app(Looks::class)->of($this->centre($request));

        return ['frame' => ['employer' => $this->employer($request)->name, 'centre' => $look->name(), 'look' => $look->front(), 'me' => $this->person($request)->name]];
    }

    private function centre(Request $request): Centre
    {
        return $this->part($request, Centre::class);
    }

    private function employer(Request $request): Employer
    {
        return $this->part($request, Employer::class);
    }

    private function person(Request $request): EmployerPerson
    {
        return $this->part($request, EmployerPerson::class);
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $class
     * @return T
     */
    private function part(Request $request, string $class): object
    {
        $part = $request->attributes->get($class);

        return $part instanceof $class ? $part : throw new RuntimeException('No employer is open.');
    }
}
