<?php

declare(strict_types=1);

namespace App\WardPilot;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Quality\QualityTask;
use App\Quality\TaskDesk;
use App\Refusal;
use App\Updates\Updates;
use App\Wards\Stay;
use App\Wards\Ward;
use App\Wards\WardBook;
use App\Wards\WardGate;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * One ward works in two systems. The old one leads. A talk each day, charts compared by two people, and two leads who sign.
 * The program counts. It never says that a ward is safe, and it never switches anything on.
 *
 * @phpstan-import-type Item from ChartCompare
 */
final readonly class PilotDesk
{
    public const string UPDATE = 'ward-pilot';

    public function __construct(private Updates $updates, private WardBook $book, private WardGate $gate, private PilotRules $rules, private OurChart $ours, private PilotState $state, private TaskDesk $tasks, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->book->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    public function gives(Centre $centre): bool
    {
        return $this->updates->has(TaskDesk::UPDATE, $centre);
    }

    /** @param  array{ward: string, system: string, from: string, least: int, minutes: int, ready: list<string>, words: string, doctor: string, nurse: string, key: string}  $said */
    public function plan(array $said, Centre $centre, StaffMember $me): WardPilot
    {
        return $this->book->alone(function () use ($said, $centre, $me): WardPilot {
            $first = WardPilot::query()->where('key', $said['key'])->first();

            if ($first !== null) {
                return $first;
            }

            $ward = Ward::query()->where('active', true)->findOrFail($said['ward']);
            WardPilot::query()->where('ward_id', $ward->id)->whereNull('stopped_at')->exists() && throw new Refusal('This ward has a pilot already.');
            $said['from'] < Country::of($centre->country)->today()->toDateString() && throw ValidationException::withMessages(['from' => 'Choose today or a day to come.']);
            $said['doctor'] !== $said['nurse'] || throw ValidationException::withMessages(['nurse' => 'Two different people have to look at it.']);
            $this->lead($said['doctor'], Ability::LeadPilotAsDoctor) || throw ValidationException::withMessages(['doctor' => 'Choose a doctor who works here.']);
            $this->lead($said['nurse'], Ability::LeadPilotAsNurse) || throw ValidationException::withMessages(['nurse' => 'Choose a nurse who works here.']);
            $pilot = WardPilot::create(['ward_id' => $ward->id, 'system' => $said['system'], 'from_on' => $said['from'], 'to_on' => Carbon::parse($said['from'])->addDays($this->rules->number('days') - 1)->toDateString(), 'least' => $said['least'], 'minutes' => $said['minutes'],
                'ready' => array_map(fn (string $w): array => ['key' => str()->lower(str()->random(8)), 'words' => $w], $said['ready']), 'words' => $said['words'], 'doctor_id' => $said['doctor'], 'nurse_id' => $said['nurse'], 'key' => $said['key'], 'made_by' => $me->id]);
            $this->log->centre($me, 'pilot.planned', ['what' => $ward->name]);

            return $pilot;
        });
    }

    public function tick(string $id, string $ready, bool $done, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $ready, $done, $me): void {
            $pilot = $this->open($id);
            $pilot->begun_at === null || throw new Refusal('The pilot runs already.');
            in_array($ready, array_column($pilot->ready, 'key'), true) || abort(404);
            ($this->state->ticks($pilot)->get($ready)->done ?? false) === $done || PilotTick::create(['pilot_id' => $pilot->id, 'ready' => $ready, 'done' => $done, 'made_by' => $me->id]);
        });
    }

    public function begin(string $id, Centre $centre, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $centre, $me): void {
            $pilot = $this->open($id);

            if ($pilot->begun_at !== null) {
                return;
            }

            $left = $this->state->notReady($pilot);
            $left === 0 || throw new Refusal($left === 1 ? 'One thing on your list is not ready.' : "{$left} things on your list are not ready.");
            Country::of($centre->country)->today()->toDateString() >= $pilot->from_on || throw new Refusal('The first day has not come yet.');
            $pilot->update(['begun_at' => now(), 'begun_by' => $me->id]);
            $this->log->centre($me, 'pilot.begun', ['what' => $this->ward($pilot)]);
        });
    }

    /** Two more weeks, for example because the leads want to see more. */
    public function longer(string $id, Centre $centre, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            $pilot = $this->running($id);
            $to = Carbon::parse($pilot->to_on)->addDays($this->rules->number('days'));
            Carbon::parse($pilot->from_on)->diffInDays($to) < $this->rules->number('mostDays') || throw new Refusal('It runs long enough. Writing everything twice makes people tired, and then mistakes happen. Decide now.');
            $pilot->update(['to_on' => $to->toDateString()]);
            $this->log->centre($me, 'pilot.longer', ['what' => $this->ward($pilot)]);
        });
    }

    public function stop(string $id, string $why, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $why, $me): void {
            $pilot = $this->open($id);
            $pilot->update(['stopped_at' => now(), 'stopped_by' => $me->id, 'why' => $why]);
            $this->log->centre($me, 'pilot.stopped', ['what' => $this->ward($pilot)]);
        });
    }

    /** @param  array{people: list<string>, points: list<array{kind: string, words: string}>, go: 'on'|'pause', words: ?string, seconds: int, key: string}  $said */
    public function talk(string $id, array $said, Centre $centre, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $said, $centre, $me): void {
            if (PilotTalk::query()->where('key', $said['key'])->exists()) {
                return;
            }

            $pilot = $this->running($id);
            StaffMember::query()->where('status', 'active')->whereIn('id', $said['people'])->count() === count($said['people']) || throw ValidationException::withMessages(['people' => 'Choose who was there.']);
            PilotTalk::create(['pilot_id' => $pilot->id, 'day' => Country::of($centre->country)->today()->toDateString(), 'people' => $said['people'], 'points' => array_map(fn (array $p): array => ['key' => str()->lower(str()->random(8)), ...$p], $said['points']), 'go' => $said['go'], 'words' => $said['words'], 'seconds' => $said['seconds'], 'key' => $said['key'], 'made_by' => $me->id]);
            $this->log->centre($me, $said['go'] === 'pause' ? 'pilot.paused' : 'pilot.talked', ['what' => $this->ward($pilot)]);
        });
    }

    /**
     * Somebody typed the chart of the old system. Only now ours is read, and both are kept as they are at this moment.
     *
     * @param  list<Item>  $theirs
     */
    public function chart(string $id, string $stay, string $day, array $theirs, string $key, Centre $centre, StaffMember $me): PilotChart
    {
        return $this->book->alone(function () use ($id, $stay, $day, $theirs, $key, $centre, $me): PilotChart {
            $first = PilotChart::query()->where('key', $key)->first();

            if ($first !== null) {
                return $first;
            }

            $pilot = $this->running($id);
            $country = Country::of($centre->country);
            $this->state->paused($pilot) && throw new Refusal('The pilot is paused. The next talk decides if it goes on.');
            $day >= $pilot->from_on && $day <= $country->today()->toDateString() || throw ValidationException::withMessages(['day' => 'Choose a day of the pilot, until today.']);
            $found = $this->stay($pilot, $stay, $centre, $me);
            PilotChart::query()->where(['pilot_id' => $pilot->id, 'stay_id' => $found->id, 'day' => $day])->where('created_at', '>', now()->subMinutes(2))->exists() && throw new Refusal('A colleague has just typed this chart.');
            $chart = PilotChart::create(['pilot_id' => $pilot->id, 'stay_id' => $found->id, 'patient_id' => $found->patient_id, 'day' => $day, 'picked' => $this->state->next($pilot, $centre, $me)['stay'] !== $found->id, 'theirs' => $theirs, 'ours' => $this->ours->of($found, $day, $country), 'minutes' => $pilot->minutes, 'key' => $key, 'made_by' => $me->id]);
            $this->log->centre($me, 'pilot.chart', ['person' => $found->patient->name()], patientId: $found->patient_id);

            return $chart;
        });
    }

    public function answer(string $chart, int $line, string $reason, bool $care, ?string $words, string $key, Centre $centre, StaffMember $me): void
    {
        $this->book->alone(function () use ($chart, $line, $reason, $care, $words, $key, $centre, $me): void {
            if (PilotAnswer::query()->where('key', $key)->exists()) {
                return;
            }

            $of = $this->find($chart, $centre, $me);
            $pilot = $this->running($of->pilot_id);
            $row = array_find($this->state->rows($of), fn (array $r): bool => $r['line'] === $line) ?? abort(404);
            $row['state'] !== 'same' || throw new Refusal('Both say the same here.');
            $of->made_by !== $me->id || throw new Refusal('You typed this chart. Somebody else has to look why it is different.');
            // What was once called dangerous stays so, until a lead has looked. Nobody takes it back in silence.
            $was = $this->state->answers([$of->id])->where('line', $line)->contains('care', true);
            $lead = in_array($me->id, [$pilot->doctor_id, $pilot->nurse_id], true);
            $was && ! $care && ! $lead && throw new Refusal('Somebody said that this could have harmed. Only a lead can say that it could not.');
            ($care || $this->rules->reasons[$reason]['words']) && $words === null && throw ValidationException::withMessages(['words' => 'Write in a few words what you found.']);
            PilotAnswer::create(['chart_id' => $of->id, 'line' => $line, 'reason' => $reason, 'care' => $care, 'words' => $words, 'key' => $key, 'made_by' => $me->id]);
        });
    }

    /** What was found becomes a task under Quality, and somebody else looks at it. */
    public function give(string $id, string $line, string $title, string $who, string $due, string $key, Centre $centre, StaffMember $me): void
    {
        $this->gives($centre) || throw new Refusal('Tasks stand under Quality. It is not turned on in your hospital.');
        $this->book->alone(function () use ($id, $line, $title, $who, $due, $key, $centre, $me): void {
            $pilot = $this->running($id);

            if (QualityTask::query()->where('key', $key)->exists()) {
                return;
            }

            $this->state->known($pilot, $line) || abort(404);
            QualityTask::query()->where(['pilot_id' => $pilot->id, 'line' => $line])->exists() && throw new Refusal('Somebody has it already.');
            $this->tasks->give(['pilot_id' => $pilot->id, 'line' => $line], $title, $who, $due, $key, $centre, $me);
        });
    }

    public function look(string $id, string $line, bool $fine, string $words, StaffMember $me): void
    {
        $this->tasks->judge(QualityTask::query()->where(['pilot_id' => $id, 'line' => $line])->firstOrFail()->id, $fine, $words, $me);
    }

    /** Only the named lead, only with own words, and only for the numbers that stood on the page. */
    public function sign(string $id, string $print, string $words, Centre $centre, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $print, $words, $centre, $me): void {
            $pilot = $this->running($id);
            $kind = match ($me->id) {
                $pilot->doctor_id => 'doctor', $pilot->nurse_id => 'nurse', default => throw new Refusal('Only the two leads of this pilot sign.')
            };
            $missing = $this->state->missing($pilot, Country::of($centre->country)->today()->toDateString());
            $missing === [] || throw new Refusal('It is too early. The page says what is missing.');
            hash_equals($this->state->print($pilot), $print) || throw new Refusal('Something has changed since you opened the page. Look at it again.');
            PilotSign::query()->where(['pilot_id' => $pilot->id, 'kind' => $kind, 'print' => $print])->exists() && throw new Refusal('You have signed this already.');
            PilotSign::create(['pilot_id' => $pilot->id, 'kind' => $kind, 'print' => $print, 'charts' => $this->state->charts($pilot)->count(), 'words' => $words, 'name' => $me->name, 'made_by' => $me->id]);
            $this->log->centre($me, 'pilot.signed', ['what' => $this->ward($pilot)]);
        });
    }

    /** A patient of this ward now, or who lay there on that day. */
    public function stay(WardPilot $pilot, string $id, Centre $centre, StaffMember $me): Stay
    {
        in_array($id, $this->state->stays($pilot), true) || abort(404);
        $this->gate->shows($centre, $me, $pilot->ward_id) || abort(403);

        return Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->findOrFail($id);
    }

    public function find(string $chart, Centre $centre, StaffMember $me): PilotChart
    {
        $of = PilotChart::query()->findOrFail($chart);
        $this->gate->shows($centre, $me, WardPilot::query()->findOrFail($of->pilot_id)->ward_id) || abort(403);

        return $of;
    }

    public function running(string $id): WardPilot
    {
        $pilot = $this->open($id);

        return $pilot->begun_at !== null ? $pilot : throw new Refusal('The pilot has not begun yet.');
    }

    private function open(string $id): WardPilot
    {
        $pilot = WardPilot::query()->findOrFail($id);

        return $pilot->stopped_at === null ? $pilot : throw new Refusal('This pilot was stopped.');
    }

    private function lead(string $id, Ability $as): bool
    {
        return StaffMember::query()->where('status', 'active')->find($id)?->may($as) === true;
    }

    private function ward(WardPilot $pilot): string
    {
        return (string) Ward::query()->whereKey($pilot->ward_id)->value('name');
    }
}
