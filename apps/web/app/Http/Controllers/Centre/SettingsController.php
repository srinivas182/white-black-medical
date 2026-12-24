<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Bills\BillSettings;
use App\Connections\Catalogue;
use App\Connections\Connections;
use App\Http\Controllers\HandlesConnections;
use App\Messages\CentreMessage;
use App\Messages\MessageReport;
use App\Messages\Templates;
use App\Prices\VatSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The own connections of a centre. Only the owner sees or changes them. */
final class SettingsController extends CentreController
{
    use HandlesConnections;

    public function index(Request $request, Connections $connections): Response
    {
        $this->allow($request, Ability::ManageConnections);

        return Inertia::render('centre/Settings', [
            ...$this->frame($request), 'connections' => $connections->overview(),
            'ready' => ['address' => BillSettings::current()->address !== null, 'bank' => BillSettings::current()->bank_details !== null, 'vat' => VatSettings::current()->registered],
        ]);
    }

    public function save(Request $request, string $kind, Connections $connections, Catalogue $catalogue, ActivityLog $log): RedirectResponse
    {
        $this->allow($request, Ability::ManageConnections);
        $saved = $this->saveConnection($request, $kind, $connections, $catalogue);
        $title = $catalogue->offer($kind, $saved->service)['title'];
        $log->centre($this->me($request), 'connection.saved', ['service' => $title]);

        return to_route('centre.settings')->with('message', $this->done("{$title} is saved", $kind === 'online' ? 'Now test it. Patients can pay after that.' : 'Now send a test to yourself.'));
    }

    public function test(Request $request, string $kind, Connections $connections, Templates $templates, ActivityLog $log): RedirectResponse
    {
        $this->allow($request, Ability::ManageConnections);
        [$connection, $ok] = $this->testConnection($request, $kind, $connections, $templates, $this->centre($request)->name, $this->me($request)->phone);
        $log->centre($this->me($request), $ok ? 'connection.works' : 'connection.fails', ['service' => $kind]);

        return to_route('centre.settings')->with('message', $ok ? ($kind === 'online' ? $this->done('It works', 'Patients can pay online now. No money was moved for this test.') : $this->done('The test is sent', 'Look at your phone or mailbox.')) : ['kind' => 'failed', 'title' => 'The test did not work', 'text' => (string) $connection->test_note]);
    }

    public function turn(Request $request, string $kind, Connections $connections, ActivityLog $log): RedirectResponse
    {
        $this->allow($request, Ability::ManageConnections);
        $active = $this->turned($request);
        ($connections->own($kind) ?? abort(404))->update(['active' => $active]);
        $log->centre($this->me($request), $active ? 'connection.on' : 'connection.off', ['service' => $kind]);

        return to_route('centre.settings')->with('message', $active ? $this->done('It is on', $kind === 'online' ? 'Patients can pay online.' : 'New messages use it.') : $this->done('It is off', 'The keys are kept, so you can turn it on again.'));
    }

    public function messages(Request $request, MessageReport $report): Response
    {
        $this->allow($request, Ability::SeeMessages);

        return Inertia::render('centre/Messages', [...$this->frame($request), ...$report->overview(CentreMessage::query()), 'mayConnect' => $this->me($request)->may(Ability::ManageConnections)]);
    }
}
