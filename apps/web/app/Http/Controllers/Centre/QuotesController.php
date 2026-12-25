<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Buying\OrderRules;
use App\Http\Requests\BuyRequestForm;
use App\Machines\MachineRules;
use App\Quotes\Quote;
use App\Quotes\QuoteDesk;
use App\Quotes\QuoteReport;
use App\Updates\Updates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Asking vendors for a price, and comparing what they write. */
final class QuotesController extends CentreController
{
    public function index(Request $request, QuoteReport $report): Response
    {
        $this->open($request);

        return Inertia::render('centre/Quotes', [...$this->frame($request), ...$report->centre($this->centre($request), $this->me($request))]);
    }

    public function create(Request $request, QuoteReport $report): Response
    {
        $this->open($request);
        $product = $request->string('product')->toString();
        $wanted = str($product)->isUuid() ? [$product => max(1, min(999, $request->integer('amount', 1)))] : [];

        return Inertia::render('centre/QuoteAsk', [...$this->frame($request), 'form' => $report->form($wanted, $this->me($request)), 'most' => app(MachineRules::class)->number('mostVendors')]);
    }

    public function store(BuyRequestForm $request, QuoteDesk $desk): RedirectResponse
    {
        $this->open($request);
        $rules = app(MachineRules::class);
        $data = $request->validate(['need' => ['required', 'string', 'min:3', 'max:500'], 'vendors' => ['required', 'array', 'min:1', "max:{$rules->number('mostVendors')}"], 'vendors.*' => ['uuid', 'distinct'], 'amounts' => ['array', "max:{$rules->number('mostLines')}"], 'amounts.*' => ['integer', 'between:1,999']],
            ['need.*' => 'Say what you need. Never write about a patient.', 'vendors.max' => "Choose at most {$rules->number('mostVendors')} vendors.", 'vendors.*' => 'Choose who you ask.', 'vendors' => 'Choose who you ask.', 'amounts.*' => 'Type a number from 1 to 999.']);
        $ask = $desk->ask(trim($data['need']), array_values($data['vendors']), array_map(intval(...), $data['amounts'] ?? []), $request->delivery(), $this->centre($request), $this->me($request));

        return to_route('centre.quote', $ask)->with('message', $this->done(count($data['vendors']) === 1 ? 'You have asked' : 'You have asked '.count($data['vendors']).' vendors', 'They answer within 2 working days. You get a message.'));
    }

    public function show(Request $request, QuoteReport $report): Response
    {
        $this->open($request, true);

        return Inertia::render('centre/Quote', [...$this->frame($request), 'ask' => $report->ask($this->named($request, 'ask'), $this->centre($request), $this->me($request))]);
    }

    public function yes(Request $request, QuoteDesk $desk): RedirectResponse
    {
        $this->open($request, true);
        $this->allow($request, Ability::ApproveBuying);
        $data = $request->validate(['version' => ['required', 'integer'], 'total' => ['required', 'integer', 'min:0'], 'way' => ['required', Rule::in(app(OrderRules::class)->ways())]], ['way.*' => 'Choose how you pay.']);
        $order = $desk->accept($this->quote($request), (int) $data['version'], (int) $data['total'], $data['way'], $this->centre($request), $this->me($request));

        return to_route('centre.order', $order->id)->with('message', $this->done('The order is out', $order->stage === 'accepted' ? 'The vendor promised it already, so it does not have to say yes again.' : 'The vendor looks which branch has it, and says yes.'));
    }

    public function no(Request $request, QuoteDesk $desk): RedirectResponse
    {
        $this->open($request, true);
        $reason = trim($request->validate(['reason' => ['required', 'string', 'max:300', 'regex:/\p{L}/u']], ['reason.*' => 'Type why. The vendor can read it.'])['reason']);
        $desk->no($this->quote($request), $reason, $this->me($request));

        return back()->with('message', $this->done('You said no', 'Nothing is ordered.'));
    }

    public function askForYes(Request $request, QuoteDesk $desk): RedirectResponse
    {
        $this->open($request, true);
        $desk->askForYes($this->quote($request), $this->me($request));

        return back()->with('message', $this->done('They have a message', 'You see the order when somebody said yes.'));
    }

    private function quote(Request $request): Quote
    {
        return Quote::ofCentre($this->centre($request)->id)->findOrFail($this->named($request, 'quote'));
    }

    /** Taken back by HQ: what was asked can still be finished. */
    private function open(Request $request, bool $begun = false): void
    {
        $this->allow($request, Ability::SeeStore);
        abort_unless($begun || app(Updates::class)->has(QuoteDesk::UPDATE, $this->centre($request)), 404);
    }
}
