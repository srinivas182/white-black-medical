<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\ClaimTrial\SwitchTrial;
use App\ClaimTrial\TrialReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Before claims of real patients go through a switch: the trial, its certificate, and each medical aid. */
final class SwitchTrialController extends HqController
{
    public function index(Request $request): Response
    {
        $this->allow($request, HqAbility::KeepRunning);

        return Inertia::render('hq/SwitchTrial', [...$this->frame($request), 'page' => app(TrialReport::class)->page($request->string('switch')->limit(30, '')->toString(), $this->me($request)->may(HqAbility::ManageSettings))]);
    }

    public function run(Request $request): RedirectResponse
    {
        $this->allow($request, HqAbility::KeepRunning);
        $service = $request->validate(['service' => ['required', 'string', 'max:30']])['service'];
        $run = app(SwitchTrial::class)->run($service, $this->me($request)->name);

        return to_route('hq.switch-trial', ['switch' => $service])->with('message', $run->good === $run->cases ? $this->done('Every case passed', "{$run->cases} cases. This is no certificate: only the switch gives one.") : ['kind' => 'stopped', 'title' => $run->cases - $run->good.' of '.$run->cases.' did not pass', 'text' => 'They stand first. Open one to see the messages.']);
    }

    public function paper(Request $request, string $trial): Response
    {
        $this->allow($request, HqAbility::KeepRunning);

        return Inertia::render('hq/SwitchPaper', ['page' => app(TrialReport::class)->paper($trial)]);
    }

    public function certify(Request $request): RedirectResponse
    {
        $this->allow($request, HqAbility::ManageSettings);
        $said = $request->validate(['service' => ['required', 'string', 'max:30'], 'person' => ['required', 'string', 'min:4', 'max:80'], 'number' => ['required', 'string', 'min:2', 'max:60'], 'day' => ['required', 'date_format:Y-m-d'], 'until' => ['nullable', 'date_format:Y-m-d'], 'seen' => ['accepted']], ['person.*' => 'Type who said yes at the switch.', 'number.*' => 'Type the number that stands on the certificate.', 'day.*' => 'Choose the day on the certificate.', 'until.*' => 'Choose a day, or leave it empty.', 'seen.*' => 'Hold the certificate in your hand first, then tick it.']);
        app(TrialReport::class)->certify($said['service'], str($said['person'])->squish()->toString(), str($said['number'])->squish()->toString(), $said['day'], $said['until'] ?? null, $this->me($request)->name);

        return to_route('hq.switch-trial', ['switch' => $said['service']])->with('message', $this->done('The certificate is written down', 'Now open the medical aids, one by one.'));
    }

    public function stop(Request $request, string $certificate): RedirectResponse
    {
        $this->allow($request, HqAbility::ManageSettings);
        app(TrialReport::class)->stop($certificate, $this->why($request), $this->me($request)->name);

        return back()->with('message', $this->done('Ended', 'Nothing goes to this switch from now on.'));
    }

    public function open(Request $request): RedirectResponse
    {
        $this->allow($request, HqAbility::ManageSettings);
        $said = $request->validate(['service' => ['required', 'string', 'max:30'], 'scheme' => ['required', 'string', 'min:2', 'max:80']], ['scheme.*' => 'Type the name of the medical aid.']);
        app(TrialReport::class)->open($said['service'], str($said['scheme'])->squish()->toString(), $this->me($request)->name);

        return back()->with('message', $this->done('It is open', 'Claims for this medical aid can go through the link.'));
    }

    public function shut(Request $request, string $aid): RedirectResponse
    {
        $this->allow($request, HqAbility::ManageSettings);
        app(TrialReport::class)->shut($aid, $this->why($request), $this->me($request)->name);

        return back()->with('message', $this->done('It is closed', 'Centres send these claims by hand again.'));
    }

    private function why(Request $request): string
    {
        return str((string) $request->validate(['why' => ['required', 'string', 'min:3', 'max:200']], ['why.*' => 'Say why, in a few words.'])['why'])->squish()->toString();
    }
}
