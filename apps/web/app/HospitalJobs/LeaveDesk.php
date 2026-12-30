<?php

declare(strict_types=1);

namespace App\HospitalJobs;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Refusal;
use App\Wards\WardBook;
use Illuminate\Support\Carbon;

/** What holds somebody back, and how this person comes home. It only shows. Who may go is said by whoever treats. */
final readonly class LeaveDesk
{
    public function __construct(private WardBook $book, private JobDesk $jobs, private JobLimits $limits, private ActivityLog $log) {}

    public function reason(?string $id, string $name, string $who, bool $active, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $name, $who, $active, $me): void {
            $this->jobs->free(LeaveReason::class, $id, $name, 'mostReasons');
            $of = ['name' => $name, 'who' => $who, 'active' => $active, 'made_by' => $me->id];
            $id === null ? LeaveReason::create($of) : LeaveReason::query()->findOrFail($id)->update($of);
            $this->log->centre($me, 'leave.reason', ['what' => $name]);
        });
    }

    public function hold(string $stay, string $reason, string $words, string $key, Centre $centre, StaffMember $me): void
    {
        $this->book->alone(function () use ($stay, $reason, $words, $key, $centre, $me): void {
            if (LeaveHold::query()->where('key', $key)->exists()) {
                return;
            }

            $of = $this->jobs->here($stay, $centre, $me);
            $why = LeaveReason::query()->where('active', true)->findOrFail($reason);
            $open = LeaveHold::query()->where('stay_id', $of->id)->whereNull('ended_at')->get();
            $open->contains(fn (LeaveHold $h): bool => $h->reason_id === $why->id) && throw new Refusal('This stands there already.');
            $open->count() < $this->limits->number('mostHolds') || throw new Refusal('That is enough for one person. End something first.');
            LeaveHold::create(['stay_id' => $of->id, 'reason_id' => $why->id, 'words' => $words ?: null, 'key' => $key, 'made_by' => $me->id]);
            $this->log->centre($me, 'leave.held', ['what' => $why->name], patientId: $of->patient_id);
        });
    }

    public function solved(string $id, Centre $centre, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $centre, $me): void {
            $hold = LeaveHold::query()->findOrFail($id);
            $stay = $this->jobs->here($hold->stay_id, $centre, $me);

            if ($hold->ended_at === null) {
                $hold->update(['ended_at' => now(), 'ended_by' => $me->id]);
                $this->log->centre($me, 'leave.solved', ['what' => LeaveReason::query()->findOrFail($hold->reason_id)->name], patientId: $stay->patient_id);
            }
        });
    }

    public function ride(string $stay, string $kind, string $words, ?Carbon $at, string $key, Centre $centre, StaffMember $me): void
    {
        $this->book->alone(function () use ($stay, $kind, $words, $at, $key, $centre, $me): void {
            if (LeaveRide::query()->where('key', $key)->exists()) {
                return;
            }

            $of = $this->jobs->here($stay, $centre, $me);
            LeaveRide::create(['stay_id' => $of->id, 'kind' => $kind, 'words' => $words ?: null, 'at' => $at, 'key' => $key, 'made_by' => $me->id]);
            $this->log->centre($me, 'leave.ride', [], patientId: $of->patient_id);
        });
    }
}
