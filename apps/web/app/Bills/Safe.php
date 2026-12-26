<?php

declare(strict_types=1);

namespace App\Bills;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Prices\Money;
use App\Refusal;

/** The safe of the centre: finished drawers bring cash in, deposits take it to the bank. */
final readonly class Safe
{
    public function __construct(private ActivityLog $log, private Drawers $drawers) {}

    /**
     * What should lie in the safe now. The cash for change stays in the drawers.
     * A drawer with less than its cash for change is filled up again out of the safe, so it counts below zero.
     */
    public function balance(): int
    {
        return (int) Drawer::query()->whereIn('state', ['waiting', 'agreed'])->toBase()->selectRaw('coalesce(sum(counted_cents - float_cents), 0) as cents')->value('cents')
            + (int) SafeMove::query()->sum('amount_cents');
    }

    public function deposit(int $cents, string $slip, string $key, Country $country, StaffMember $by): void
    {
        $this->move('bank', -$cents, $slip, $key, $country, $by, 'safe.bank');
    }

    /** @param  int  $cents  Below zero: taken out */
    public function other(int $cents, string $reason, string $key, Country $country, StaffMember $by): void
    {
        $this->move($cents < 0 ? 'out' : 'in', $cents, $reason, $key, $country, $by, $cents < 0 ? 'safe.out' : 'safe.in');
    }

    /** From now on the counted amount is what should be there. The difference stays in the history. */
    public function count(int $counted, string $reason, string $key, Country $country, StaffMember $by): int
    {
        $this->drawers->oneAtATime();

        if (($known = SafeMove::query()->where('key', $key)->first()) !== null) {
            return $known->amount_cents;
        }

        $difference = $counted - $this->balance();

        if ($difference !== 0 && $reason === '') {
            throw new Refusal(Money::text(abs($difference), $country->sign).($difference < 0 ? ' too little' : ' too much').'. Count again, or type the reason and save it.');
        }

        SafeMove::create(['kind' => 'count', 'amount_cents' => $difference, 'note' => $reason === '' ? null : $reason, 'day' => $country->today()->toDateString(), 'key' => $key, 'moved_by' => $by->id]);
        $this->log->centre($by, $difference === 0 ? 'safe.right' : 'safe.differs', ['amount' => Money::text($counted, $country->sign), 'difference' => Money::text(abs($difference), $country->sign).($difference < 0 ? ' too little' : ' too much'), 'why' => $reason]);

        return $difference;
    }

    /** Writes the opposite. The first line stays. */
    public function undo(SafeMove $move, Country $country, StaffMember $by): void
    {
        $this->drawers->oneAtATime();

        if (! in_array($move->kind, ['bank', 'out', 'in'], true) || SafeMove::query()->where('undoes_id', $move->id)->exists() || $move->check()->exists()) {
            throw new Refusal('This cannot be undone any more.');
        }

        if ($move->amount_cents > 0 && $move->amount_cents > $this->balance()) {
            throw new Refusal('This cash has left the safe already.');
        }

        SafeMove::create(['kind' => 'undo', 'amount_cents' => -$move->amount_cents, 'undoes_id' => $move->id, 'day' => $country->today()->toDateString(), 'key' => (string) str()->uuid(), 'moved_by' => $by->id]);
        $this->log->centre($by, 'safe.undone', ['amount' => Money::text(abs($move->amount_cents), $country->sign), 'day' => $move->day]);
    }

    /** Somebody else than the person who went to the bank looks at the statement. */
    public function seenAtBank(SafeMove $move, Country $country, StaffMember $by): void
    {
        $this->drawers->oneAtATime();

        if ($move->kind !== 'bank' || SafeMove::query()->where('undoes_id', $move->id)->exists()) {
            throw new Refusal('This is not a deposit any more.');
        }

        if (! $this->mayCheck($move, $by)) {
            throw new Refusal('Somebody else has to look for your own deposit on the bank statement.');
        }

        BankCheck::query()->firstOrCreate(['safe_move_id' => $move->id], ['checked_by' => $by->id]);
        $this->log->centre($by, 'safe.seen', ['amount' => Money::text(abs($move->amount_cents), $country->sign), 'day' => $move->day]);
    }

    public function mayCheck(SafeMove $move, StaffMember $by): bool
    {
        return $by->may(Ability::KeepSafe) && ($move->moved_by !== $by->id
            || ! StaffMember::query()->where('status', 'active')->whereKeyNot($by->id)->get()->contains(fn (StaffMember $m): bool => $m->may(Ability::KeepSafe)));
    }

    private function move(string $kind, int $cents, string $note, string $key, Country $country, StaffMember $by, string $action): void
    {
        $this->drawers->oneAtATime();

        if (SafeMove::query()->where('key', $key)->exists()) {
            return;
        }

        if ($cents === 0) {
            throw new Refusal('Type an amount.');
        }

        if ($cents < 0 && -$cents > ($there = $this->balance())) {
            throw new Refusal('There should be only '.Money::text(max(0, $there), $country->sign).' in the safe. Is there more? Count the safe first.');
        }

        SafeMove::create(['kind' => $kind, 'amount_cents' => $cents, 'note' => $note, 'day' => $country->today()->toDateString(), 'key' => $key, 'moved_by' => $by->id]);
        $this->log->centre($by, $action, ['amount' => Money::text(abs($cents), $country->sign), 'why' => $note]);
    }
}
