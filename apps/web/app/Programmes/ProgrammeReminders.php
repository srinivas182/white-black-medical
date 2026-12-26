<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Centres\Centre;
use App\Country\Country;
use App\Diary\Visit;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Patients\Patient;
use App\Refusal;
use App\Updates\Updates;

/**
 * At most two messages for one step: when its time begins, and once when it is over. After that a person calls.
 * The words name no programme, no child and no reason, because a phone lies on the kitchen table.
 */
final readonly class ProgrammeReminders
{
    public function __construct(private ProgrammeRules $rules, private Messenger $messenger, private Looks $looks, private Updates $updates) {}

    /** Inside the centre, each morning. */
    public function centre(Centre $centre): int
    {
        if (! $this->updates->has(ProgrammeBook::UPDATE, $centre)) {
            return 0;
        }

        $today = Country::of($centre->country)->today()->toDateString();
        $steps = PlanStep::query()->with('plan')->whereHas('plan', fn ($q) => $q->where(['state' => 'on', 'ready' => true, 'remind' => true]))->where('state', 'open')->where('from_on', '<=', $today)
            ->where(fn ($q) => $q->where('told', 0)->orWhere(fn ($q) => $q->where('told', 1)->where('late_on', '<', $today)->where('told_at', '<', now()->subDays($this->rules->number('remindAgainAfterDays')))))
            ->orderBy('due_on')->lockForUpdate()->limit(2000)->get()->groupBy('patient_id');
        $people = Patient::query()->whereKey($steps->keys())->get()->keyBy('id');
        $booked = Visit::query()->whereIn('patient_id', $steps->keys())->where('state', 'booked')->where('starts_at', '>', now())->pluck('patient_id')->flip();
        $sent = 0;

        foreach ($steps as $id => $open) {
            $patient = $people->get($id);

            // Who has a visit gets the reminder of that visit. A wrong birth date makes wrong days, so nothing goes out until it is counted again.
            if ($patient === null || $booked->has($id) || $open->contains(fn (PlanStep $s): bool => $s->plan->kind === 'vaccines' && $s->plan->base !== $patient->birth_date)) {
                continue;
            }

            // Written down first, and for all steps of this patient: one morning, one message.
            $recent = PlanStep::query()->where('patient_id', $id)->where('told_at', '>', now()->subDays($this->rules->number('remindAgainAfterDays')))->exists();

            if ($recent) {
                continue;
            }

            try {
                $this->messenger->toPatient('care_next', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('me.care')], $patient);
                $sent++;
            } catch (Refusal) {
                // No phone, or no yes to reminders. The step stays on the list, and somebody calls.
                continue;
            }

            foreach ($open as $step) {
                $step->update(['told' => $step->late_on < $today ? 2 : 1, 'told_at' => now()]);
            }

            foreach ($open->unique('plan_id') as $step) {
                PlanLine::create(['plan_id' => $step->plan_id, 'step_id' => $step->id, 'kind' => 'told', 'words' => '', 'actor' => 'Black and White Medicals']);
            }
        }

        return $sent;
    }
}
