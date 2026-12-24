<?php

declare(strict_types=1);

namespace App\Bills;

use App\Centres\StaffMember;
use App\Country\Country;

final readonly class SafeReport
{
    /** A deposit that nobody has found on the statement after so many days needs a look. */
    private const int LATE_DAYS = 3;

    public function __construct(private Safe $safe) {}

    /** @return array<string, mixed> */
    public function page(StaffMember $me, Country $country): array
    {
        $names = StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [$m->id => $m->name]);
        $moves = SafeMove::query()->with('check')->latest()->latest('id')->limit(60)->get();
        $undone = SafeMove::query()->whereNotNull('undoes_id')->pluck('undoes_id')->all();
        $late = $country->today()->subDays(self::LATE_DAYS)->toDateString();
        $open = SafeMove::query()->where('kind', 'bank')->whereDoesntHave('check')->whereNotIn('id', $undone)->get();
        $month = SafeMove::query()->where('day', '>', $country->today()->subDays(30)->toDateString())->get();
        $last = $moves->firstWhere('kind', 'count');

        return [
            'balance' => $this->safe->balance(),
            'numbers' => [
                'onTheWay' => (int) abs($open->sum('amount_cents')), 'onTheWayCount' => $open->count(), 'late' => $open->where('day', '<=', $late)->count(),
                'banked' => (int) abs($month->where('kind', 'bank')->whereNotIn('id', $undone)->sum('amount_cents')), 'difference' => (int) $month->where('kind', 'count')->sum('amount_cents'), 'counted' => $last?->day,
            ],
            'moves' => $moves->map(fn (SafeMove $m): array => [
                'id' => $m->id, 'kind' => $m->kind, 'amount' => $m->amount_cents, 'note' => $m->note, 'day' => $m->day, 'by' => $names[$m->moved_by] ?? '', 'undone' => in_array($m->id, $undone, true),
                'seenBy' => $m->check === null ? null : $names[$m->check->checked_by] ?? '', 'late' => $m->kind === 'bank' && $m->check === null && $m->day <= $late,
                'mayCheck' => $m->kind === 'bank' && $m->check === null && ! in_array($m->id, $undone, true) && $this->safe->mayCheck($m, $me),
                'mayUndo' => in_array($m->kind, ['bank', 'out', 'in'], true) && $m->check === null && ! in_array($m->id, $undone, true),
            ])->all(),
        ];
    }
}
