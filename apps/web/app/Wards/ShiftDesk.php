<?php

declare(strict_types=1);

namespace App\Wards;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Care\CareBook;
use App\Care\VitalSigns;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Patient;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The work of a ward nurse: tasks with an hour, measuring, and who looks after whom. It is the same list as the tasks of a round. */
final readonly class ShiftDesk
{
    public const string UPDATE = 'ward-nurse';

    public function __construct(private RoundDesk $rounds, private Updates $updates, private ActivityLog $log, private CareBook $care, private ScoreDesk $scores, private WardRules $rules) {}

    public function on(Centre $centre): bool
    {
        return $this->rounds->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    /** @param  array{kind: 'task'|'measure', words: string, at: ?Carbon, every: ?int, key: string}  $said */
    public function plan(string $id, array $said, StaffMember $me): WardTask
    {
        return DB::transaction(function () use ($id, $said, $me): WardTask {
            $stay = $this->stay($id);
            // Tapped twice.
            $known = WardOrder::query()->where('key', $said['key'])->first();

            if ($known !== null) {
                return WardTask::query()->where('order_id', $known->id)->orderBy('place')->firstOrFail();
            }

            $said['at'] !== null && ($said['at']->lt(now()->subHour()) || $said['at']->gt(now()->addDays(7))) && throw ValidationException::withMessages(['at' => 'Choose a time from now until one week ahead.']);
            $said['at'] === null && ($said['every'] !== null || $said['kind'] === 'measure') && throw ValidationException::withMessages(['at' => 'Write when it begins.']);
            $said['kind'] === 'measure' && $said['every'] === null && throw ValidationException::withMessages(['every' => 'Choose how often.']);
            WardSetDesk::noDose($said['words']);
            WardTask::query()->where('stay_id', $stay->id)->whereNull('done_at')->whereNull('off_at')->count() < $this->rules->nurse['mostTasks'] || throw new Refusal("At most {$this->rules->nurse['mostTasks']} open tasks for one person. Finish some first.");

            if ($said['kind'] === 'measure' && ($old = self::measuring($stay->id)) !== null) {
                // How often a doctor wants it is not changed by somebody else.
                $old->every === null || $me->may(Ability::RoundWards) || $this->maker($old)?->may(Ability::RoundWards) !== true || throw new Refusal('A doctor has said how often. Ask the doctor to change it.');
                $old->update(['off_at' => now(), 'off_by' => $me->id, 'end_words' => 'There is a new plan for measuring']);
            }

            $order = WardOrder::create(['stay_id' => $stay->id, 'patient_id' => $stay->patient_id, 'made_by' => $me->id, 'key' => $said['key']]);
            $task = WardTask::create(['stay_id' => $stay->id, 'patient_id' => $stay->patient_id, 'order_id' => $order->id, 'words' => $said['words'], 'kind' => $said['kind'], 'due' => 'today', 'due_at' => $said['at'], 'every' => $said['every'], 'place' => 1]);
            $this->log->centre($me, 'shift.planned', ['person' => $this->name($stay)], patientId: $stay->patient_id);

            return $task;
        });
    }

    /** Not possible now: a reason and a new hour. Nothing disappears because nobody had time. */
    public function later(string $stay, string $id, string $words, Carbon $at, string $key, StaffMember $me): void
    {
        DB::transaction(function () use ($stay, $id, $words, $at, $key, $me): void {
            $task = WardTask::query()->where('stay_id', $stay)->lockForUpdate()->findOrFail($id);

            if (WardTaskMove::query()->where('key', $key)->exists()) {
                return;
            }

            $task->done_at === null && $task->off_at === null || throw new Refusal('Somebody has finished this already.');
            $at->gt(now()) && $at->lte(now()->addDay()) || throw ValidationException::withMessages(['at' => 'Choose a time in the next 24 hours.']);
            WardTaskMove::create(['stay_id' => $task->stay_id, 'patient_id' => $task->patient_id, 'task_id' => $task->id, 'words' => $words, 'from_at' => $task->due_at, 'to_at' => $at, 'made_by' => $me->id, 'key' => $key]);
            $task->update(['due_at' => $at]);
            $this->log->centre($me, 'shift.moved', ['person' => $this->name($this->stay($task->stay_id))], patientId: $task->patient_id);
        });
    }

    /** A task that comes back stands there again as soon as it is done, at its next hour. The hours stay where they were planned. */
    public static function again(WardTask $done): void
    {
        if ($done->every === null || $done->due_at === null) {
            return;
        }

        $next = $done->due_at->copy()->addMinutes($done->every);
        // Slept through: one task, not five.
        $next->lte(now()) && $next->addMinutes((int) ceil($next->diffInMinutes(now()) / $done->every) * $done->every);
        $next->lte(now()) && $next->addMinutes($done->every);
        self::copy($done, $next);
    }

    /** @param  array<string, int|float|string>  $values */
    public function measure(string $id, array $values, string $note, Carbon $takenAt, string $key, Centre $centre, StaffMember $me): VitalSigns
    {
        return DB::transaction(function () use ($id, $values, $note, $takenAt, $key, $centre, $me): VitalSigns {
            $stay = $this->stay($id, true);
            $known = VitalSigns::query()->where('key', $key)->first();

            if ($known !== null) {
                return $known;
            }

            $set = $this->care->measure($this->patient($stay), $values, $note, $takenAt, $key, Country::of($centre->country), $me);
            $this->after($stay, $set, true, $me);

            return $set;
        });
    }

    /** @param  array<string, int|float|string>  $values  Empty: it was never true */
    public function correct(string $id, string $set, array $values, string $note, string $why, string $key, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $set, $values, $note, $why, $key, $me): void {
            $stay = $this->stay($id, true);

            if (VitalSigns::query()->where('key', $key)->exists()) {
                return;
            }

            $this->care->correct($set, $this->patient($stay), $values, $note, $why, $key, $me);
            $this->after($stay, VitalSigns::query()->where('key', $key)->firstOrFail(), false, $me);
        });
    }

    /** @param  'take'|'give'|'leave'  $kind */
    public function care(string $id, string $kind, ?string $to, ?string $words, string $key, Centre $centre, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $kind, $to, $words, $key, $me): void {
            $stay = $this->stay($id, true);

            if (WardCare::query()->where('key', $key)->exists()) {
                return;
            }

            $now = self::keeper(self::lines($stay->id));

            if ($kind !== 'take') {
                $now === $me->id || throw new Refusal('Somebody else looks after this person now. Load the page again.');
                $words !== null || throw ValidationException::withMessages(['words' => 'Write what the next one has to know.']);
            }

            if ($kind === 'give') {
                $next = $to === null || $to === $me->id ? null : StaffMember::query()->where('status', 'active')->find($to);
                $next?->may(Ability::NurseWards) === true || throw ValidationException::withMessages(['to' => 'Choose a colleague.']);
            }

            if ($kind === 'take' && $now === $me->id) {
                return;
            }

            WardCare::create(['stay_id' => $stay->id, 'patient_id' => $stay->patient_id, 'kind' => $kind, 'nurse_id' => $me->id, 'to_id' => $kind === 'give' ? $to : null, 'words' => $kind === 'take' ? null : $words, 'key' => $key]);
            $this->log->centre($me, "shift.{$kind}", ['person' => $this->name($stay)], patientId: $stay->patient_id);
        });
    }

    /**
     * All or nothing: one mistake, and nobody is offered.
     *
     * @param  list<array{stay: string, words: string, key: string}>  $people
     */
    public function handOver(array $people, string $to, Centre $centre, StaffMember $me): void
    {
        DB::transaction(function () use ($people, $to, $centre, $me): void {
            foreach ($people as $p) {
                $this->care($p['stay'], 'give', $to, $p['words'], $p['key'], $centre, $me);
            }
        });
    }

    /** @return list<WardCare> Newest first */
    public static function lines(string $stay): array
    {
        return array_values(WardCare::query()->where('stay_id', $stay)->orderByDesc('created_at')->orderByDesc('id')->limit(30)->get()->all());
    }

    /**
     * Who looks after this person. Whoever gives it away keeps it until the other one has taken it.
     *
     * @param  list<WardCare>  $lines
     */
    public static function keeper(array $lines): ?string
    {
        foreach ($lines as $l) {
            if ($l->kind !== 'give') {
                return $l->kind === 'take' ? $l->nurse_id : null;
            }
        }

        return null;
    }

    public static function measuring(string $stay): ?WardTask
    {
        return WardTask::query()->where(['stay_id' => $stay, 'kind' => 'measure'])->whereNull('done_at')->whereNull('off_at')->orderByDesc('created_at')->orderByDesc('id')->first();
    }

    /** The score, and when to measure again: what a doctor has said, or the rule of the hospital, whichever is sooner. */
    private function after(Stay $stay, VitalSigns $set, bool $new, StaffMember $me): void
    {
        $score = $set->values === [] ? null : $this->scores->write($stay, $set);
        $task = self::measuring($stay->id);
        $newest = $new ? VitalSigns::query()->whereIn('patient_id', CareBook::filesOf($stay->patient_id))->where('taken_at', '>', $set->taken_at)->doesntExist() : $this->isNewest($stay, $set);

        // Typed in late, and somebody has measured since: that one says what comes next.
        if (! $newest) {
            return;
        }

        if ($set->values === []) {
            $task?->update(['due_at' => now()]);

            return;
        }

        $wait = array_filter([$task?->every, $score === null ? null : $this->scores->step($score)['again'] ?? null]);
        $next = $wait === [] ? null : $set->taken_at->copy()->addMinutes(min($wait));

        if (! $new) {
            $next === null || $task?->update(['due_at' => $next]);

            return;
        }

        // Half of it is no measurement for the plan. It is kept, and the task stays until the rest is there.
        $rule = $this->scores->of($this->patient($stay), $set->values);

        if ($rule === 'ask' || ($rule instanceof WardScoreRule && ScoreDesk::missing($rule, $set->values) !== [])) {
            return;
        }

        $task?->update(['done_at' => $set->taken_at->lt($task->created_at) ? now() : $set->taken_at, 'done_by' => $me->id]);

        if ($next === null) {
            return;
        }

        if ($task !== null) {
            self::copy($task, $next);

            return;
        }

        $order = WardOrder::create(['stay_id' => $stay->id, 'patient_id' => $stay->patient_id, 'made_by' => $me->id, 'key' => (string) str()->uuid()]);
        WardTask::create(['stay_id' => $stay->id, 'patient_id' => $stay->patient_id, 'order_id' => $order->id, 'words' => 'Measure', 'kind' => 'measure', 'due' => 'today', 'due_at' => $next, 'place' => 1]);
    }

    private function isNewest(Stay $stay, VitalSigns $set): bool
    {
        return VitalSigns::query()->whereIn('patient_id', CareBook::filesOf($stay->patient_id))->where('taken_at', '>', $set->taken_at)->doesntExist();
    }

    private static function copy(WardTask $of, Carbon $at): void
    {
        WardTask::create(['stay_id' => $of->stay_id, 'patient_id' => $of->patient_id, 'order_id' => $of->order_id, 'words' => $of->words, 'kind' => $of->kind, 'due' => $of->due, 'due_at' => $at, 'every' => $of->every, 'place' => $of->place]);
    }

    /** One after the other for one patient, so nobody plans the next hour twice. */
    private function stay(string $id, bool $here = false): Stay
    {
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["shift:{$id}"]);
        $stay = RoundDesk::open($id);
        $here && $stay->state !== 'in' && throw new Refusal('This person has no bed yet.');

        return $stay;
    }

    private function maker(WardTask $task): ?StaffMember
    {
        return StaffMember::query()->where('id', WardOrder::query()->whereKey($task->order_id)->value('made_by'))->first();
    }

    private function patient(Stay $stay): Patient
    {
        return Patient::query()->withoutGlobalScope('real')->findOrFail($stay->patient_id);
    }

    private function name(Stay $stay): string
    {
        return $this->patient($stay)->name();
    }
}
