<?php

declare(strict_types=1);

namespace App\Wards;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Diary\Diary;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\HourChart\HourDesk;
use App\Patients\Deaths;
use App\Patients\Patient;
use App\Refusal;
use App\Sleep\SleepDesk;
use Illuminate\Support\Facades\DB;

/**
 * A visit becomes a stay. Whoever treats asks for a bed, whoever looks after beds gives one. Each step has a name and a time.
 * No rule about health: the program never says who needs a bed, and who may go.
 */
final readonly class StayDesk
{
    public function __construct(private WardRules $rules, private WardBook $book, private Diary $diary, private ActivityLog $log, private BedDesk $holds) {}

    /** @return list<Visit> People who are here now, or were here since yesterday, and have no stay yet */
    public function here(): array
    {
        $busy = Stay::query()->whereIn('state', ['asked', 'in'])->pluck('patient_id')->all();

        return array_values(Visit::query()->with(['patient', 'person', 'service'])->whereIn('state', ['arrived', 'inside', 'done'])->where('arrived_at', '>=', now()->subDays($this->rules->askDays))
            ->whereNotIn('patient_id', $busy)->whereNotIn('id', Stay::query()->whereNotNull('visit_id')->where('state', '<>', 'no')->select('visit_id'))
            ->orderByRaw("state = 'done'")->orderByDesc('arrived_at')->orderBy('id')->limit(60)->get()->unique('patient_id')->all());
    }

    public function ask(string $visit, string $why, ?string $ward, string $key, StaffMember $me): Stay
    {
        return $this->book->alone(function () use ($visit, $why, $ward, $key, $me): Stay {
            // Tapped twice.
            $known = Stay::query()->where('key', $key)->first();

            if ($known !== null) {
                return $known;
            }

            $of = Visit::query()->findOrFail($visit);
            in_array($visit, array_map(fn (Visit $v): string => $v->id, $this->here()), true) || throw new Refusal('This visit cannot become a stay. Is there a stay already, or is the person not here?');
            $ward === null || Ward::query()->where('active', true)->whereKey($ward)->exists() || throw new Refusal('This ward is closed. Choose another one.');
            $stay = Stay::create(['number' => (int) Stay::query()->max('number') + 1, 'patient_id' => $of->patient_id, 'visit_id' => $of->id, 'ward_id' => $ward, 'why' => $why, 'asked_by' => $me->id, 'asked_at' => now(), 'key' => $key]);
            $this->say('stay.asked', $stay, $me);

            return $stay;
        });
    }

    /** Before a bed was given. */
    public function withdraw(string $id, string $why, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $why, $me): void {
            $stay = Stay::query()->findOrFail($id);
            $stay->state === 'asked' || throw new Refusal('This person has a bed already.');
            $stay->update(['state' => 'no', 'end_words' => $why, 'ended_by' => $me->id, 'ended_at' => now()]);
            $this->say('stay.no', $stay, $me, ['why' => $why]);
        });
    }

    /**
     * The first bed, or another one.
     *
     * @param  string  $over  Why it goes to this person although it is held for another one
     * @return array{first: bool, bed: string, visitOpen: bool}
     */
    public function give(string $id, string $bed, string $why, Centre $centre, StaffMember $me, string $over = ''): array
    {
        return $this->book->alone(function () use ($id, $bed, $why, $centre, $me, $over): array {
            $stay = Stay::query()->findOrFail($id);
            in_array($stay->state, ['asked', 'in'], true) || throw new Refusal('This stay is over.');
            $to = Bed::query()->where('active', true)->findOrFail($bed);
            $now = BedTime::query()->where('stay_id', $stay->id)->whereNull('until_at')->first();
            $now?->bed_id === $to->id && throw new Refusal('This person lies in this bed already.');
            $this->book->taken([$to->id]) === [] || throw new Refusal('Somebody else lies in this bed now. Choose another one.');
            $to->state === 'open' || throw new Refusal("Bed {$to->name} cannot be used: ".mb_strtolower($this->rules->states[$to->state]['title']).'.');
            Ward::query()->findOrFail($to->ward_id)->active || throw new Refusal('This ward is closed.');
            $first = $stay->state === 'asked';
            $this->holds->given($to, $stay, $over, $centre, $me);
            $first || $why !== '' || throw new Refusal('Say why this person moves.');
            $at = now();

            if ($now !== null) {
                $this->leave($now, $me);
                $at = $now->until_at ?? $at;
            }

            BedTime::create(['stay_id' => $stay->id, 'patient_id' => $stay->patient_id, 'bed_id' => $to->id, 'from_at' => $at, 'why' => $first ? '' : $why, 'given_by' => $me->id]);
            $open = false;

            if ($first) {
                $stay->update(['state' => 'in', 'in_by' => $me->id, 'in_at' => $at]);
                $open = ! $this->closeVisit($stay, $centre, $me);
            }

            $this->say($first ? 'stay.in' : 'stay.moved', $stay, $me, ['bed' => $name = $this->book->name($to), 'why' => $first ? '' : $why]);

            return ['first' => $first, 'bed' => $name, 'visitOpen' => $open];
        });
    }

    /** Somebody who treats says that the patient may go, or takes that back. */
    public function ready(string $id, bool $yes, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $yes, $me): void {
            $stay = $this->in($id);
            ($stay->ready_at !== null) === $yes && throw new Refusal($yes ? 'Somebody has said it already.' : 'Nobody has said it.');
            $stay->update(['ready_by' => $yes ? $me->id : null, 'ready_at' => $yes ? now() : null]);
            $this->say($yes ? 'stay.ready' : 'stay.not_ready', $stay, $me);
        });
    }

    public function end(string $id, string $way, string $words, StaffMember $me): Stay
    {
        return $this->book->alone(function () use ($id, $way, $words, $me): Stay {
            $stay = $this->in($id);
            // No rule of ours. But when nobody who treats has said it, somebody has to write why.
            $stay->ready_at !== null || $words !== '' || throw new Refusal('Nobody who treats this patient has said "may go". Write down why the stay ends now.');
            // Whoever has died, or was never here, is not held up by a missing score.
            $holds = in_array($way, ['died', 'mistake'], true) ? null : app(SleepDesk::class)->holds($stay->patient_id);
            $holds === null || throw new Refusal($holds);
            BedTime::query()->where('stay_id', $stay->id)->whereNull('until_at')->get()->each(fn (BedTime $t) => $this->leave($t, $me));
            $stay->update(['state' => 'gone', 'way' => $way, 'end_words' => $words === '' ? null : $words, 'ended_by' => $me->id, 'ended_at' => now()]);
            HourDesk::close($stay->id, $me);
            $way === 'died' && app(Deaths::class)->quiet($stay->patient_id, $me);
            $this->say('stay.gone', $stay, $me, ['way' => mb_strtolower($this->rules->ways[$way])]);

            return $stay;
        });
    }

    private function in(string $id): Stay
    {
        $stay = Stay::query()->findOrFail($id);

        return $stay->state === 'in' ? $stay : throw new Refusal($stay->state === 'asked' ? 'This person has no bed yet.' : 'This stay is over.');
    }

    /** After a person the bed has to be cleaned. A person says when it is. */
    private function leave(BedTime $time, StaffMember $me): void
    {
        $time->update(['until_at' => now(), 'freed_by' => $me->id]);
        Bed::query()->whereKey($time->bed_id)->update(['state' => 'cleaning', 'words' => '', 'state_by' => $me->name, 'state_at' => now()]);
    }

    /** The visit is over, and nobody waits in the queue any more. A step that is still open never stops a bed. */
    private function closeVisit(Stay $stay, Centre $centre, StaffMember $me): bool
    {
        $visit = $stay->visit_id === null ? null : Visit::query()->findOrFail($stay->visit_id);

        if ($visit === null || $visit->state === VisitState::Done) {
            return true;
        }

        try {
            DB::transaction(function () use ($visit, $centre, $me): void {
                $visit->state === VisitState::Arrived && $this->diary->step($visit, VisitState::Inside, $centre, $me);
                $this->diary->step($visit->refresh(), VisitState::Done, $centre, $me);
            });

            return true;
        } catch (Refusal) {
            return false;
        }
    }

    /** @param  array<string, string>  $more */
    private function say(string $action, Stay $stay, StaffMember $me, array $more = []): void
    {
        $this->log->centre($me, $action, ['person' => Patient::query()->withoutGlobalScope('real')->findOrFail($stay->patient_id)->name(), 'number' => (string) $stay->number, ...$more], patientId: $stay->patient_id);
    }
}
