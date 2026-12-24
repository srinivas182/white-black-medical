<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Bills\DrawerReport;
use App\Bills\Drawers;
use App\Http\Requests\AmountRequest;
use App\Http\Requests\CountRequest;
use App\Prices\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class DrawersController extends CentreController
{
    use FindsDrawers;

    public function index(Request $request, DrawerReport $report): Response
    {
        $this->allow($request, Ability::SeeBills);

        return Inertia::render('centre/Cash', [...$this->frame($request), ...$report->overview($this->me($request), $this->country($request))]);
    }

    public function start(AmountRequest $request, Drawers $drawers): RedirectResponse
    {
        $this->allow($request, Ability::MakeBills);
        $drawers->start($request->cents(), $this->country($request), $this->me($request));

        return to_route('centre.cash')->with('message', $this->done('Your drawer is open', 'Cash that you take is added by itself.'));
    }

    public function show(Request $request, string $drawer, DrawerReport $report): Response
    {
        return Inertia::render('centre/Drawer', [...$this->frame($request), 'drawer' => $report->full($this->drawer($request, $drawer), $this->me($request), $this->country($request))]);
    }

    public function move(AmountRequest $request, string $drawer, Drawers $drawers): RedirectResponse
    {
        $this->allow($request, Ability::MakeBills);
        $drawers->move($this->drawer($request, $drawer), $request->cents(), $request->string('reason')->squish()->toString(), $request->string('key')->toString(), $this->country($request), $this->me($request));

        return to_route('centre.drawer', $drawer)->with('message', $this->done('Written down', 'A mistake? Write the same amount the other way.'));
    }

    public function count(CountRequest $request, string $drawer, Drawers $drawers): RedirectResponse
    {
        $found = $this->mine($request, $drawer);
        $country = $this->country($request);
        $counted = $drawers->count($found, $request->pieces(), $request->string('key')->toString(), $country, $this->me($request));
        $off = $counted->difference() ?? 0;

        return to_route('centre.drawer', $drawer)->with('message', $counted->state === 'agreed'
            ? $this->done('The drawer is right', 'It is finished. Put the cash away.')
            : ['kind' => 'stopped', 'title' => Money::text(abs($off), $country->sign).($off < 0 ? ' too little' : ' too much'), 'text' => 'Count again, or say why.']);
    }

    public function explain(Request $request, string $drawer, Drawers $drawers): RedirectResponse
    {
        $found = $this->mine($request, $drawer);
        $drawers->explain($found, trim($request->validate(['reason' => ['required', 'string', 'max:300']], ['reason.*' => 'Type the reason.'])['reason']), $this->country($request), $this->me($request));

        return to_route('centre.drawer', $drawer)->with('message', $found->state === 'agreed' ? $this->done('The drawer is finished', 'Your reason stays in the history.') : $this->done('Sent for a yes', 'The owner or practice manager looks at it.'));
    }

    public function answer(Request $request, string $drawer, Drawers $drawers): RedirectResponse
    {
        $this->allow($request, Ability::AgreeToDrawers);
        $data = $request->validate(['yes' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:300']], ['note.*' => 'Keep it under 300 letters.']);
        $drawers->answer($this->drawer($request, $drawer), (bool) $data['yes'], $data['note'] ?? null, $this->country($request), $this->me($request));

        return to_route('centre.cash')->with('message', (bool) $data['yes'] ? $this->done('The drawer is finished', 'The difference and the reason stay in the history.') : $this->done('Sent back', 'The person sees your words and counts again.'));
    }
}
