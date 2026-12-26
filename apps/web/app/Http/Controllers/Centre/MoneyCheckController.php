<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Activity\ActivityLog;
use App\Files\Table;
use App\Finance\MoneyCheck;
use App\Finance\Months;
use App\Look\Looks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as File;
use Inertia\Inertia;
use Inertia\Response;

/** The Money check of a centre: does everything fit, and what is open? */
final class MoneyCheckController extends CentreController
{
    use OpensFinance;

    public function index(Request $request, MoneyCheck $check): Response
    {
        $this->look($request, $check);

        return Inertia::render('centre/FinanceCheck', [...$this->frame($request), 'check' => $check->page($this->month($request), $this->centre($request), $this->me($request))]);
    }

    public function answer(Request $request, MoneyCheck $check): RedirectResponse
    {
        $this->look($request, $check);
        $said = $request->validate(['target' => ['required', 'string', 'max:80'], 'why' => ['required', 'string', 'max:200']], ['why.*' => 'Write what you found, up to 200 letters.', 'target.*' => 'Choose a line.']);
        $check->answer($this->month($request), $said['target'], str($said['why'])->squish()->toString(), $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('Written down', 'Your name and your words stand next to it.'));
    }

    public function takeBack(Request $request, MoneyCheck $check): RedirectResponse
    {
        $this->look($request, $check);
        $check->takeBack($this->named($request, 'answer'), $this->me($request));

        return back()->with('message', $this->done('It is open again', 'What was written stays in the activity list.'));
    }

    public function file(Request $request, MoneyCheck $check, ActivityLog $log): File
    {
        $this->look($request, $check);
        $month = $this->month($request);
        $log->centre($this->me($request), 'money.taken', ['month' => Months::title($month)]);

        return Table::download($check->table($month, $this->centre($request), $this->me($request)), 'money-check-'.substr($month, 0, 7));
    }

    public function paper(Request $request, MoneyCheck $check, Looks $looks): Response
    {
        $this->look($request, $check);
        $centre = $this->centre($request);

        return Inertia::render('centre/MoneyCheckPaper', ['check' => $check->page($this->month($request), $centre, $this->me($request)), 'centre' => $looks->of($centre)->name(), 'look' => $looks->of($centre)->front(), 'made' => $this->country($request)->today()->toDateString(), 'by' => $this->me($request)->name]);
    }

    private function look(Request $request, MoneyCheck $check): void
    {
        $this->open($request);
        $check->on($this->centre($request)) || abort(404);
    }
}
