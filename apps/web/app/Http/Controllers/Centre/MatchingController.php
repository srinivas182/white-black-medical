<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Bills\Bill;
use App\Country\Country;
use App\Matching\LetGoDesk;
use App\Matching\MatchReport;
use App\Matching\MatchRules;
use App\Matching\NoPayDay;
use App\Matching\RemitDesk;
use App\Matching\Shapes;
use App\Matching\UnknownColumns;
use App\Prices\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;

/** Payments of medical aids and the bank find their bills. For who works with claims, and for finance. */
final class MatchingController extends CentreController
{
    public function index(Request $request): Response
    {
        $this->open($request);

        return Inertia::render('centre/Matching', [...$this->frame($request), 'page' => app(MatchReport::class)->page($this->centre($request), $this->me($request)), 'columns' => $request->session()->get('columns')]);
    }

    public function read(Request $request): RedirectResponse
    {
        $this->open($request);
        $rules = app(MatchRules::class);
        $today = Country::of($this->centre($request)->country)->today()->toDateString();
        $said = $request->validate(['file' => ['required', 'file', 'max:'.intdiv($rules->number('mostBytes'), 1000)], 'scheme' => ['required', 'string', 'min:3', 'max:80'], 'on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.$today], 'mark' => ['nullable', 'string', 'size:64'], 'chosen' => ['array:'.implode(',', array_keys($rules->columns))], 'chosen.*' => ['nullable', 'integer', 'between:0,29']],
            ['file.required' => 'Choose the list that came with the payment.', 'file.*' => 'This file is too big. Read one payment at a time.', 'scheme.*' => 'Say which medical aid paid.', 'on.*' => 'Choose the day when they paid. Not a day to come.', 'chosen.*' => 'Choose a column of this list.']);
        $file = $request->file('file');
        $desk = app(RemitDesk::class);
        $chosen = array_map(intval(...), array_filter($said['chosen'] ?? [], is_numeric(...)));

        try {
            $n = $desk->read($file instanceof UploadedFile ? (string) $file->get() : '', str($said['scheme'])->squish()->toString(), $said['on'] ?? null, app(Shapes::class)->known('remit', $chosen, $said['mark'] ?? '', $this->me($request)), $this->centre($request), $this->me($request));
        } catch (UnknownColumns $e) {
            return back()->withErrors(['columns' => $chosen === [] ? $e->getMessage() : 'Choose what they paid, and your bill number. Without your number: the member and the day of the visit.'])->with('columns', ['mark' => $e->mark, 'names' => $e->names, 'examples' => $e->examples]);
        } catch (NoPayDay $e) {
            return back()->withErrors(['on' => $e->getMessage()]);
        }

        if ($n['added'] === 0) {
            return back()->with('message', $this->done('Nothing new', 'Every claim of this file was here already. Nothing counts twice.'));
        }

        $itself = $desk->auto($this->centre($request), $this->me($request));

        return (count($n['ids']) === 1 ? to_route('centre.matching.one', $n['ids'][0]) : to_route('centre.matching'))->with('message', $this->done($n['added'] === 1 ? 'One claim is read' : "{$n['added']} claims are read", $itself === 0 ? 'Now find the money at the bank. We did not keep the file.' : 'What is sure is matched by itself. We did not keep the file.'));
    }

    public function show(Request $request): Response
    {
        $this->open($request);

        return Inertia::render('centre/MatchingOne', [...$this->frame($request), 'remit' => app(MatchReport::class)->one($this->named($request, 'remit'), $this->centre($request))]);
    }

    public function tie(Request $request): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['line' => ['required', 'uuid']], ['line.*' => 'Choose a line of the bank.']);
        $remit = app(RemitDesk::class)->tie($this->named($request, 'remit'), $said['line'], $this->me($request));
        $n = app(RemitDesk::class)->sure($remit, $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('The money is there', $n === 0 ? 'Now look at the claims, one by one.' : ($n === 1 ? 'One claim is written down by itself.' : "{$n} claims are written down by themselves.")));
    }

    public function untie(Request $request): RedirectResponse
    {
        $this->open($request);
        app(RemitDesk::class)->untie($this->named($request, 'remit'), $this->me($request));

        return back()->with('message', $this->done('Undone', 'The line of the bank is free again.'));
    }

    public function settle(Request $request): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['number' => ['nullable', 'integer', 'between:1,999999999']], ['number.*' => 'Type the number of the bill.']);
        $bill = app(RemitDesk::class)->settle($this->named($request, 'remit'), $this->named($request, 'one'), isset($said['number']) ? (int) $said['number'] : null, $this->centre($request), $this->me($request));

        return back()->with('message', $this->done("It is on bill {$bill->number}", 'A mistake? Take it back in the list.'));
    }

    public function aside(Request $request): RedirectResponse
    {
        $this->open($request);
        app(RemitDesk::class)->aside($this->named($request, 'remit'), $this->named($request, 'one'), $this->why($request), $this->me($request));

        return back()->with('message', $this->done('Put aside', 'The money stays on the list of money without a place, until somebody finds it.'));
    }

    public function undo(Request $request): RedirectResponse
    {
        $this->open($request);
        app(RemitDesk::class)->undo($this->named($request, 'remit'), $this->named($request, 'one'), $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('Taken back', 'The line is open again. What was written down stays in the history.'));
    }

    public function day(Request $request): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['day' => ['required', 'date_format:Y-m-d']]);
        app(MatchReport::class)->closeDay($said['day'], $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('This day fits', 'Your name stands next to it. When something changes, the day opens again by itself.'));
    }

    public function letGo(Request $request): RedirectResponse
    {
        $this->open($request);
        $ask = app(LetGoDesk::class)->ask($this->named($request, 'bill'), $this->why($request), $this->me($request));

        return back()->with('message', $this->done(Money::text($ask->cents).' waits for a second person', 'The owner or practice manager says yes or no. Until then nothing changes.'));
    }

    public function sayLetGo(Request $request): RedirectResponse
    {
        $this->open($request, Ability::CorrectBills);
        $yes = (bool) $request->validate(['yes' => ['required', 'boolean']])['yes'];
        $ask = app(LetGoDesk::class)->say($this->named($request, 'gone'), $yes, $this->centre($request), $this->me($request));
        $number = Bill::query()->whereKey($ask->bill_id)->value('number');

        return back()->with('message', $yes ? $this->done("Bill {$number} is finished", 'A credit note is written over '.Money::text($ask->cents).'. Nobody asks for it any more.') : $this->done('It stays open', 'Now decide who pays the rest.'));
    }

    private function why(Request $request): string
    {
        return str((string) $request->validate(['why' => ['required', 'string', 'min:3', 'max:200']], ['why.*' => 'Say why, in a few words.'])['why'])->squish()->toString();
    }

    private function open(Request $request, ?Ability $needs = null): void
    {
        abort_unless(app(RemitDesk::class)->on($this->centre($request)), 404);
        $me = $this->me($request);
        abort_unless($needs === null ? $me->may(Ability::WorkClaims) || $me->may(Ability::SeeFinance) : $me->may($needs), 403);
    }
}
