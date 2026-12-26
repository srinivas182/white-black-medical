<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Finance\DoctorStatement;
use App\Finance\FinanceRules;
use App\Finance\Months;
use App\Finance\ShareDesk;
use App\Finance\ShareTerm;
use App\Look\Looks;
use App\Prices\Money;
use App\Prices\Service;
use App\Updates\Updates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** The shares of doctors. The owner agrees them, finance works them out, and a doctor sees only the own ones. */
final class SharesController extends CentreController
{
    use OpensFinance;

    public function index(Request $request, ShareDesk $desk): Response
    {
        $this->open($request, Ability::SeeShares);

        return Inertia::render('centre/FinanceDoctors', [...$this->frame($request), 'page' => $desk->page($this->month($request, true), $this->centre($request)), 'maySet' => $this->me($request)->may(Ability::SetShares), 'today' => $this->country($request)->today()->toDateString()]);
    }

    public function agree(Request $request, ShareDesk $desk, FinanceRules $rules): RedirectResponse
    {
        $this->open($request, Ability::SetShares);
        $today = $this->country($request)->today();
        $said = $request->validate([
            'from' => ['required', 'date_format:Y-m-d', 'after:'.$today->copy()->subYear()->toDateString(), 'before:'.$today->copy()->addYear()->toDateString()], 'basis' => ['required', Rule::in(array_keys($rules->basis))], 'way' => ['required', Rule::in(['none', 'to', 'by'])], 'words' => ['nullable', 'string', 'max:200'],
            'services' => ['present', 'array', 'max:60'], 'services.*.id' => ['required', 'uuid', 'distinct', Rule::in(Service::query()->pluck('id')->all())], 'services.*.kind' => ['required', Rule::in(['percent', 'cents'])], 'services.*.value' => ['required', 'string', 'max:20'],
        ], ['from.*' => 'Choose the day from which this counts.', 'services.*.id.*' => 'Choose each service only once.', 'services.*.value.*' => 'Type a percent or an amount.', 'words.*' => 'Use at most 200 letters.']);
        $errors = [];
        $points = $this->points($request->string('percent')->toString()) ?? 0;
        $this->points($request->string('percent')->toString()) !== null || $errors['percent'] = 'Type a percent from 0 to 100, like 60 or 62,5.';
        $fixed = $said['way'] === 'none' ? 0 : $this->cents($request, 'fixed', $errors);
        $own = [];

        foreach (array_values($said['services']) as $i => $s) {
            if ($s['kind'] === 'percent') {
                $p = $this->points($s['value']);
                $p === null ? $errors["services.{$i}.value"] = 'Type a percent from 0 to 100.' : $own[$s['id']] = ['points' => $p];
            } else {
                try {
                    $own[$s['id']] = ['cents' => Money::parse($s['value'])];
                } catch (InvalidArgumentException $e) {
                    $errors["services.{$i}.value"] = $e->getMessage();
                }
            }
        }

        if ($errors !== []) {
            return back()->withErrors($errors);
        }

        $doctor = $this->doctor($request);
        $desk->agree($doctor, $said['from'], ['basis' => $said['basis'], 'points' => $points, 'fixed' => $said['way'] === 'by' ? -$fixed : $fixed, 'services' => $own, 'words' => str($said['words'] ?? '')->squish()->toString()], $this->me($request));

        return back()->with('message', $this->done('Written down', "It counts for bills of {$doctor->name} from that day on. Older bills keep the old share."));
    }

    public function extra(Request $request, ShareDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SeeShares);
        $said = $request->validate(['key' => ['required', 'uuid'], 'off' => ['required', 'boolean'], 'words' => ['required', 'string', 'max:120']], ['words.*' => 'Write what it is for. The doctor reads it.']);
        $errors = [];
        $cents = $this->cents($request, 'amount', $errors);

        if ($errors !== []) {
            return back()->withErrors($errors);
        }

        $desk->extra($this->doctor($request), $this->month($request, true), $said['off'] ? -$cents : $cents, str($said['words'])->squish()->toString(), $said['key'], $this->me($request));

        return back()->with('message', $this->done('Added', 'It stands on the next statement that you send for this month.'));
    }

    public function extraBack(Request $request, ShareDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SeeShares);
        $desk->extraBack($this->named($request, 'extra'), $this->me($request));

        return back()->with('message', $this->done('Taken back', 'Send the statement again when it was sent already.'));
    }

    public function send(Request $request, ShareDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SeeShares);
        $doctor = $this->doctor($request);
        $desk->send($doctor, $this->month($request, true), $this->centre($request), $this->me($request));

        return back()->with('message', $this->done("The statement is there for {$doctor->name}", 'It waits in the menu under "My share". Now the doctor says yes, or asks.'));
    }

    public function paid(Request $request, ShareDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SeeShares);
        $today = $this->country($request)->today()->toDateString();
        $said = $request->validate(['paid' => ['required', 'boolean'], 'day' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.$today]]);
        $desk->paid($this->named($request, 'statement'), $said['paid'] ? ($said['day'] ?? $today) : null, $this->me($request));

        return back()->with('message', $said['paid'] ? $this->done('Marked as paid', 'We only write it down. The money moves at your bank.') : $this->done('Open again', 'It is not marked as paid any more.'));
    }

    public function mine(Request $request, ShareDesk $desk): Response
    {
        $this->mayMine($request);

        return Inertia::render('centre/MyShare', [...$this->frame($request), 'share' => $desk->mine($this->me($request), $this->country($request))]);
    }

    /** For the doctor of it, and for who may see shares. */
    public function statement(Request $request, ShareDesk $desk, Looks $looks, ActivityLog $log): Response
    {
        $me = $this->me($request);
        $statement = DoctorStatement::query()->findOrFail($this->named($request, 'statement'));
        $mine = $statement->staff_member_id === $me->id;
        $mine ? $this->mayMine($request) : $this->open($request, Ability::SeeShares);
        $mine || $log->centre($me, 'share.seen', ['person' => StaffMember::query()->findOrFail($statement->staff_member_id)->name, 'month' => Months::title($statement->month)]);

        return Inertia::render('centre/Statement', [...$this->frame($request), 'statement' => $desk->statement($statement, $this->country($request)), 'mine' => $mine, 'paperLook' => $looks->of($this->centre($request))->front()]);
    }

    public function answer(Request $request, ShareDesk $desk): RedirectResponse
    {
        $this->mayMine($request);
        $said = $request->validate(['yes' => ['required', 'boolean'], 'words' => ['nullable', 'string', 'max:300']], ['words.*' => 'Use at most 300 letters.']);
        $desk->answer($this->named($request, 'statement'), (bool) $said['yes'], str($said['words'] ?? '')->squish()->toString(), $this->me($request));

        return back()->with('message', $said['yes'] ? $this->done('You said yes', 'The centre pays you from its own bank.') : $this->done('Your question is there', 'Finance answers, and sends a new statement when something changes.'));
    }

    private function mayMine(Request $request): void
    {
        app(Updates::class)->has(Months::UPDATE, $this->centre($request)) || abort(404);
        ShareTerm::query()->where('staff_member_id', $this->me($request)->id)->exists() || abort(404);
    }

    private function doctor(Request $request): StaffMember
    {
        return StaffMember::query()->findOrFail($this->named($request, 'person'));
    }

    /** "62,5" gives 6250. Null: not a percent. */
    private function points(string $typed): ?int
    {
        if (preg_match('/^\s*(\d{1,3})(?:[.,](\d{1,2}))?\s*%?\s*$/', $typed, $f) !== 1) {
            return null;
        }

        $points = (int) $f[1] * 100 + (int) str_pad($f[2] ?? '', 2, '0');

        return $points <= 10_000 ? $points : null;
    }
}
