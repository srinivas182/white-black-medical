<?php

declare(strict_types=1);

namespace App\Finance;

use App\Access\Ability;
use App\Bills\Payment;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Employers\EmployerDesk;
use App\Employers\EmployerReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** The money of the centre in one look, and what waits. */
final readonly class FinanceReport
{
    public function __construct(private Months $months) {}

    /** @return array<string, mixed> */
    public function page(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $sees = $me->may(Ability::SeeShares);
        $now = Months::of($today->toDateString());
        $before = Carbon::parse($now)->subMonthNoOverflow()->toDateString();
        $sheet = $this->months->sheet($now, $country);
        $months = array_map(fn (int $i): string => Carbon::parse($now)->subMonthsNoOverflow(5 - $i)->toDateString(), range(0, 5));
        $received = Payment::query()->toBase()->where('day', '>=', $months[0])->selectRaw("to_char(day, 'YYYY-MM-01') as month, sum(amount_cents) as cents")->groupBy('month')->pluck('cents', 'month');
        $costs = $this->counted()->toBase()->where('day', '>=', $months[0])->selectRaw("to_char(day, 'YYYY-MM-01') as month, sum(cents) as cents")->groupBy('month')->pluck('cents', 'month');
        $open = $this->counted()->toBase()->whereNull('paid_on')->selectRaw('coalesce(sum(cents), 0) as cents, count(*) as n, count(*) filter (where due_on < ?) as late', [$today->toDateString()])->first();

        // Parts of a bill that the bank shows already.
        $parts = -(int) BankMatch::query()->where('kind', 'cost')->whereNull('undone_at')->whereIn('target_id', $this->counted()->whereNull('paid_on')->select('id'))->sum('cents');

        return [
            'employers' => app(EmployerDesk::class)->on($centre) && app(EmployerReport::class)->isUsed() ? app(EmployerReport::class)->finance($now) : null,
            'title' => Months::title($now), 'received' => $sheet['received'], 'costs' => $sheet['costs'], 'shares' => $sees ? $sheet['shares'] : null, 'left' => $sees ? $sheet['left'] : null, 'kinds' => array_slice($sheet['kinds'], 0, 6),
            'toPay' => (int) ($open->cents ?? 0) - $parts, 'toPayCount' => (int) ($open->n ?? 0), 'late' => (int) ($open->late ?? 0), 'asks' => $this->asks(), 'lines' => $this->lines(),
            'doctors' => $sees ? $this->doctors() : null, 'before' => ['month' => $before, 'title' => Months::title($before), 'closed' => $this->months->isClosed($before)], 'lastFile' => BankFile::query()->max('to_on'),
            'months' => ['labels' => array_map(fn (string $m): string => Carbon::parse($m)->format('M'), $months), 'received' => array_map(fn (string $m): int => (int) ($received[$m] ?? 0), $months), 'costs' => array_map(fn (string $m): int => (int) ($costs[$m] ?? 0), $months)],
        ];
    }

    /** For the number in the menu: what only a person can answer. */
    public function waiting(StaffMember $me): int
    {
        return ($me->may(Ability::ApproveCosts) ? $this->asks() : 0) + ($me->may(Ability::SeeShares) ? DoctorStatement::newest()->where('state', 'asked')->count() : 0);
    }

    private function asks(): int
    {
        return CentreCost::query()->whereNull('ended')->whereNull('approved_by')->count();
    }

    private function lines(): int
    {
        return BankLine::query()->whereNotIn('id', BankMatch::query()->whereNull('undone_at')->select('line_id'))->count();
    }

    /** @return array{asked: int, sent: int, toPay: int} */
    private function doctors(): array
    {
        $states = DoctorStatement::newest()->whereNull('paid_on')->toBase()->selectRaw('state, count(*) as n')->groupBy('state')->pluck('n', 'state');

        return ['asked' => (int) ($states['asked'] ?? 0), 'sent' => (int) ($states['sent'] ?? 0), 'toPay' => (int) ($states['agreed'] ?? 0)];
    }

    /** @return Builder<CentreCost> */
    private function counted(): Builder
    {
        return CentreCost::query()->whereNull('ended')->whereNotNull('approved_by');
    }
}
