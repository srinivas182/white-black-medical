<?php

declare(strict_types=1);

namespace App\Teaching;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Refusal;
use Illuminate\Support\Facades\DB;

/** Ask, say yes or no, hand over, stop. HQ learns a name only from the own yes of that person. */
final readonly class ChampionDesk
{
    public function __construct(private ActivityLog $log) {}

    /** The manager asks somebody, or the champion asks who goes on. */
    public function ask(StaffMember $of, StaffMember $by): void
    {
        $this->alone($by, function () use ($of, $by): void {
            $now = $this->now();
            $by->may(Ability::ManageTeam) || $now?->staff_member_id === $by->id || throw new Refusal('Only a manager or the champion can ask somebody.');
            $of->status === 'active' || throw new Refusal('This person does not work here now.');
            $now?->staff_member_id === $of->id && throw new Refusal("{$of->name} is the champion already.");
            $asked = $this->asked();

            // Tapped twice.
            if ($asked?->staff_member_id === $of->id) {
                return;
            }

            $asked?->update(['state' => 'over']);
            Champion::create(['staff_member_id' => $of->id, 'asked_by' => $by->id]);
            $this->log->centre($by, 'teach.asked', ['person' => $of->name]);
        });
    }

    public function answer(bool $yes, StaffMember $me): void
    {
        $this->alone($me, function () use ($yes, $me): void {
            $asked = $this->asked();
            $asked !== null && $asked->staff_member_id === $me->id || throw new Refusal('Nobody asks you now. Load the page again.');

            if (! $yes) {
                $asked->update(['state' => 'no']);

                return;
            }

            // Only now the one before is free.
            $this->now()?->update(['state' => 'over']);
            $asked->update(['state' => 'yes', 'since' => now()]);
            DB::table('champion_names')->upsert([['for_centre_id' => $me->centre_id, 'name' => $me->name, 'since' => now()]], ['for_centre_id'], ['name', 'since']);
            $this->log->centre($me, 'teach.champion');
        });
    }

    /** The champion stops, or a manager ends it. */
    public function stop(StaffMember $by): void
    {
        $this->alone($by, function () use ($by): void {
            $now = $this->now() ?? throw new Refusal('This centre has no champion now.');
            $now->staff_member_id === $by->id || $by->may(Ability::ManageTeam) || throw new Refusal('Only a manager or the champion can end it.');
            $this->end($now);
            $this->log->centre($by, 'teach.ended');
        });
    }

    /** Somebody has no access any more. Then HQ must not see the name either. */
    public function left(StaffMember $who): void
    {
        foreach (Champion::query()->where('staff_member_id', $who->id)->whereIn('state', ['asked', 'yes'])->get() as $line) {
            $this->end($line);
        }
    }

    public function now(): ?Champion
    {
        return Champion::query()->firstWhere('state', 'yes');
    }

    public function asked(): ?Champion
    {
        return Champion::query()->firstWhere('state', 'asked');
    }

    private function end(Champion $line): void
    {
        $line->state === 'yes' && DB::table('champion_names')->where('for_centre_id', $line->centre_id)->delete();
        $line->update(['state' => 'over']);
    }

    private function alone(StaffMember $me, callable $work): void
    {
        DB::transaction(function () use ($me, $work): void {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["champion:{$me->centre_id}"]);
            $work();
        });
    }
}
