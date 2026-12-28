<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Claims\ClaimLink;
use App\ClaimTrial\SideBySide;
use App\ClaimTrial\TrialRules;
use App\Prices\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Two systems for the same claims, side by side, and the money to the cent. */
final class ClaimSideController extends CentreController
{
    public function index(Request $request): Response
    {
        $this->here($request);

        return Inertia::render('centre/ClaimSides', [...$this->frame($request), 'page' => app(SideBySide::class)->page($this->centre($request)), 'joint' => $this->me($request)->may(Ability::SeeSwitching)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->here($request);
        $rules = app(TrialRules::class);
        $said = $request->validate(['kind' => ['required', Rule::in(array_keys($rules->kinds))], 'amount' => ['nullable', 'required_if:kind,less', 'string', 'max:15'], 'reason' => ['nullable', Rule::in(array_keys($rules->reasons))], 'words' => ['nullable', 'string', 'max:300']], ['kind.*' => 'Choose what the other system says.', 'amount.*' => 'Type how much it pays.', 'reason.*' => 'Choose why.', 'words.*' => 'Use at most 300 letters.']);

        try {
            $cents = $said['kind'] === 'less' ? Money::parse((string) $said['amount']) : 0;
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }

        $same = app(SideBySide::class)->say($this->named($request, 'claim'), $said['kind'], $cents, $said['reason'] ?? null, str($said['words'] ?? '')->squish()->toString(), $this->centre($request), $this->me($request));

        return back()->with('message', $same ? $this->done('Both say the same', 'To the cent.') : $this->done('The difference is written down', 'It stands on top until both say the same.'));
    }

    /** The bill was cancelled, and the medical aid has the claim. */
    public function takeBack(Request $request): RedirectResponse
    {
        $this->here($request);
        $id = $this->named($request, 'claim');
        app(ClaimLink::class)->takeBack($id, $this->centre($request), $this->me($request));

        return to_route('centre.claim', $id)->with('message', $this->done('We ask the medical aid', 'The answer stands in the history of this claim in a moment.'));
    }

    private function here(Request $request): void
    {
        $this->allow($request, Ability::WorkClaims);
        abort_unless(app(SideBySide::class)->on($this->centre($request)), 404);
    }
}
