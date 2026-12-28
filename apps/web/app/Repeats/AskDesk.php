<?php

declare(strict_types=1);

namespace App\Repeats;

use App\Activity\ActivityLog;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Patients\Patient;
use App\Refusal;
use App\Scripts\Prescription;
use App\Scripts\ScriptDesk;
use App\Scripts\ScriptReport;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A patient asks, a person answers. The program never says yes, and a yes is a new signed prescription. */
final readonly class AskDesk
{
    public const string UPDATE = 'repeats';

    public function __construct(private RepeatRules $rules, private Updates $updates, private ActivityLog $log, private ScriptDesk $scripts, private Looks $looks) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre);
    }

    /**
     * What the patient can do for each medicine: ask, left (go to a pharmacy), visit (never without a visit), newer, old or stopped.
     *
     * @param  Collection<int, Prescription>  $all  Every prescription of this patient, with what is given
     * @return list<string>
     */
    public function can(Prescription $script, Collection $all, string $today): array
    {
        $alive = [];

        foreach ($all as $other) {
            if ($other->number > $script->number && in_array($other->state($today), ['open', 'part'], true)) {
                foreach ($other->read()['items'] as $i) {
                    $alive[] = self::name($i);
                }
            }
        }

        $since = Carbon::parse($today)->subMonths($this->rules->number('askMonths'))->toDateString();
        $dead = $script->stopped_at !== null;
        $unused = $script->given->isEmpty() && $today > $script->present_until;

        return array_map(fn (array $i, int $n): string => match (true) {
            $dead => 'stopped',
            in_array(self::name($i), $alive, true) => 'newer',
            ! $unused && $today <= $i['until'] && ScriptReport::left($i, $script->given->where('item', $n)) > 0 => 'left',
            // The law wants a new prescription each time. Our own choice: not without seeing the patient.
            $i['schedule'] === '6' => 'visit',
            $script->day < $since => 'old',
            default => 'ask',
        }, $script->read()['items'], array_keys($script->read()['items']));
    }

    /** @param  list<int>  $lines */
    public function ask(string $scriptId, array $lines, string $words, string $key, Centre $centre): void
    {
        $this->on($centre) || throw new Refusal('Your centre does not have this now. Please call them.');
        DB::transaction(function () use ($scriptId, $lines, $words, $key, $centre): void {
            $script = Prescription::query()->with(['patient', 'given'])->lockForUpdate()->findOrFail($scriptId);

            if (RepeatAsk::query()->where('key', $key)->exists()) {
                return;
            }

            RepeatAsk::query()->where(['prescription_id' => $script->id, 'state' => 'open'])->exists() && throw new Refusal('You have asked already. Your centre answers soon.');
            $country = Country::of($centre->country);
            $can = $this->can($script, Prescription::query()->with('given')->whereIn('patient_id', CareBook::files($script->patient))->get(), $country->today()->toDateString());
            $lines = array_values(array_unique($lines));
            $lines === [] && throw ValidationException::withMessages(['lines' => 'Choose what you need.']);

            foreach ($lines as $n) {
                ($can[$n] ?? '') === 'ask' || throw new Refusal('You cannot ask for this one here. Please call your centre.');
            }

            RepeatAsk::create(['patient_id' => $script->patient_id, 'prescription_id' => $script->id, 'lines' => $lines, 'words' => $words === '' ? null : $words, 'due_at' => $country->addWorkdays(now($country->timezone), $this->rules->number('answerDays'))->utc(), 'key' => $key]);
            $this->log->centre(null, 'repeat.asked', ['number' => (string) $script->number], actor: 'The patient', patientId: $script->patient_id);
        });
    }

    /** The patient does not need it any more. */
    public function off(string $scriptId): void
    {
        RepeatAsk::query()->where(['prescription_id' => $scriptId, 'state' => 'open'])->update(['state' => 'off']) === 0 && throw new Refusal('There is an answer already. Look at the page again.');
    }

    /** @param  'no'|'come'  $state */
    public function answer(string $id, string $state, string $words, Centre $centre, StaffMember $me): void
    {
        $ask = $this->close($id, ['state' => $state, 'answer' => $words], $me);
        $this->tell($ask, $centre);
    }

    /** Before the signature, so nobody signs for a question that somebody else has answered. */
    public function open(string $id, Patient $patient): RepeatAsk
    {
        $ask = RepeatAsk::query()->with('script')->whereIn('patient_id', CareBook::files($patient))->findOrFail($id);

        return $ask->state === 'open' ? $ask : throw new Refusal('Somebody has answered this patient already. Look at the prescriptions first.');
    }

    public function signed(string $id, Prescription $new, Centre $centre, StaffMember $me): void
    {
        $old = RepeatAsk::query()->findOrFail($id);

        // Tapped twice: the first one has done it.
        if ($old->new_id === $new->id) {
            return;
        }

        $ask = $this->close($id, ['state' => 'yes', 'new_id' => $new->id], $me);
        // With a signature on paper nobody has told the patient yet.
        $new->signed === 'paper' && $this->tell($ask, $centre);
    }

    /** @param  array{name: string, strength: string, ...}  $item */
    public static function name(array $item): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', '', "{$item['name']}|{$item['strength']}"));
    }

    /** @param  array<string, mixed>  $change */
    private function close(string $id, array $change, StaffMember $me): RepeatAsk
    {
        $ask = DB::transaction(function () use ($id, $change, $me): RepeatAsk {
            $ask = RepeatAsk::query()->with(['patient', 'script'])->lockForUpdate()->findOrFail($id);
            $ask->state === 'open' || throw new Refusal('Somebody has answered already.');
            $ask->update([...$change, 'answered_by' => $me->id, 'answered_at' => now()]);

            return $ask;
        });
        $this->log->centre($me, 'repeat.answered', ['person' => $ask->patient->name(), 'number' => (string) $ask->script->number], patientId: $ask->patient_id);

        return $ask;
    }

    private function tell(RepeatAsk $ask, Centre $centre): void
    {
        $this->scripts->tell($ask->patient, 'repeat_answer', ['centre' => $this->looks->of($centre)->name(), 'link' => route('me.scripts')]);
    }
}
