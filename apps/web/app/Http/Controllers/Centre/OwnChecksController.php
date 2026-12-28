<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Claims\ClaimDesk;
use App\ClaimStart\BetterReport;
use App\ClaimStart\ClaimStartRules;
use App\ClaimStart\OwnChecks;
use App\Prices\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** How many claims are paid at the first try, and the own checks of a centre. */
final class OwnChecksController extends CentreController
{
    public function index(Request $request): Response
    {
        $this->here($request);

        return Inertia::render('centre/ClaimsBetter', [...$this->frame($request), 'page' => app(BetterReport::class)->page($this->centre($request), $this->me($request))]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->here($request);
        $rules = app(ClaimStartRules::class);
        $said = $request->validate([
            'scheme' => ['nullable', 'string', 'max:80'], 'service' => ['nullable', 'uuid'], 'what' => ['required', Rule::in(array_keys($rules->checks))], 'number' => ['nullable', 'string', 'max:12'], 'words' => ['required', 'string', 'min:5', 'max:120'], 'key' => ['required', 'uuid'],
        ], ['what.*' => 'Choose when it warns.', 'words.*' => 'Write what to look at, 5 to 120 letters.']);
        $scheme = str($said['scheme'] ?? '')->squish()->toString();
        app(OwnChecks::class)->write(['scheme' => $scheme === '' ? null : $scheme, 'service' => $said['service'] ?? null, 'what' => $said['what'], 'number' => $rules->checks[$said['what']]['number'] === null ? null : $this->number($said['what'], trim($said['number'] ?? '')), 'words' => str($said['words'])->squish()->rtrim('.')->toString(), 'key' => $said['key']], $this->me($request));

        return back()->with('message', $this->done('It is written down', 'It does not warn yet. Look what it would have done, and ask a colleague to turn it on.'));
    }

    public function on(Request $request): RedirectResponse
    {
        $this->here($request);
        app(OwnChecks::class)->turnOn($this->named($request, 'check'), $this->me($request));

        return back()->with('message', $this->done('It warns from now on', 'A claim is never changed by it. Somebody looks, and decides.'));
    }

    public function off(Request $request): RedirectResponse
    {
        $this->here($request);
        app(OwnChecks::class)->turnOff($this->named($request, 'check'), $this->me($request));

        return back()->with('message', $this->done('It is off', 'It does not warn any more.'));
    }

    private function number(string $what, string $typed): int
    {
        try {
            $number = $what === 'amount' ? Money::parse($typed) : (preg_match('/^\d{1,3}$/', $typed) === 1 ? (int) $typed : 0);
        } catch (InvalidArgumentException) {
            $number = 0;
        }

        $number > 0 || throw ValidationException::withMessages(['number' => $what === 'amount' ? 'Type an amount, for example 1500.' : 'Type the days, from 1 to 999.']);

        return $number;
    }

    private function here(Request $request): void
    {
        $this->allow($request, Ability::WorkClaims);
        abort_unless(app(ClaimDesk::class)->on($this->centre($request)) && app(OwnChecks::class)->on($this->centre($request)), 404);
    }
}
