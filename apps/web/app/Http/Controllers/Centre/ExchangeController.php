<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Exchange\ExchangeDesk;
use App\Exchange\ExchangeReport;
use App\Exchange\ExchangeRules;
use App\Exchange\ExchangeSystem;
use App\Patients\Patient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Other systems that read here: the owner lets them in, the desk writes down what a patient says. */
final class ExchangeController extends CentreController
{
    public function index(Request $request): Response
    {
        $this->here($request, Ability::ManageConnections);

        return Inertia::render('centre/Exchange', [...$this->frame($request), 'board' => app(ExchangeReport::class)->board($this->centre($request))]);
    }

    public function show(Request $request): Response
    {
        $this->here($request, Ability::ManageConnections);
        $system = ExchangeSystem::query()->findOrFail($this->named($request, 'system'));

        return Inertia::render('centre/ExchangeSystem', [...$this->frame($request), 'system' => app(ExchangeReport::class)->one($system, $this->centre($request), $this->me($request)->may(Ability::SeePatients)), 'newKey' => $request->session()->get('exchange_key')]);
    }

    public function example(Request $request): Response
    {
        $this->here($request, Ability::ManageConnections);
        $report = app(ExchangeReport::class);

        return Inertia::render('centre/ExchangeExample', [...$this->frame($request), 'example' => $report->example($this->centre($request)), 'address' => $report->address($this->centre($request))]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->here($request, Ability::ManageConnections);
        $kinds = array_keys(app(ExchangeRules::class)->kinds);
        /** @var array{name: string, company: string, why: string, contact: string, kinds: list<string>, until: string, agreed_on: string, here: mixed} $about */
        $about = $request->validate([
            'name' => ['required', 'string', 'max:80'], 'company' => ['required', 'string', 'max:120'], 'why' => ['required', 'string', 'min:5', 'max:200'], 'contact' => ['required', 'string', 'max:160'],
            'kinds' => ['required', 'array', 'min:1'], 'kinds.*' => ['distinct', Rule::in($kinds)], 'until' => ['required', 'date_format:Y-m-d'], 'agreed_on' => ['required', 'date_format:Y-m-d'], 'here' => ['accepted'],
        ], [
            'name.*' => 'Type the name of the system.', 'company.*' => 'Type who runs it.', 'why.*' => 'Say in one sentence why they need it. Patients read this.', 'contact.*' => 'Type a name and a phone number.',
            'kinds.*' => 'Choose at least one.', 'until.*' => 'Choose the last day.', 'agreed_on.*' => 'Choose the day on which you both signed.', 'here.*' => 'Only systems that keep the data in South Africa can read here for now.',
        ]);
        unset($about['here']);
        $made = app(ExchangeDesk::class)->open([...$about, 'kinds' => array_values(array_intersect($kinds, $about['kinds']))], $this->centre($request), $this->me($request));

        return to_route('centre.exchange.system', $made['system']->id)->with('exchange_key', $made['key'])->with('message', $this->done("{$made['system']->name} can read here now", 'But only patients who say yes. Nobody has said yes yet.'));
    }

    public function key(Request $request): RedirectResponse
    {
        $this->here($request, Ability::ManageConnections);
        $id = $this->named($request, 'system');
        $key = app(ExchangeDesk::class)->newKey($id, $this->centre($request), $this->me($request));

        return to_route('centre.exchange.system', $id)->with('exchange_key', $key)->with('message', $this->done('There is a new key', 'The old one does not work any more.'));
    }

    public function stop(Request $request): RedirectResponse
    {
        $this->here($request, Ability::ManageConnections);
        $id = $this->named($request, 'system');
        app(ExchangeDesk::class)->stop($id, str($request->validate(['words' => ['required', 'string', 'min:3', 'max:200']], ['words.*' => 'Say why, in a few words.'])['words'])->squish()->toString(), $this->centre($request), $this->me($request));

        return to_route('centre.exchange.system', $id)->with('message', $this->done('It is stopped', 'They read nothing more. What they have read already stays with them: call them if they have to delete it.'));
    }

    public function patient(Request $request): Response
    {
        $this->here($request, Ability::RegisterPatients);

        return Inertia::render('centre/ExchangePatient', [...$this->frame($request), 'page' => app(ExchangeReport::class)->patient(Patient::query()->findOrFail($this->named($request, 'patient')), $this->centre($request))]);
    }

    public function yes(Request $request): RedirectResponse
    {
        $this->here($request, Ability::RegisterPatients);
        $rules = app(ExchangeRules::class);
        $said = $request->validate(['kinds' => ['required', 'array', 'min:1'], 'kinds.*' => ['distinct', Rule::in(array_keys($rules->kinds))], 'way' => ['required', Rule::in(['paper', 'here'])]], ['kinds.*' => 'Choose at least one.', 'way.*' => 'How did the patient say it?']);
        $patient = Patient::query()->findOrFail($this->named($request, 'patient'));
        $yes = app(ExchangeDesk::class)->yes($this->named($request, 'system'), $patient, array_values($said['kinds']), $said['way'], $this->centre($request), $this->me($request));

        return to_route('centre.exchange.patient', $patient->id)->with('message', $this->done('The yes is written down', "{$yes->system->name} can read what you ticked. The patient can stop it at any time."));
    }

    public function no(Request $request): RedirectResponse
    {
        $this->here($request, Ability::RegisterPatients);
        $patient = Patient::query()->findOrFail($this->named($request, 'patient'));
        app(ExchangeDesk::class)->no($this->named($request, 'system'), $patient, $this->me($request));

        return to_route('centre.exchange.patient', $patient->id)->with('message', $this->done('It is stopped', 'They read nothing more about this patient.'));
    }

    private function here(Request $request, Ability $ability): void
    {
        $this->allow($request, $ability);
        abort_unless(app(ExchangeDesk::class)->on($this->centre($request)), 404);
    }
}
