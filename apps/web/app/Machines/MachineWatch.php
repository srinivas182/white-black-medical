<?php

declare(strict_types=1);

namespace App\Machines;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Quotes\Quote;
use App\Quotes\QuoteDesk;
use App\Service\Loan;
use App\Service\LoanDesk;
use App\Service\ServiceDesk;
use App\Service\ServiceJob;
use App\Service\WorkNews;
use App\Updates\Updates;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Runs each morning. Each step is told once. */
final readonly class MachineWatch
{
    public function __construct(private MachineRules $rules, private Messenger $messenger, private Looks $looks, private Updates $updates, private ServiceDesk $service, private LoanDesk $loans, private QuoteDesk $quotes) {}

    /** Inside the centre. Many machines on one day make one message, not many. */
    public function centre(Centre $centre): int
    {
        if (! $this->updates->has(MachineBook::UPDATE, $centre)) {
            return 0;
        }

        $today = Country::of($centre->country)->today();
        $first = null;

        foreach (CentreMachine::query()->whereIn('stage', ['use', 'out'])->whereNull('loan_id')->orderBy('id')->lockForUpdate()->get() as $machine) {
            foreach (['service' => $machine->service_on, 'check' => $machine->check_on] as $what => $day) {
                $left = $day === null ? null : (int) Carbon::parse($today->toDateString())->diffInDays(Carbon::parse($day), false);
                $steps = array_filter($this->rules->remind(), fn (int $d): bool => $left !== null && $left <= $d);

                if ($steps === [] || in_array($key = "{$what}:{$day}:".min($steps), $machine->told, true)) {
                    continue;
                }

                $machine->update(['told' => [...$machine->told, $key]]);
                $first = $first === null ? $day : min($first, $day);
            }
        }

        if ($first === null) {
            return 0;
        }

        $people = StaffMember::query()->where('status', 'active')->get()->filter(fn (StaffMember $m): bool => $m->may(Ability::KeepMachines));

        foreach ($people as $person) {
            $this->messenger->toStaff('machine_due', ['centre' => $this->looks->of($centre)->name(), 'day' => Carbon::parse($first)->format('j F Y'), 'link' => route('centre.machines')], $person->phone);
        }

        return $people->count();
    }

    /** What stands between two sides. */
    public function shared(): int
    {
        $sent = 0;
        $tell = function (ServiceJob|Loan|Quote $of, string $key, Closure $work) use (&$sent): void {
            try {
                DB::transaction(function () use ($of, $key, $work, &$sent): void {
                    $of = $of->newQuery()->lockForUpdate()->findOrFail($of->id);

                    if (! in_array($key, $of->told, true)) {
                        $of->update(['told' => [...$of->told, $key]]);
                        $work($of);
                        $sent++;
                    }
                });
            } catch (Throwable $e) {
                report($e);
            }
        };
        ServiceJob::query()->where('stage', 'asked')->where('answer_by', '<', now())->lazyById(200)->each(fn (ServiceJob $j) => $tell($j, 'late', fn (ServiceJob $j) => $this->service->toVendor($j, WorkNews::WorkLate)));

        foreach (Loan::query()->with('job.vendor')->where('stage', 'out')->where('due_on', '<=', now()->addDays(4)->toDateString())->lazyById(200) as $loan) {
            $left = (int) Carbon::parse(Country::of($loan->job->vendor->country)->today()->toDateString())->diffInDays(Carbon::parse($loan->due_on), false);

            match (true) {
                $left < 0 => $tell($loan, "late:{$loan->due_on}", function (Loan $l): void {
                    $this->loans->toCentre($l, WorkNews::LoanLate);
                    $this->loans->toVendor($l, WorkNews::LoanLate);
                }),
                $left <= 3 => $tell($loan, "soon:{$loan->due_on}", fn (Loan $l) => $this->loans->toCentre($l, WorkNews::LoanDue)),
                default => null,
            };
        }

        foreach (Quote::query()->with('vendor')->where('stage', 'sent')->where('valid_until', '<=', now()->addDays(4)->toDateString())->lazyById(200) as $quote) {
            $left = (int) Carbon::parse(Country::of($quote->vendor->country)->today()->toDateString())->diffInDays(Carbon::parse((string) $quote->valid_until), false);

            match (true) {
                $left < 0 => Quote::query()->whereKey($quote->id)->where('stage', 'sent')->update(['stage' => 'ended']),
                $left <= 3 && $quote->sent_at?->lt(now()->subDays(2)) => $tell($quote, "ends:{$quote->version}", fn (Quote $q) => $this->quotes->toCentre($q, WorkNews::QuoteEnds)),
                default => null,
            };
        }

        return $sent;
    }
}
