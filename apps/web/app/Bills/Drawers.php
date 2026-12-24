<?php

declare(strict_types=1);

namespace App\Bills;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Prices\Money;
use App\Refusal;
use App\Tenancy\CentreContext;
use Illuminate\Support\Facades\DB;

/** Each person has an own drawer, counts it at the end of the shift, and somebody else says yes to a difference. */
final readonly class Drawers
{
    private const int MOST_SMALL = 3;

    private const int SMALL_DAYS = 30;

    public function __construct(private ActivityLog $log, private CentreContext $context) {}

    public function start(int $float, Country $country, StaffMember $by): Drawer
    {
        $this->oneAtATime();

        if ($this->openOf($by) !== null) {
            throw new Refusal('Your drawer is open already.');
        }

        $drawer = Drawer::create(['staff_member_id' => $by->id, 'float_cents' => $float, 'opened_at' => now()]);
        $this->log->centre($by, 'drawer.started', ['amount' => Money::text($float, $country->sign)]);

        return $drawer;
    }

    /** Cash always lies in a drawer. Nobody has to stop for it: the first cash opens an empty one. */
    public function forMoney(PayWay $way, StaffMember $by): ?string
    {
        $open = $this->openOf($by);

        if ($open === null && $way === PayWay::Cash) {
            $open = Drawer::create(['staff_member_id' => $by->id, 'float_cents' => 0, 'by_itself' => true, 'opened_at' => now()]);
        }

        return $open?->id;
    }

    /** Back out of the drawer it went into. Is that one finished, then out of the drawer of who gives it back. */
    public function forUndoing(Payment $payment, StaffMember $by): ?string
    {
        $first = $payment->drawer_id === null ? null : Drawer::query()->findOrFail($payment->drawer_id);

        return $first !== null && $first->state !== 'agreed' ? $first->id : $this->forMoney($payment->way, $by);
    }

    /** @param  int  $cents  Below zero: taken out */
    public function move(Drawer $drawer, int $cents, string $reason, string $key, Country $country, StaffMember $by): void
    {
        $this->oneAtATime();
        $drawer->refresh();

        if (DrawerMove::query()->where('key', $key)->exists()) {
            return;
        }

        if ($drawer->state !== 'open' || $drawer->staff_member_id !== $by->id) {
            throw new Refusal('This is only possible in your own drawer, before it is counted.');
        }

        if ($cents === 0) {
            throw new Refusal('Type an amount.');
        }

        // No check against what should be there: the answer would tell the person the amount before the count.
        DrawerMove::create(['drawer_id' => $drawer->id, 'amount_cents' => $cents, 'reason' => $reason, 'key' => $key, 'moved_by' => $by->id]);
        $this->log->centre($by, $cents < 0 ? 'drawer.out' : 'drawer.in', ['amount' => Money::text(abs($cents), $country->sign), 'why' => $reason]);
    }

    /** @param  array<int, int>  $pieces  How many of each note and coin, by cents */
    public function count(Drawer $drawer, array $pieces, string $key, Country $country, StaffMember $by): Drawer
    {
        $this->oneAtATime();
        $drawer->refresh();

        if (DrawerCount::query()->where('key', $key)->exists()) {
            return $drawer;
        }

        if (! in_array($drawer->state, ['open', 'counted'], true)) {
            throw new Refusal('This drawer is counted already.');
        }

        $total = array_sum(array_map(fn (int $cents, int $n): int => $cents * $n, array_keys($pieces), $pieces));
        $expected = $drawer->expected();
        $right = $total === $expected;
        DrawerCount::create(['drawer_id' => $drawer->id, 'pieces' => array_filter($pieces), 'total_cents' => $total, 'expected_cents' => $expected, 'key' => $key, 'counted_by' => $by->id]);
        $drawer->update([
            'state' => $right ? 'agreed' : 'counted', 'counted_cents' => $total, 'closed_day' => $drawer->closed_day ?? $country->today()->toDateString(), 'reason' => null,
            ...($right ? ['expected_cents' => $expected, 'decided_at' => now()] : []),
        ]);
        $this->log->centre($by, $right ? 'drawer.right' : 'drawer.differs', ['person' => $this->owner($drawer), 'amount' => Money::text($total, $country->sign), 'difference' => $this->words($total - $expected, $country)]);

        return $drawer;
    }

    public function explain(Drawer $drawer, string $reason, Country $country, StaffMember $by): void
    {
        $this->oneAtATime();
        $drawer->refresh();

        if ($drawer->state !== 'counted') {
            throw new Refusal('Count the drawer first.');
        }

        if ($this->isSmall($drawer, $country, $by)) {
            $drawer->update(['state' => 'agreed', 'reason' => $reason, 'note' => null, 'expected_cents' => $drawer->expected(), 'decided_at' => now()]);
            $this->log->centre($by, 'drawer.small', ['person' => $this->owner($drawer), 'difference' => $this->words($drawer->difference() ?? 0, $country), 'why' => $reason]);

            return;
        }

        $drawer->update(['state' => 'waiting', 'reason' => $reason, 'note' => null]);
        $this->log->centre($by, 'drawer.explained', ['person' => $this->owner($drawer), 'difference' => $this->words($drawer->difference() ?? 0, $country), 'why' => $reason]);
    }

    /**
     * May this person finish with a reason alone? Only the own drawer, within the limit of the owner, and not again and again:
     * R20 every day would be a pattern that somebody should see.
     */
    public function isSmall(Drawer $drawer, Country $country, StaffMember $by): bool
    {
        $limit = BillSettings::current()->small_difference_cents;

        return $limit > 0 && $drawer->staff_member_id === $by->id && abs($drawer->difference() ?? 0) <= $limit && $drawer->note === null
            && Drawer::query()->where(['staff_member_id' => $by->id, 'state' => 'agreed'])->whereNull('decided_by')->whereColumn('counted_cents', '<>', 'expected_cents')->where('closed_day', '>', $country->today()->subDays(self::SMALL_DAYS)->toDateString())->count() < self::MOST_SMALL;
    }

    public function answer(Drawer $drawer, bool $yes, ?string $note, Country $country, StaffMember $by): void
    {
        $this->oneAtATime();
        $drawer->refresh();

        if ($drawer->state !== 'waiting') {
            throw new Refusal('Somebody else has answered already.');
        }

        if (! $this->mayAnswer($drawer, $by)) {
            throw new Refusal('Somebody else has to say yes to your own drawer.');
        }

        if (! $yes && $note === null) {
            throw new Refusal('Say why it must be counted again.');
        }

        $drawer->update($yes ? ['state' => 'agreed', 'expected_cents' => $drawer->expected(), 'decided_by' => $by->id, 'decided_at' => now()] : ['state' => 'counted', 'note' => $note]);
        $this->log->centre($by, $yes ? 'drawer.agreed' : 'drawer.again', ['person' => $this->owner($drawer), 'difference' => $this->words($drawer->difference() ?? 0, $country), ...($note === null ? [] : ['why' => $note])]);
    }

    /** Not to the own drawer, nor to an own count. Only when nobody else could do it, as in a practice of one doctor. */
    public function mayAnswer(Drawer $drawer, StaffMember $by): bool
    {
        if (! $by->may(Ability::AgreeToDrawers)) {
            return false;
        }

        $involved = $drawer->staff_member_id === $by->id || $drawer->counts->last()?->counted_by === $by->id;

        return ! $involved || ! StaffMember::query()->where('status', 'active')->whereKeyNot($by->id)->get()->contains(fn (StaffMember $m): bool => $m->may(Ability::AgreeToDrawers));
    }

    public function openOf(StaffMember $person): ?Drawer
    {
        return Drawer::query()->where(['staff_member_id' => $person->id, 'state' => 'open'])->first();
    }

    /** Payments, counts and moves of a centre follow each other, so no money slips in between. */
    public function oneAtATime(): void
    {
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['payments:'.$this->context->requireCentreId()]);
    }

    private function owner(Drawer $drawer): string
    {
        return StaffMember::query()->findOrFail($drawer->staff_member_id)->name;
    }

    private function words(int $cents, Country $country): string
    {
        return $cents === 0 ? 'right' : Money::text(abs($cents), $country->sign).($cents < 0 ? ' too little' : ' too much');
    }
}
