<?php

declare(strict_types=1);

namespace App\Employers;

use App\Activity\ActivityLog;
use App\Bills\BillSettings;
use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Messages\PrivateWords;
use App\Patients\Patient;
use App\Refusal;
use App\Scripts\Prescriber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Papers about work. A doctor decides and signs, the worker reads first, and only after a yes the employer sees it. */
final readonly class FitDesk
{
    public function __construct(private EmployerRules $rules, private EmployerDesk $desk, private ActivityLog $log, private Messenger $messenger, private Looks $looks, private PrivateWords $private) {}

    /** @param  array{key: string, kind: string, limits: string, until: ?string, replaces: ?string}  $said */
    public function sign(string $workerId, array $said, Centre $centre, StaffMember $me): FitPaper
    {
        $paper = DB::transaction(function () use ($workerId, $said, $centre, $me): FitPaper {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["fit-papers:{$centre->id}"]);

            if (($first = FitPaper::query()->where('key', $said['key'])->first()) !== null) {
                return $first;
            }

            $worker = EmployerWorker::query()->findOrFail($workerId);
            $employer = $this->desk->current($worker->employer_id, $centre);
            $worker->patient_id === null && throw new Refusal('First connect this person with a file, at the desk.');
            $patient = Patient::query()->findOrFail($worker->patient_id);
            $doctor = Prescriber::of($me->id) ?? throw new Refusal('First type your registration number, under Prescriptions. It has to stand on the paper.');
            $today = $this->desk->today($centre);
            ($this->rules->tellsIllness($said['limits']) || $this->private->in($said['limits']) !== null) && throw new Refusal('These words tell something about the illness. Write only what this person must not do at work.');
            $said['kind'] === 'fit' || $said['until'] !== null || throw new Refusal('Until which day does it count? Then you look again.');
            $said['until'] !== null && ($said['until'] < $today || $said['until'] > Carbon::parse($today)->addMonthsNoOverflow($this->rules->number('paperMonths'))->toDateString()) && throw new Refusal('Choose a day in the next 3 years.');
            $newest = FitPaper::query()->where('worker_id', $worker->id)->latest('number')->first();
            // Two doctors at the same time: the second one has to read the first paper.
            $newest?->id === $said['replaces'] || throw new Refusal('There is a newer paper about this person. Read it first.');
            $seat = EmployerSeat::query()->where(['worker_id' => $worker->id, 'state' => 'came'])->latest('marked_at')->first();
            $paper = FitPaper::create([
                'number' => (int) FitPaper::query()->max('number') + 1, 'key' => $said['key'], 'employer_id' => $employer->id, 'worker_id' => $worker->id, 'patient_id' => $patient->id,
                'seat_id' => $seat !== null && ! FitPaper::query()->where('seat_id', $seat->id)->exists() ? $seat->id : $newest?->seat_id,
                'kind' => $said['kind'], 'limits' => $said['kind'] === 'limits' ? $said['limits'] : null, 'until' => $said['until'], 'doctor_id' => $me->id, 'replaces_id' => $newest?->id,
                'details' => ['worker' => $patient->name(), 'job' => $worker->job, 'employer' => $employer->name, 'doctor' => $me->name, 'registration' => $doctor->details['registration'], 'centre' => $this->looks->of($centre)->name(), 'address' => BillSettings::current()->address],
            ]);
            $this->log->centre($me, 'fit.signed', ['number' => (string) $paper->number, 'person' => $patient->name()], patientId: $patient->id);

            return $paper;
        });

        // No phone, or no messages: the desk gives the paper into the hand.
        if ($paper->wasRecentlyCreated) {
            try {
                $this->messenger->toPatient('fit_paper', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('me.work')], Patient::query()->findOrFail($paper->patient_id));
            } catch (Refusal) {
            }
        }

        return $paper;
    }

    /** The worker says yes. Only for this one paper, and only for this employer. */
    public function yes(string $paperId, string $way, Centre $centre, ?StaffMember $me, ?CareLink $link = null): FitPaper
    {
        return DB::transaction(function () use ($paperId, $way, $centre, $me, $link): FitPaper {
            $paper = FitPaper::query()->when($link !== null, fn ($q) => $q->where('patient_id', $link?->patient_id))->findOrFail($paperId);
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["fit-yes:{$paper->id}"]);
            $this->desk->current($paper->employer_id, $centre);
            FitPaper::query()->where('replaces_id', $paper->id)->exists() && throw new Refusal('There is a newer paper. Read that one.');

            if (! FitYes::query()->where('paper_id', $paper->id)->whereNull('ended_at')->exists()) {
                FitYes::create(['paper_id' => $paper->id, 'way' => $way, 'link_id' => $link?->id, 'made_by' => $me?->id]);
                $me === null || $this->log->centre($me, 'fit.yes', ['number' => (string) $paper->number, 'person' => $paper->details['worker']], patientId: $paper->patient_id);
            }

            return $paper;
        });
    }

    public function stop(string $paperId, ?StaffMember $me, ?CareLink $link = null): FitPaper
    {
        $paper = FitPaper::query()->when($link !== null, fn ($q) => $q->where('patient_id', $link?->patient_id))->findOrFail($paperId);
        $ended = FitYes::query()->where('paper_id', $paper->id)->whereNull('ended_at')->update(['ended_at' => now(), 'ended_by' => $me === null ? 'patient' : 'centre']) > 0;
        $ended && $me !== null && $this->log->centre($me, 'fit.stop', ['number' => (string) $paper->number, 'person' => $paper->details['worker']], patientId: $paper->patient_id);

        return $paper;
    }

    /**
     * What the employer may see now: a yes that counts, and nothing newer.
     *
     * @return Builder<FitPaper>
     */
    public function shown(string $employerId): Builder
    {
        return FitPaper::query()->where('employer_id', $employerId)->whereIn('id', FitYes::query()->whereNull('ended_at')->select('paper_id'))
            ->whereNotIn('id', FitPaper::query()->whereNotNull('replaces_id')->select('replaces_id'));
    }

    /**
     * The worker sees each day on which somebody at the employer saw the paper.
     *
     * @param  list<string>  $papers
     */
    public function looked(array $papers, EmployerPerson $person, Centre $centre): void
    {
        $day = $this->desk->today($centre);
        $known = FitLook::query()->where(['person_id' => $person->id, 'day' => $day])->whereIn('paper_id', $papers)->pluck('paper_id')->all();

        foreach (array_diff($papers, $known) as $id) {
            FitLook::query()->createOrFirst(['paper_id' => $id, 'person_id' => $person->id, 'day' => $day], ['person' => $person->name]);
        }
    }
}
