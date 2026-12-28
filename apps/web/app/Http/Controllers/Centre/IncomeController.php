<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Bills\BillSettings;
use App\Bills\DayReport;
use App\Bills\IncomeReport;
use App\Bills\Safe;
use App\Bills\SafeMove;
use App\Bills\SafeReport;
use App\Http\Requests\SafeRequest;
use App\Prices\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** The money of the centre for the owner: income, the safe and the paper of the day. */
final class IncomeController extends CentreController
{
    use FindsDrawers;

    /** A bigger difference always needs a second person. */
    private const int MOST_SMALL_CENTS = 10_000;

    public function index(Request $request, IncomeReport $report): Response
    {
        $this->allow($request, Ability::SeeIncome);
        $period = $request->validate(['period' => ['nullable', Rule::in(['day', 'week', 'month'])]])['period'] ?? 'month';

        return Inertia::render('centre/Income', [...$this->frame($request), ...$report->page($this->country($request), $period)]);
    }

    public function safe(Request $request, SafeReport $report): Response
    {
        $this->allow($request, Ability::KeepSafe);

        return Inertia::render('centre/Safe', [...$this->frame($request), ...$report->page($this->me($request), $this->country($request))]);
    }

    public function move(SafeRequest $request, Safe $safe): RedirectResponse
    {
        $this->allow($request, Ability::KeepSafe);
        [$cents, $note, $key, $country, $me] = [$request->cents(), $request->note(), $request->string('key')->toString(), $this->country($request), $this->me($request)];

        switch ($request->string('what')->toString()) {
            case 'bank':
                $safe->deposit($cents, $note, $key, $country, $me);
                $message = $this->done('The deposit is written down', 'Look for it on the bank statement in a few days.');
                break;
            case 'count':
                $message = $safe->count($cents, $note, $key, $country, $me) === 0 ? $this->done('The safe is right', 'Every rand is there.') : $this->done('The count is saved', 'The difference and the reason stay in the history.');
                break;
            default:
                $safe->other($request->string('what')->toString() === 'out' ? -$cents : $cents, $note, $key, $country, $me);
                $message = $this->done('Written down', 'A mistake? Tap Undo in the list.');
        }

        return to_route('centre.safe')->with('message', $message);
    }

    public function undo(Request $request, string $move, Safe $safe): RedirectResponse
    {
        $this->allow($request, Ability::KeepSafe);
        $safe->undo(SafeMove::query()->findOrFail($move), $this->country($request), $this->me($request));

        return to_route('centre.safe')->with('message', $this->done('Undone', 'Both lines stay in the history.'));
    }

    public function seen(Request $request, string $move, Safe $safe): RedirectResponse
    {
        $this->allow($request, Ability::KeepSafe);
        $safe->seenAtBank(SafeMove::query()->findOrFail($move), $this->country($request), $this->me($request));

        return to_route('centre.safe')->with('message', $this->done('The money is in the bank', 'This deposit is finished.'));
    }

    public function paper(Request $request, DayReport $report): Response
    {
        $this->allow($request, Ability::SeeAllDrawers);
        $today = $this->country($request)->today()->toDateString();
        $day = $request->validate(['day' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.$today]])['day'] ?? $today;

        return Inertia::render('centre/DayPaper', ['paper' => $report->paper($this->centre($request), $day, $this->me($request)), 'today' => $today]);
    }

    public function limit(Request $request, ActivityLog $log): RedirectResponse
    {
        $this->allow($request, Ability::SetBills);

        try {
            $cents = Money::parse($request->string('limit')->toString());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['limit' => $e->getMessage()]);
        }

        if ($cents > self::MOST_SMALL_CENTS) {
            return back()->withErrors(['limit' => 'Choose '.Money::text(10_000).' or less. A bigger difference needs a second person.']);
        }

        $settings = BillSettings::current();

        if ($settings->small_difference_cents !== $cents) {
            $sign = $this->country($request)->sign;
            $log->centre($this->me($request), 'drawer.limit', ['before' => Money::text($settings->small_difference_cents, $sign), 'now' => Money::text($cents, $sign)]);
            $settings->fill(['small_difference_cents' => $cents])->save();
        }

        return to_route('centre.cash')->with('message', $this->done('Saved', $cents === 0 ? 'Every difference needs a yes.' : 'Up to this amount a reason is enough, three times in 30 days per person.'));
    }
}
