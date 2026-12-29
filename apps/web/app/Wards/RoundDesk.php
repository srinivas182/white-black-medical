<?php

declare(strict_types=1);

namespace App\Wards;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Lab\LabBook;
use App\Lab\LabOrder;
use App\Patients\Patient;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

/** Orders on the ward. A set only fills in: what counts is what the doctor ticked. */
final readonly class RoundDesk
{
    public const string UPDATE = 'ward-round';

    public function __construct(private WardBook $book, private Updates $updates, private ActivityLog $log, private LabBook $lab) {}

    public function on(Centre $centre): bool
    {
        return $this->book->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    /** @return Collection<int, StaffMember> Who goes on rounds here */
    public static function doctors(): Collection
    {
        return StaffMember::query()->where('status', 'active')->orderBy('id')->get()->toBase()->filter(fn (StaffMember $m): bool => $m->may(Ability::RoundWards))->values();
    }

    /** Runs inside a transaction of the caller. */
    public static function open(string $id): Stay
    {
        $stay = Stay::query()->findOrFail($id);

        return in_array($stay->state, ['asked', 'in'], true) ? $stay : throw new Refusal('This stay is over.');
    }

    /**
     * @param  array{set: ?string, tests: list<string>, tasks: list<array{words: string, due: string}>, reason: string, by: string, who: string, urgent: bool, sure: bool, key: string}  $said
     */
    public function order(string $id, array $said, Centre $centre, StaffMember $me): WardOrder
    {
        return $this->book->alone(function () use ($id, $said, $centre, $me): WardOrder {
            // Tapped twice.
            $known = WardOrder::query()->where('key', $said['key'])->first();

            if ($known !== null) {
                return $known;
            }

            $stay = self::open($id);
            $patient = Patient::query()->withoutGlobalScope('real')->findOrFail($stay->patient_id);
            $set = $said['set'] === null ? null : WardSet::query()->whereNotNull('signed_at')->find($said['set']);
            $said['set'] === null || ($set !== null && $set->off_at === null) || throw new Refusal('There is a new version of this set, or it was taken away. Open the page again.');
            $said['tests'] === [] && $said['tasks'] === [] && throw ValidationException::withMessages(['lines' => 'Tick at least one line, or write a task.']);
            array_diff($said['tests'], array_filter(array_column($set->lines ?? [], 'test'))) === [] || throw new Refusal('This test does not stand in the set. Order it on the page of the patient.');
            array_map(fn (array $t) => WardSetDesk::noDose($t['words']), $said['tasks']);
            $order = WardOrder::create(['stay_id' => $stay->id, 'patient_id' => $patient->id, 'set_id' => $set?->id, 'lab_order_id' => $said['tests'] === [] ? null : $this->tests($patient, $said, $centre, $me)->id, 'made_by' => $me->id, 'key' => $said['key']]);

            foreach ($said['tasks'] as $i => $t) {
                WardTask::create(['stay_id' => $stay->id, 'patient_id' => $patient->id, 'order_id' => $order->id, 'words' => $t['words'], 'due' => $t['due'], 'place' => $i + 1]);
            }

            $this->log->centre($me, 'round.ordered', ['person' => $patient->name(), 'many' => (string) (count($said['tests']) + count($said['tasks']))], patientId: $patient->id);

            return $order;
        });
    }

    /** @param  array{tests: list<string>, reason: string, by: string, who: string, urgent: bool, sure: bool, key: string}  $said */
    private function tests(Patient $patient, array $said, Centre $centre, StaffMember $me): LabOrder
    {
        $this->updates->has(LabBook::UPDATE, $centre) || throw new Refusal('Tests are not ordered in the program here.');
        $said['reason'] === '' && throw ValidationException::withMessages(['reason' => 'Write why. The laboratory reads it.']);
        $made = $this->lab->order($patient, ['tests' => $said['tests'], 'reason' => $said['reason'], 'urgent' => $said['urgent'], 'in_app' => false, 'by' => $said['by'], 'who' => $said['who'], 'sure' => $said['sure'], 'talked' => false, 'key' => Uuid::uuid5($said['key'], 'tests')->toString()], $centre, $me);

        return $made instanceof LabOrder ? $made : throw ValidationException::withMessages(['sure' => implode(' ', $made).' Nothing is ordered yet.']);
    }

    /** @param  bool  $done  False: not needed any more */
    public function task(string $stay, string $id, bool $done, ?string $words, Centre $centre, StaffMember $me): void
    {
        $hours = $this->updates->has(ShiftDesk::UPDATE, $centre);
        $task = WardTask::query()->where('stay_id', $stay)->lockForUpdate()->findOrFail($id);
        $task->done_at === null && $task->off_at === null || throw new Refusal('Somebody has finished this already.');
        $done || $me->may(Ability::RoundWards) || WardOrder::query()->whereKey($task->order_id)->value('made_by') === $me->id || throw new Refusal('Only a doctor takes back what a doctor ordered.');
        $done && $hours && $task->kind === 'measure' && throw new Refusal('Measure, then this is done by itself.');
        $done || $words !== null || throw ValidationException::withMessages(['words' => 'Write why it is not needed.']);
        $task->update([$done ? 'done_at' : 'off_at' => now(), $done ? 'done_by' : 'off_by' => $me->id, 'end_words' => $words]);
        $done && $hours && ShiftDesk::again($task);
        $this->log->centre($me, $done ? 'round.task_done' : 'round.task_off', ['person' => Patient::query()->withoutGlobalScope('real')->findOrFail($task->patient_id)->name()], patientId: $task->patient_id);
    }
}
