<?php

declare(strict_types=1);

namespace App\Ways;

use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Prices\Service;
use App\Refusal;
use Illuminate\Support\Facades\DB;

/** Builds the ways. The practice manager prepares, the owner says from when it counts. */
final readonly class WayDesk
{
    public function __construct(private WayRules $rules, private ActivityLog $log) {}

    /**
     * Always into a draft. What is in use stays untouched until the owner says yes.
     *
     * @param  list<string>  $services
     * @param  list<array<string, mixed>>  $steps
     */
    public function save(?Way $way, string $name, array $services, array $steps, StaffMember $by): WayVersion
    {
        $steps = $this->rules->clean($steps);
        $services = array_values(Service::query()->whereKey($services)->where('kind', '<>', 'video')->pluck('id')->all());
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["ways:{$by->centre_id}"]);

        if (Way::query()->whereRaw('lower(name) = lower(?)', [$name])->when($way, fn ($q, Way $w) => $q->whereKeyNot($w->id))->exists()) {
            throw new Refusal('You have a way with this name already.');
        }

        if ($way === null && Way::query()->count() >= $this->rules->number('mostWays')) {
            throw new Refusal("There is room for {$this->rules->number('mostWays')} ways. Change one of them.");
        }

        $way ??= new Way;
        $way->fill(['name' => $name])->save();
        $draft = $way->versions()->whereIn('state', ['draft', 'asked'])->first() ?? new WayVersion(['way_id' => $way->id, 'number' => (int) $way->versions()->max('number') + 1]);
        $draft->fill(['state' => 'draft', 'services' => $services, 'steps' => $steps, 'made_by' => $by->id, 'answer' => null])->save();

        return $draft;
    }

    /** The practice manager is ready. */
    public function ask(Way $way, StaffMember $by): void
    {
        $draft = $this->draft($way);
        $draft->update(['state' => 'asked', 'made_by' => $by->id]);
        $this->log->centre($by, 'way.asked', ['way' => $way->name, 'number' => (string) $draft->number]);
    }

    /** From now on, for everybody who arrives. Who is here already goes on as before. */
    public function start(Way $way, StaffMember $by): void
    {
        $this->owner($by);
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["ways:{$by->centre_id}"]);
        $draft = $this->draft($way);
        // The rules may have changed since it was written.
        $draft->steps = $this->rules->clean($draft->steps);
        $others = WayVersion::query()->with('way')->where('state', 'live')->where('way_id', '<>', $way->id)->get();
        $same = $others->first(fn (WayVersion $v): bool => ($v->services === [] && $draft->services === []) || array_intersect($v->services, $draft->services) !== []);

        if ($same !== null) {
            throw new Refusal("\"{$same->way->name}\" is used for the same visits already. Choose other services, or stop that one first.");
        }

        $way->versions()->where('state', 'live')->update(['state' => 'old', 'ended_at' => now()]);
        $draft->fill(['state' => 'live', 'agreed_by' => $by->id, 'began_at' => now(), 'answer' => null])->save();
        $this->log->centre($by, 'way.started', ['way' => $way->name, 'number' => (string) $draft->number]);
    }

    public function refuse(Way $way, string $why, StaffMember $by): void
    {
        $this->owner($by);
        $draft = $this->draft($way);
        $draft->state === 'asked' || throw new Refusal('Nobody has asked you about this one.');
        $draft->update(['state' => 'draft', 'answer' => $why]);
        $this->log->centre($by, 'way.refused', ['way' => $way->name, 'why' => $why]);
    }

    /** An older version comes back as a new draft, so the history stays in one line. */
    public function again(WayVersion $old, StaffMember $by): WayVersion
    {
        if ($old->isOpen()) {
            throw new Refusal('This one is the draft already.');
        }

        return $this->save($old->way, $old->way->name, $old->services, $old->steps, $by);
    }

    /** New visits go without steps again. */
    public function stop(Way $way, StaffMember $by): void
    {
        $this->owner($by);
        $way->versions()->where('state', 'live')->update(['state' => 'old', 'ended_at' => now()]) === 0 && throw new Refusal('It is not in use.');
        $this->log->centre($by, 'way.stopped', ['way' => $way->name]);
    }

    private function draft(Way $way): WayVersion
    {
        return $way->versions()->whereIn('state', ['draft', 'asked'])->lockForUpdate()->first() ?? throw new Refusal('Nothing has changed since the last time.');
    }

    private function owner(StaffMember $by): void
    {
        $by->isOwner() || throw new Refusal('Only the owner can say from when it counts.');
    }
}
