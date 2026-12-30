<?php

declare(strict_types=1);

namespace App\HospitalJobs;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\HospitalDay\DayDesk;
use App\HospitalDay\DayPages;
use App\Refusal;
use App\Updates\Updates;
use App\Wards\Stay;
use App\Wards\WardBook;
use App\Wards\WardGate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Somebody asks, somebody takes it, and it is done. Who does it reads the place and what the job needs, never why somebody is ill.
 * The program gives a job to nobody and compares nobody.
 */
final readonly class JobDesk
{
    public const string UPDATE = 'support-jobs';

    public function __construct(private WardBook $book, private Updates $updates, private JobLimits $limits, private WardGate $gate, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->book->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    /** @param  array{name: string, group: string, person: bool, words: string, minutes: ?int, active: bool}  $said */
    public function kind(?string $id, array $said, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $said, $me): void {
            $this->free(JobKind::class, $id, $said['name'], 'mostKinds');
            $id === null ? JobKind::create([...$said, 'made_by' => $me->id]) : JobKind::query()->findOrFail($id)->update([...$said, 'made_by' => $me->id]);
            $this->log->centre($me, 'job.kind', ['what' => $said['name']]);
        });
    }

    /** @param  array{kind: string, stay: ?string, place: string, goal: string, needs: string, first: bool, at: ?Carbon, key: string}  $said */
    public function ask(array $said, Centre $centre, StaffMember $me): void
    {
        $this->book->alone(function () use ($said, $centre, $me): void {
            if (HospitalJob::query()->where('key', $said['key'])->exists()) {
                return;
            }

            $kind = JobKind::query()->where('active', true)->findOrFail($said['kind']);
            $kind->person && $said['stay'] === null && throw new Refusal('Choose the person who has to be taken.');
            $said['stay'] === null && $said['place'] === '' && throw new Refusal('Write where it begins.');
            $kind->group === 'carry' && $said['goal'] === '' && throw new Refusal('Write where it goes.');
            $stay = $said['stay'] === null ? null : $this->here($said['stay'], $centre, $me);
            $this->openJobs()->count() < $this->limits->number('mostOpen') || throw new Refusal('Too many jobs are open. Take old ones off the list first.');
            HospitalJob::create(['kind_id' => $kind->id, 'stay_id' => $stay?->id, 'place' => $said['place'], 'goal' => $said['goal'], 'needs' => $said['needs'] ?: null, 'first' => $said['first'], 'at' => $said['at'], 'key' => $said['key'], 'made_by' => $me->id]);
            $this->log->centre($me, 'job.asked', ['what' => $kind->name], patientId: $stay?->patient_id);
        });
    }

    /** @param  'take'|'begin'|'back'|'done'|'off'  $step */
    public function step(string $id, string $step, ?string $words, string $key, StaffMember $me): HospitalJob
    {
        return $this->book->alone(function () use ($id, $step, $words, $key, $me): HospitalJob {
            $job = HospitalJob::query()->with(['lines', 'kind'])->findOrFail($id);

            if (JobLine::query()->where('key', $key)->exists()) {
                return $job;
            }

            $state = $job->state();
            in_array($state, ['done', 'off'], true) && throw new Refusal('This job is over already. Look at the list again.');
            $mine = $job->by() === $me->id;

            match ($step) {
                'take' => $mine ? throw new Refusal('You have this job already.') : ($state === 'open' || throw new Refusal('Somebody else has just taken it.')),
                // Whoever does the job asked the person, looked at the band, and goes now.
                'begin' => $mine && $state === 'taken' || throw new Refusal('Take the job first.'),
                'back' => $mine || throw new Refusal('Somebody else has this job.'),
                'done' => ($mine && ($state === 'going' || ! $job->kind->person)) || throw new Refusal($mine ? 'First ask for the name, and look at the band.' : 'Somebody else has this job.'),
                'off' => $job->made_by === $me->id || $me->may(Ability::AskJobs) || throw new Refusal('Only the ward can take it off. Give it back, and say why.'),
            };
            // Somebody who left, or has died, is not taken anywhere.
            in_array($step, ['take', 'begin'], true) && $job->stay_id !== null && Stay::query()->findOrFail($job->stay_id)->state !== 'in' && throw new Refusal('This person is not here any more. Tell the ward.');
            JobLine::create(['job_id' => $job->id, 'kind' => $step, 'words' => $words, 'key' => $key, 'made_by' => $me->id]);
            $this->log->centre($me, "job.{$step}", ['what' => $job->kind->name], patientId: $job->stay_id === null ? null : (string) Stay::query()->whereKey($job->stay_id)->value('patient_id'));

            return $job;
        });
    }

    /** @param  array{stay: string, meal: string, brought: bool, why: ?string, asked: bool, key: string}  $said */
    public function tray(array $said, Centre $centre, StaffMember $me): void
    {
        app(DayDesk::class)->on($centre) || abort(404);
        $this->book->alone(function () use ($said, $centre, $me): void {
            if (MealTray::query()->where('key', $said['key'])->exists()) {
                return;
            }

            $day = Country::of($centre->country)->today()->toDateString();
            // The same list that the kitchen reads, as it is at this moment. It may have changed since the tray left.
            $row = array_find(app(DayPages::class)->kitchen($centre, $me, $day, $said['meal'])['rows'], fn (array $r): bool => $r['id'] === $said['stay']) ?? throw new Refusal('This person is not in this bed any more. Load the page again.');

            if ($said['brought']) {
                $row['state'] === 'nothing' && throw new Refusal('Stop. This person must not eat or drink now. Take the tray back, and tell the ward.');
                ($row['state'] === 'dish' && $row['same'] === [] && ! $row['late']) || $said['asked'] || throw new Refusal('Something does not fit here. Ask the ward first, then tick it.');
            }

            MealTray::create(['stay_id' => $said['stay'], 'day' => $day, 'meal_id' => $said['meal'], 'kind' => $said['brought'] ? 'brought' : 'left', 'why' => $said['brought'] ? null : $said['why'], 'asked' => $said['brought'] && $said['asked'], 'key' => $said['key'], 'made_by' => $me->id]);
        });
    }

    /** @return Builder<HospitalJob> */
    public function openJobs(): Builder
    {
        return HospitalJob::query()->whereNotIn('id', JobLine::query()->whereIn('kind', ['done', 'off'])->select('job_id'));
    }

    public function here(string $id, Centre $centre, StaffMember $me): Stay
    {
        $stay = Stay::query()->findOrFail($id);
        abort_unless($this->gate->shut($centre, $me, 'stay', $stay->id) === null, 404);

        return $stay->state === 'in' ? $stay : throw new Refusal('This person has no bed here now.');
    }

    /** @param  class-string<JobKind>|class-string<LeaveReason>  $of */
    public function free(string $of, ?string $id, string $name, string $most): void
    {
        $of::query()->where('active', true)->whereRaw('lower(name) = lower(?)', [$name])->when($id !== null, fn ($q) => $q->where('id', '<>', $id))->exists() && throw new Refusal('This name stands there already.');
        $id !== null || $of::query()->where('active', true)->count() < $this->limits->number($most) || throw new Refusal('The list is long enough. Take something away first.');
    }
}
