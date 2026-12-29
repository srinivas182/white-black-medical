<?php

declare(strict_types=1);

namespace App\HospitalDay;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Patient;
use App\Refusal;
use App\Updates\Updates;
use App\Wards\ShiftDesk;
use App\Wards\Stay;
use App\Wards\WardRules;
use App\Wards\WardSetDesk;
use App\Wards\WardTask;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** What a patient may know about the day, what the patient needs, and questions for the round. */
final readonly class DayDesk
{
    public const string UPDATE = 'hospital-day';

    public function __construct(private ShiftDesk $shift, private Updates $updates, private ActivityLog $log, private WardRules $rules) {}

    public function on(Centre $centre): bool
    {
        return $this->shift->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    /** @param  array{words: string, day: string, at: ?string, task: ?string, key: string}  $said */
    public function line(string $stay, array $said, Country $country, StaffMember $me): void
    {
        $this->alone($stay, function (Stay $s) use ($said, $country, $me): void {
            if (DayLine::query()->where('key', $said['key'])->exists()) {
                return;
            }

            $today = $country->today();
            in_array($said['day'], [$today->toDateString(), $today->copy()->addDay()->toDateString()], true) || throw ValidationException::withMessages(['day' => 'Choose today or tomorrow.']);
            WardSetDesk::noDose($said['words']);
            $task = $said['task'] === null ? null : WardTask::query()->where('stay_id', $s->id)->whereNull('done_at')->whereNull('off_at')->find($said['task']) ?? throw new Refusal('This task is finished already. Load the page again.');
            $task === null || DayLine::query()->where('task_id', $task->id)->whereNull('off_at')->doesntExist() || throw new Refusal('The patient sees this already.');
            DayLine::query()->where(['stay_id' => $s->id, 'day' => $said['day']])->whereNull('off_at')->count() < $this->rules->day['mostLines'] || throw new Refusal("At most {$this->rules->day['mostLines']} lines for one day. More is hard to read.");
            DayLine::create(['stay_id' => $s->id, 'patient_id' => $s->patient_id, 'words' => $said['words'], 'day' => $said['day'], 'at' => $said['at'], 'task_id' => $task?->id, 'made_by' => $me->id, 'key' => $said['key']]);
            $this->write($me, 'day.line', $s);
        });
    }

    /** @param  bool  $done  False: it does not happen */
    public function lineEnds(string $stay, string $id, bool $done, StaffMember $me): void
    {
        $this->alone($stay, function (Stay $s) use ($id, $done, $me): void {
            $line = DayLine::query()->where('stay_id', $s->id)->findOrFail($id);
            $line->done_at === null && $line->off_at === null || throw new Refusal('Somebody has changed this already.');
            $line->update($done ? ['done_at' => now(), 'done_by' => $me->id] : ['off_at' => now(), 'off_by' => $me->id]);
        });
    }

    /** By the patient or a parent. One open need of each kind: a second tap changes nothing. */
    public function need(string $stay, string $kind, ?string $words, string $by, string $key): PatientNeed
    {
        return $this->alone($stay, function (Stay $s) use ($kind, $words, $by, $key): PatientNeed {
            return PatientNeed::query()->where('key', $key)->first() ?? PatientNeed::query()->where(['stay_id' => $s->id, 'kind' => $kind])->whereNull('done_at')->first()
                ?? PatientNeed::create(['stay_id' => $s->id, 'patient_id' => $s->patient_id, 'kind' => $kind, 'words' => $words, 'by' => $by, 'key' => $key]);
        });
    }

    /** @param  'coming'|'done'  $step */
    public function answer(string $stay, string $id, string $step, StaffMember $me): void
    {
        $this->alone($stay, function (Stay $s) use ($id, $step, $me): void {
            $need = PatientNeed::query()->where('stay_id', $s->id)->findOrFail($id);
            $need->done_at === null || throw new Refusal('This is done already.');

            if ($step === 'coming') {
                $need->coming_at === null || throw new Refusal('A colleague is on the way already.');
                $need->update(['coming_at' => now(), 'coming_by' => $me->id]);

                return;
            }

            $need->update(['done_at' => now(), 'done_by' => $me->id]);
            $this->write($me, 'day.need', $s);
        });
    }

    /** The patient does not need it any more. */
    public function back(string $stay, string $id): void
    {
        $this->alone($stay, fn (Stay $s) => PatientNeed::query()->where('stay_id', $s->id)->whereNull('done_at')->findOrFail($id)->update(['done_at' => now()]));
    }

    public function ask(string $stay, string $words, string $by, string $key): void
    {
        $this->alone($stay, function (Stay $s) use ($words, $by, $key): void {
            if (RoundQuestion::query()->where('key', $key)->exists()) {
                return;
            }

            RoundQuestion::query()->where('stay_id', $s->id)->whereNull('answered_at')->whereNull('off_at')->count() < $this->rules->day['mostQuestions'] || throw new Refusal("At most {$this->rules->day['mostQuestions']} open questions. Take one back, or wait for the round.");
            RoundQuestion::create(['stay_id' => $s->id, 'patient_id' => $s->patient_id, 'words' => $words, 'by' => $by, 'key' => $key]);
        });
    }

    public function unask(string $stay, string $id): void
    {
        $this->alone($stay, function (Stay $s) use ($id): void {
            $q = RoundQuestion::query()->where('stay_id', $s->id)->whereNull('off_at')->findOrFail($id);
            $q->answered_at === null || throw new Refusal('This question has an answer already.');
            $q->update(['off_at' => now()]);
        });
    }

    /** @param  ?string  $answer  Null: talked about at the bed */
    public function reply(string $stay, string $id, ?string $answer, StaffMember $me): void
    {
        $this->alone($stay, function (Stay $s) use ($id, $answer, $me): void {
            $q = RoundQuestion::query()->where('stay_id', $s->id)->whereNull('off_at')->findOrFail($id);
            $q->answered_at === null || throw new Refusal('A colleague has answered this already.');
            $answer === null || WardSetDesk::noDose($answer);
            $q->update(['answer' => $answer, 'answered_at' => now(), 'answered_by' => $me->id]);
            $this->write($me, 'day.reply', $s);
        });
    }

    /**
     * One after the other for one patient, and only while the patient lies here.
     *
     * @template T
     *
     * @param  Closure(Stay): T  $work
     * @return T
     */
    public function alone(string $stay, Closure $work): mixed
    {
        return DB::transaction(function () use ($stay, $work): mixed {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["day:{$stay}"]);
            $s = Stay::query()->findOrFail($stay);

            return $s->state === 'in' ? $work($s) : throw new Refusal('This stay is over, or there is no bed yet.');
        });
    }

    private function write(StaffMember $me, string $what, Stay $s): void
    {
        $this->log->centre($me, $what, ['person' => Patient::query()->withoutGlobalScope('real')->findOrFail($s->patient_id)->name()], patientId: $s->patient_id);
    }
}
