<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Activity\ActivityLog;
use App\Apps\AppRules;
use App\Push\PushDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** The phone apps: which versions people have, the oldest that still works, notifications, and how people reach us. */
final class AppsController extends HqController
{
    public function index(Request $request, AppRules $rules, PushDesk $push): Response
    {
        $this->allow($request, HqAbility::ManageSettings);
        $connection = $push->connection();

        return Inertia::render('hq/Apps', [
            ...$this->frame($request), 'apps' => $rules->overview(), 'contact' => $rules->contact(), 'push' => $connection === null ? 'off' : ($connection->service === 'test' ? 'test' : 'on'),
            'leaving' => DB::table('accounts')->whereNotNull('leave_on')->count(), 'erased' => DB::table('account_erasures')->where('created_at', '>', now()->subDays(30))->count(),
        ]);
    }

    public function save(Request $request, AppRules $rules, ActivityLog $log): RedirectResponse
    {
        $this->allow($request, HqAbility::ManageSettings);
        $app = $this->named($request, 'app');
        $said = $request->validate(['oldest' => ['required', 'regex:'.AppRules::VERSION], 'ios' => ['nullable', 'url:https', 'max:200', 'regex:~^https://apps\.apple\.com/~'], 'android' => ['nullable', 'url:https', 'max:200', 'regex:~^https://play\.google\.com/~'], 'sure' => ['accepted']],
            ['oldest.*' => 'Type a version, for example 1.2.0.', 'ios.*' => 'This is not a page of the App Store.', 'android.*' => 'This is not a page of Google Play.', 'sure.*' => 'Look at the numbers, then tick the box.']);
        $rules->set($app, $said['oldest'], $said['ios'] ?? '', $said['android'] ?? '', $this->me($request)->name);
        $log->hq($this->me($request), 'app.rule', ['app' => AppRules::APPS[$app], 'version' => $said['oldest']]);

        return back()->with('message', $this->done('Saved', 'Older apps ask for an update from now on.'));
    }

    public function contact(Request $request, AppRules $rules, ActivityLog $log): RedirectResponse
    {
        $this->allow($request, HqAbility::ManageSettings);
        $said = $request->validate(['email' => ['required', 'email', 'max:200'], 'phone' => ['nullable', 'string', 'regex:/^[0-9 +()-]{9,30}$/']], ['email.*' => 'Type an email address that somebody reads.', 'phone.*' => 'This does not look like a phone number.']);
        $rules->reach($said['email'], trim($said['phone'] ?? ''));
        $log->hq($this->me($request), 'app.contact');

        return back()->with('message', $this->done('Saved', 'It stands on the support page now.'));
    }
}
