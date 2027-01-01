<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Access\RoleBook;
use App\Activity\ActivityLog;
use App\Connections\Catalogue;
use App\Connections\Connections;
use App\Connections\HqConnection;
use App\Http\Controllers\HandlesConnections;
use App\Launch\LaunchGate;
use App\Messages\HqMessage;
use App\Messages\MessageReport;
use App\Messages\Templates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class SettingsController extends HqController
{
    use HandlesConnections;

    public function __construct(RoleBook $roles, private readonly ActivityLog $log)
    {
        parent::__construct($roles);
    }

    /** The services from outside have a page of their own: HQ and owners look for them by that name. */
    public function integrations(Request $request, Connections $connections, LaunchGate $gate): Response
    {
        return $this->index($request, $connections, $gate);
    }

    public function index(Request $request, Connections $connections, LaunchGate $gate): Response
    {
        $this->allow($request, HqAbility::ManageSettings);

        return Inertia::render('hq/Settings', [...$this->frame($request), 'part' => $request->routeIs('*.integrations') ? 'integrations' : 'settings', 'connections' => $connections->overview(), 'doors' => $gate->page($request, $this->me($request))['doors']]);
    }

    public function save(Request $request, string $kind, Connections $connections, Catalogue $catalogue): RedirectResponse
    {
        $this->allow($request, HqAbility::ManageSettings);
        $saved = $this->saveConnection($request, $kind, $connections, $catalogue);
        $title = $catalogue->offer($kind, $saved->service)['title'];
        $this->log->hq($this->me($request), 'connection.saved', ['service' => $title]);

        return to_route('hq.integrations')->with('message', $this->done("{$title} is saved", 'Now send a test to yourself.'));
    }

    public function test(Request $request, string $kind, Connections $connections, Templates $templates): RedirectResponse
    {
        $this->allow($request, HqAbility::ManageSettings);
        [$connection, $ok] = $this->testConnection($request, $kind, $connections, $templates, 'Black and White Medicals', $this->account($request)->phone);
        $this->log->hq($this->me($request), $ok ? 'connection.works' : 'connection.fails', ['service' => $kind]);

        return to_route('hq.integrations')->with('message', $ok ? $this->done('The test is sent', 'Look at your phone or mailbox.') : ['kind' => 'failed', 'title' => 'The test did not work', 'text' => (string) $connection->test_note]);
    }

    public function turn(Request $request, string $kind, Connections $connections): RedirectResponse
    {
        $this->allow($request, HqAbility::ManageSettings);
        $active = $this->turned($request);
        ($connections->own($kind) ?? abort(404))->update(['active' => $active]);
        $this->log->hq($this->me($request), $active ? 'connection.on' : 'connection.off', ['service' => $kind]);

        return to_route('hq.integrations')->with('message', $active ? $this->done('It is on', 'New messages use it.') : $this->done('It is off', 'The keys are kept, so you can turn it on again.'));
    }

    /** Centres without their own service send with ours, and HQ pays for it. */
    public function share(Request $request, string $kind): RedirectResponse
    {
        $this->allow($request, HqAbility::ManageSettings);
        $shared = (bool) $request->validate(['shared' => ['required', 'boolean']])['shared'];
        HqConnection::query()->where('kind', $kind)->firstOrFail()->update(['shared' => $shared]);
        $this->log->hq($this->me($request), $shared ? 'connection.shared' : 'connection.not_shared', ['service' => $kind]);

        return to_route('hq.integrations')->with('message', $shared ? $this->done('Centres can use it', 'HQ pays for what they send.') : $this->done('Only HQ uses it now', 'Each centre connects its own service.'));
    }

    public function messages(Request $request, MessageReport $report): Response
    {
        $this->allow($request, HqAbility::ManageSettings);

        return Inertia::render('hq/Messages', [...$this->frame($request), ...$report->overview(HqMessage::query())]);
    }
}
