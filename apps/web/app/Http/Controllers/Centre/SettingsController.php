<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Bills\BillSettings;
use App\Connections\Catalogue;
use App\Connections\Connections;
use App\Country\Country;
use App\Http\Controllers\HandlesConnections;
use App\Messages\CentreMessage;
use App\Messages\MessageReport;
use App\Messages\Templates;
use App\Packages\Modules;
use App\Prices\VatSettings;
use App\Refusal;
use App\Safety\MoneyChange;
use App\Safety\MoneyChanges;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The own connections of a centre. Only the owner sees or changes them. */
final class SettingsController extends CentreController
{
    use HandlesConnections;

    /** The services from outside have a page of their own: HQ and owners look for them by that name. */
    public function integrations(Request $request, Connections $connections, MoneyChanges $changes): Response
    {
        return $this->index($request, $connections, $changes);
    }

    public function index(Request $request, Connections $connections, MoneyChanges $changes): Response
    {
        $this->allow($request, Ability::ManageConnections);

        return Inertia::render('centre/Settings', [
            ...$this->frame($request), 'part' => $request->routeIs('*.integrations') ? 'integrations' : 'settings', 'connections' => $connections->overview(), 'changes' => $changes->report($this->me($request), Country::of($this->centre($request)->country)),
            'pace' => $this->centre($request)->news_pace,
            'ready' => ['address' => BillSettings::current()->address !== null, 'bank' => BillSettings::current()->bank_details !== null, 'vat' => VatSettings::current()->registered],
        ]);
    }

    public function save(Request $request, string $kind, Connections $connections, Catalogue $catalogue, ActivityLog $log, MoneyChanges $changes, Modules $modules): RedirectResponse
    {
        $this->allow($request, Ability::ManageConnections);

        if ($kind === 'online' && ! $modules->open('online')) {
            throw new Refusal('Online payment is not in your package. You can add it under Package.');
        }

        $service = $request->string('service')->toString();

        if ($kind === 'online' && $changes->needed('online') && $connections->movesMoney($kind, $service, $request->array('keys'))) {
            $change = $changes->ask('online', ['service' => $service, 'keys' => $connections->keys($kind, $service, $request->array('keys'))], $this->me($request));

            return to_route('centre.integrations')->with('message', $this->changeWords($change->state));
        }

        $saved = $this->saveConnection($request, $kind, $connections, $catalogue);
        $title = $catalogue->offer($kind, $saved->service)['title'];
        $log->centre($this->me($request), 'connection.saved', ['service' => $title]);

        return to_route('centre.integrations')->with('message', $this->done("{$title} is saved", $kind === 'online' ? 'Now test it. Patients can pay after that.' : 'Now send a test to yourself.'));
    }

    public function test(Request $request, string $kind, Connections $connections, Templates $templates, ActivityLog $log): RedirectResponse
    {
        $this->allow($request, Ability::ManageConnections);
        [$connection, $ok] = $this->testConnection($request, $kind, $connections, $templates, $this->centre($request)->name, $this->me($request)->phone);
        $log->centre($this->me($request), $ok ? 'connection.works' : 'connection.fails', ['service' => $kind]);

        return to_route('centre.integrations')->with('message', $ok ? ($kind === 'online' ? $this->done('It works', 'Patients can pay online now. No money was moved for this test.') : (in_array($kind, ['sms', 'whatsapp', 'email'], true) ? $this->done('The test is sent', 'Look at your phone or mailbox.') : $this->done('It works', 'The service takes your keys.'))) : ['kind' => 'failed', 'title' => 'The test did not work', 'text' => (string) $connection->test_note]);
    }

    public function turn(Request $request, string $kind, Connections $connections, ActivityLog $log): RedirectResponse
    {
        $this->allow($request, Ability::ManageConnections);
        $active = $this->turned($request);
        ($connections->own($kind) ?? abort(404))->update(['active' => $active]);
        $log->centre($this->me($request), $active ? 'connection.on' : 'connection.off', ['service' => $kind]);

        return to_route('centre.integrations')->with('message', $active ? $this->done('It is on', $kind === 'online' ? 'Patients can pay online.' : 'New messages use it.') : $this->done('It is off', 'The keys are kept, so you can turn it on again.'));
    }

    public function agreeToChange(Request $request, string $change, MoneyChanges $changes): RedirectResponse
    {
        $this->allow($request, Ability::AgreeToMoneyChange);
        $changes->agree(MoneyChange::query()->findOrFail($change), $this->me($request));

        return to_route('centre.bills')->with('message', $this->done('You said yes', 'The new account starts in 24 hours. Until then you can still stop it.'));
    }

    public function stopChange(Request $request, string $change, MoneyChanges $changes): RedirectResponse
    {
        $this->allow($request, Ability::AgreeToMoneyChange);
        $changes->stop(MoneyChange::query()->findOrFail($change), $this->me($request));

        return to_route('centre.bills')->with('message', $this->done('The change is stopped', 'The old account stays. Did nobody expect this? Look at your team, and call us.'));
    }

    /** When this centre gets new functions. */
    public function news(Request $request, ActivityLog $log): RedirectResponse
    {
        $this->allow($request, Ability::ManageConnections);
        $pace = $request->validate(['pace' => ['required', Rule::in(['first', 'normal', 'last'])]], ['pace.*' => 'Choose one of the three.'])['pace'];
        $this->centre($request)->update(['news_pace' => $pace]);
        $log->centre($this->me($request), 'news.pace', ['pace' => $pace]);

        return to_route('centre.settings')->with('message', $this->done('Saved', match ($pace) {
            'first' => 'You get new functions early. Tell us when something is wrong: then we take it back.', 'last' => 'You get new functions when all others have them.', default => 'You get new functions with most other centres.'
        }));
    }

    public function messages(Request $request, MessageReport $report): Response
    {
        $this->allow($request, Ability::SeeMessages);

        return Inertia::render('centre/Messages', [...$this->frame($request), ...$report->overview(CentreMessage::query()), 'mayConnect' => $this->me($request)->may(Ability::ManageConnections)]);
    }
}
