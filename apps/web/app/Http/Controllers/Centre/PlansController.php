<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\AfterCare\CareFirst;
use App\Country\Country;
use App\Look\Looks;
use App\Matching\MatchReport;
use App\Matching\MatchRules;
use App\Matching\PayPlan;
use App\Matching\PlanDesk;
use App\Matching\RemitDesk;
use App\Messages\Messenger;
use App\Patients\Patient;
use App\Refusal;
use App\StayFinal\FinalDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** What patients have to pay on one paper, and paying in parts. */
final class PlansController extends CentreController
{
    public function index(Request $request): Response
    {
        $this->open($request, Ability::SeeBills);

        return Inertia::render('centre/PayPlans', [...$this->frame($request), 'page' => app(MatchReport::class)->plans($this->centre($request)), 'mayMake' => $this->me($request)->may(Ability::MakeBills)]);
    }

    public function statement(Request $request): Response
    {
        $this->open($request, Ability::SeeBills);

        return Inertia::render('centre/PatientStatement', ['page' => app(MatchReport::class)->statement($this->named($request, 'patient'), $this->centre($request))]);
    }

    /** Only that there is something to read. The amount stands in the account of the patient. */
    public function send(Request $request): RedirectResponse
    {
        $this->open($request, Ability::MakeBills);
        $patient = Patient::query()->findOrFail($this->named($request, 'patient'));
        app(PlanDesk::class)->owed($patient)->isNotEmpty() || abort(404);
        app(CareFirst::class)->stop($patient->id);
        FinalDesk::died($patient->id) && throw new Refusal(FinalDesk::FAMILY);
        app(Messenger::class)->toPatient('statement_ready', ['centre' => app(Looks::class)->of($this->centre($request))->messageName(), 'link' => route('me.money')], $patient);

        return back()->with('message', $this->done('The message is on its way', 'It has no amount in it. The patient sees all in the account.'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->open($request, Ability::MakeBills);
        $rules = app(MatchRules::class)->plan;
        $today = Country::of($this->centre($request)->country)->today();
        $said = $request->validate(['key' => ['required', 'uuid'], 'first' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(), 'before_or_equal:'.$today->copy()->addDays($rules['firstDays'])->toDateString()], 'times' => ['required', 'integer', "between:1,{$rules['mostTimes']}"], 'paper' => ['required', 'boolean']],
            ['first.*' => "Choose a day in the next {$rules['firstDays']} days.", 'times.*' => "Choose 1 to {$rules['mostTimes']} parts.", 'paper.*' => 'Say how the patient agrees.']);
        ! (bool) $said['paper'] && FinalDesk::died($this->named($request, 'patient')) && throw new Refusal(FinalDesk::FAMILY);
        $plan = app(PlanDesk::class)->make($this->named($request, 'patient'), ['key' => $said['key'], 'first' => $said['first'], 'times' => (int) $said['times'], 'paper' => (bool) $said['paper']], $this->centre($request), $this->me($request));

        return to_route('centre.plans')->with('message', $plan->state === 'agreed' ? $this->done('The plan counts now', 'Keep the signed paper. The patient gets a message before each day.') : $this->done('The patient can say yes now', 'It stands in the account under My bills. Until then it does not count.'));
    }

    public function end(Request $request): RedirectResponse
    {
        $this->open($request, Ability::MakeBills);
        $said = $request->validate(['why' => ['required', 'string', 'min:3', 'max:200']], ['why.*' => 'Say why, in a few words.']);
        app(PlanDesk::class)->end(PayPlan::query()->findOrFail($this->named($request, 'payplan'))->id, str($said['why'])->squish()->toString(), $this->me($request));

        return to_route('centre.plans')->with('message', $this->done('The plan is over', 'What was paid stays paid. The rest is open as before.'));
    }

    private function open(Request $request, Ability $ability): void
    {
        abort_unless(app(RemitDesk::class)->on($this->centre($request)), 404);
        $this->allow($request, $ability);
    }
}
