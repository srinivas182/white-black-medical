<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\MoneyDay\MoneyDayDesk;
use App\MoneyDay\MoneyDayPages;
use App\MoneyDay\MoneyDayRules;
use App\Prices\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Money today: what waits, the first real bills, and days that agree. */
final class MoneyDayController extends CentreController
{
    public function index(Request $request, MoneyDayPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/MoneyToday', [...$this->frame($request), 'board' => $pages->board($this->centre($request), $this->me($request))]);
    }

    public function day(Request $request, MoneyDayPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/MoneyDay', [...$this->frame($request), 'file' => $pages->day($this->date($request), $this->centre($request), $this->me($request))]);
    }

    public function plan(Request $request, MoneyDayDesk $desk, MoneyDayRules $rules): RedirectResponse
    {
        $this->open($request, Ability::SeeFinance);
        $n = $rules->number(...);
        $said = $request->validate(['lines' => ['required', 'array', "max:{$n('mostReady')}"], 'lines.*.key' => ['nullable', 'string', 'max:20'], 'lines.*.words' => ['required', 'string', 'min:3', 'max:160'], 'looks' => ['required', 'integer', "between:0,{$n('mostLooks')}"]],
            ['lines.required' => 'Write at least one thing.', 'lines.max' => "At most {$n('mostReady')} things.", 'lines.*.words.*' => 'Write 3 to 160 letters.', 'looks.*' => "Write a number from 0 to {$n('mostLooks')}."]);
        $desk->plan(array_values(array_map(fn (array $l): array => ['key' => $l['key'] ?? null, 'words' => $this->plain((string) $l['words'])], $said['lines'])), (int) $said['looks'], $this->me($request));

        return $this->board('The list is written down', 'Tick each thing when it is true.');
    }

    public function tick(Request $request, MoneyDayDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SeeFinance);
        $said = $request->validate(['ready' => ['required', 'string', 'max:20'], 'done' => ['required', 'boolean']]);
        $desk->tick($said['ready'], (bool) $said['done'], $this->me($request));

        return back();
    }

    public function sign(Request $request, MoneyDayDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['print' => ['required', 'string', 'size:64'], 'words' => ['required', 'string', 'min:10', 'max:500']], ['words.*' => 'Write in your own words what you looked at, and what you think.']);
        $desk->sign($said['print'], $this->plain($said['words']), $this->me($request));

        return $this->board('Your name stands under it', 'Two people are needed. Then somebody says that it begins.');
    }

    public function begin(Request $request, MoneyDayDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SeeFinance);
        $desk->begin($this->me($request));

        return $this->board('Real bills of stays can be closed now', 'The money goes straight to your hospital. Look at this page each morning.');
    }

    public function wait(Request $request, MoneyDayDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['why' => ['required', 'string', 'min:3', 'max:200'], 'who' => ['nullable', 'uuid'], 'until' => ['nullable', 'date_format:Y-m-d']], ['why.*' => 'Write why it waits, without an illness.', 'who.*' => 'Choose a person.', 'until.*' => 'Choose a day.']);
        $desk->wait($this->named($request, 'billstay'), $this->plain($said['why']), $said['who'] ?? null, $said['until'] ?? null, $this->centre($request), $this->me($request));

        return $this->board('Written down', isset($said['until']) ? 'It comes back on top on that day.' : 'Everybody who works with bills reads it here.');
    }

    public function look(Request $request, MoneyDayDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['fine' => ['required', 'boolean'], 'words' => ['nullable', 'required_if:fine,false', 'string', 'min:3', 'max:300']], ['words.*' => 'Write what is wrong.']);
        $stay = $desk->look($this->named($request, 'staydraft'), $fine = (bool) $said['fine'], $this->plain($said['words'] ?? '') ?: null, $this->me($request));

        return to_route('centre.staybill', $stay)->with('message', $fine ? $this->done('You have looked at it', 'Now the bill can be closed.') : $this->done('Written down', 'Tell the person who wrote it. A new draft needs a new look.'));
    }

    public function read(Request $request, MoneyDayDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['way' => ['required', Rule::in(['card', 'bank'])], 'amount' => ['required', 'string', 'max:20']], ['amount.*' => 'Type it like 2450 or 2450,50.']);
        $typed = trim($said['amount']);
        $minus = str_starts_with($typed, '-');

        try {
            $cents = ($minus ? -1 : 1) * Money::parse($minus ? substr($typed, 1) : $typed);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['amount' => 'Type it like 2450 or 2450,50.']);
        }

        $desk->read($this->date($request), $said['way'], $cents, $this->centre($request), $this->me($request));

        return back();
    }

    public function close(Request $request, MoneyDayDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['print' => ['required', 'string', 'size:64'], 'why' => ['nullable', 'string', 'min:3', 'max:300']], ['why.*' => 'Write why it is different, 3 to 300 letters.']);
        $closed = $desk->close($this->date($request), $said['print'], $this->plain($said['why'] ?? '') ?: null, $this->centre($request), $this->me($request));

        return back()->with('message', $closed ? $this->done('This day is closed', 'If something is written for this day later, the page says it.') : $this->done('Written down', 'Now a second person looks at it.'));
    }

    private function date(Request $request): string
    {
        $day = $this->named($request, 'moneydate');
        [$y, $m, $d] = array_map(intval(...), explode('-', $day));
        abort_unless(checkdate($m, $d, $y), 404);

        return $day;
    }

    private function board(string $title, string $text): RedirectResponse
    {
        return to_route('centre.moneyday')->with('message', $this->done($title, $text));
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function open(Request $request, Ability $ability = Ability::CheckBills): void
    {
        $this->allow($request, $ability);
        abort_unless(app(MoneyDayDesk::class)->on($this->centre($request)), 404);
    }
}
