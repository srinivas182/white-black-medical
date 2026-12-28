<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Finance\BankDesk;
use App\Finance\FinanceRules;
use App\Finance\OtherAccount;
use App\Matching\RemitDesk;
use App\Matching\Shapes;
use App\Matching\UnknownColumns;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The file of the bank, and what each line belongs to. */
final class BankController extends CentreController
{
    use OpensFinance;

    public function index(Request $request, BankDesk $desk): Response
    {
        $this->open($request);

        return Inertia::render('centre/FinanceBank', [...$this->frame($request), 'bank' => $desk->page($request->string('only')->toString() === 'done' ? 'done' : 'open', $this->country($request)), 'columns' => $request->session()->get('columns')]);
    }

    /** The file is read and thrown away. Only day, amount and short words are kept. */
    public function read(Request $request, BankDesk $desk, FinanceRules $rules): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['file' => ['required', 'file', 'max:'.intdiv($rules->bank['mostBytes'], 1000)], 'other' => ['nullable', 'boolean'], 'mark' => ['nullable', 'string', 'size:64'], 'chosen' => ['array:day,amount,in,out,words,words2'], 'chosen.*' => ['nullable', 'integer', 'between:0,29']], ['file.required' => 'Choose the file that you downloaded from your bank.', 'file.*' => 'This file is too big. Download fewer months.']);
        $file = $request->file('file');
        $with = app(RemitDesk::class)->on($this->centre($request));
        $chosen = $with ? array_map(intval(...), array_filter($said['chosen'] ?? [], is_numeric(...))) : [];

        if ($chosen !== [] && (! isset($chosen['day']) || (! isset($chosen['amount']) && ! isset($chosen['in'], $chosen['out'])))) {
            return back()->withErrors(['columns' => 'Choose the day, and the amount: one column, or in and out.'])->with('columns', $request->session()->get('columns'));
        }

        try {
            $n = $desk->read($file instanceof UploadedFile ? (string) $file->get() : '', $request->boolean('other'), $this->country($request), $this->me($request), $with ? app(Shapes::class)->known('bank', $chosen, $said['mark'] ?? '', $this->me($request)) : null);
        } catch (UnknownColumns $e) {
            return back()->withErrors(['columns' => $e->getMessage()])->with('columns', ['mark' => $e->mark, 'names' => $e->names, 'examples' => $e->examples]);
        } catch (OtherAccount $e) {
            return back()->withErrors(['other' => $e->getMessage()]);
        }

        $itself = $with && $n['added'] > 0 ? app(RemitDesk::class)->auto($this->centre($request), $this->me($request)) : 0;
        $known = $n['known'] === 0 ? '' : ($n['known'] === 1 ? ' One line was here already.' : " {$n['known']} lines were here already.");

        return to_route('centre.finance.bank')->with('message', $n['added'] === 0 ? $this->done('Nothing new', 'Every line of this file was here already.') : $this->done($n['added'] === 1 ? 'One new line' : "{$n['added']} new lines", ($itself === 0 ? 'Now see where they belong.' : 'What is sure is matched by itself. Look at the rest.')." We did not keep the file.{$known}"));
    }

    public function match(Request $request, BankDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['kind' => ['required', Rule::in(['payments', 'deposit', 'cost', 'statement', 'bill'])], 'ids' => ['required', 'array', 'max:500'], 'ids.*' => ['uuid']], ['ids.*' => 'Choose what this line belongs to.', 'kind.*' => 'Choose what this line belongs to.']);
        $desk->match($this->named($request, 'line'), $said['kind'], array_values($said['ids']), $this->country($request), $this->me($request));

        return back()->with('message', $this->done('Matched', 'A mistake? Find it under "Done" and undo it.'));
    }

    public function other(Request $request, BankDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['words' => ['required', 'string', 'max:200']], ['words.*' => 'Write what it is, up to 200 letters.']);
        $desk->other($this->named($request, 'line'), str($said['words'])->squish()->toString(), $this->country($request), $this->me($request));

        return back()->with('message', $this->done('Written down', 'This line is finished. It does not count as income or cost.'));
    }

    public function cost(Request $request, BankDesk $desk, FinanceRules $rules): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['kind' => ['required', Rule::in(array_keys($rules->kinds))], 'name' => ['required', 'string', 'max:80']], ['kind.*' => 'Choose what it is for.', 'name.*' => 'Write what it is, up to 80 letters.']);
        $cost = $desk->newCost($this->named($request, 'line'), $said['kind'], str($said['name'])->squish()->toString(), $this->country($request), $this->me($request));

        return back()->with('message', $cost->refresh()->approved_by === null ? $this->done('It is a cost now', 'It counts when the owner or practice manager says yes.') : $this->done('It is a cost now', 'It is marked as paid.'));
    }

    public function sure(Request $request, BankDesk $desk): RedirectResponse
    {
        $this->open($request);
        $n = $desk->matchSure($this->country($request), $this->me($request));

        return back()->with('message', $n === 0 ? ['kind' => 'stopped', 'title' => 'Nothing was matched', 'text' => 'Look at the lines one by one.'] : $this->done($n === 1 ? 'One line is matched' : "{$n} lines are matched", 'Look at them under "Done". You can undo each one.'));
    }

    public function undo(Request $request, BankDesk $desk): RedirectResponse
    {
        $this->open($request);
        $desk->undo($this->named($request, 'line'), $this->country($request), $this->me($request));

        return back()->with('message', $this->done('Undone', 'The line is open again. A payment that was written down stays on its bill.'));
    }
}
