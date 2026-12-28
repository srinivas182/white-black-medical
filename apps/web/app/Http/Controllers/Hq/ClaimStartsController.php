<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Centres\Centre;
use App\ClaimStart\ClaimStartReport;
use App\ClaimStart\ClaimStartRules;
use App\ClaimStart\ClaimStarts;
use App\ClaimStart\ClaimWatch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Which centre may send real claims, and how the claims of all of them do. HQ never sees a patient. */
final class ClaimStartsController extends HqController
{
    public function index(Request $request): Response
    {
        $this->allow($request, HqAbility::KeepRunning);

        return Inertia::render('hq/ClaimsLive', [...$this->frame($request), 'page' => app(ClaimStartReport::class)->page($this->me($request)->may(HqAbility::ManageSettings))]);
    }

    public function open(Request $request): RedirectResponse
    {
        $this->allow($request, HqAbility::ManageSettings);
        $said = $request->validate(['agreed' => ['required', 'string', 'min:4', 'max:80'], 'words' => ['nullable', 'string', 'max:200'], 'sure' => ['accepted']], ['agreed.*' => 'Type who of the centre said yes.', 'words.*' => 'At most 200 letters.', 'sure.*' => 'Tick this first.']);
        $centre = $this->centre($request);
        app(ClaimStarts::class)->open($centre, str($said['agreed'])->squish()->toString(), str($said['words'] ?? '')->squish()->toString(), $this->me($request));

        return back()->with('message', $this->done("{$centre->name} can begin", 'Its claims go through the link from now on. Look tomorrow how the first ones did.'));
    }

    public function stop(Request $request): RedirectResponse
    {
        $this->allow($request, HqAbility::ManageSettings);
        $why = $request->validate(['why' => ['required', 'string', 'min:5', 'max:200']], ['why.*' => 'Say why, in a few words.'])['why'];
        $centre = $this->centre($request);
        app(ClaimStarts::class)->stop($centre, str($why)->squish()->toString(), $this->me($request));

        return back()->with('message', $this->done("{$centre->name} sends by hand again", 'Claims that are on their way go on, and their answers still come in.'));
    }

    public function count(Request $request): RedirectResponse
    {
        $this->allow($request, HqAbility::KeepRunning);
        $centre = $this->centre($request);
        app(ClaimStarts::class)->count($centre);

        return back()->with('message', $this->done('Looked again', "What {$centre->name} still needs is up to date."));
    }

    public function limit(Request $request): RedirectResponse
    {
        $this->allow($request, HqAbility::ManageSettings);
        $most = $request->input('key') === ClaimWatch::MOST;
        $said = $request->validate(['key' => ['required', Rule::in([ClaimWatch::MOST, ...array_keys(app(ClaimStartRules::class)->numbers)])], 'value' => ['nullable', 'integer', $most ? 'between:1,100000' : 'between:0,100'], 'source' => ['required', 'string', 'min:5', 'max:200']], ['value.*' => $most ? 'A whole number, from 1.' : 'A whole number from 0 to 100, or nothing.', 'source.*' => 'Say who decided it, and when.']);
        app(ClaimWatch::class)->set($said['key'], isset($said['value']) ? (int) $said['value'] : null, str($said['source'])->squish()->toString(), $this->me($request));

        return back()->with('message', $this->done('Written down', 'It counts for the next centre at once.'));
    }

    /** Only one that stands on the list. */
    private function centre(Request $request): Centre
    {
        return Centre::query()->where('status', 'active')->whereIn('id', DB::table('claim_needs')->select('for_centre_id'))->whereKey($this->named($request, 'centre'))->firstOrFail();
    }
}
