<?php

declare(strict_types=1);

namespace App\Wards;

use App\Activity\ActivityLog;
use App\BeforeOperation\BeforeDesk;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Patients\Patient;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Carbon;

/** The hospital writes down who comes, and its own papers and list. No text about health comes from us. */
final readonly class PlanDesk
{
    public const string UPDATE = 'stay-ahead';

    public function __construct(private WardRules $rules, private WardBook $book, private Updates $updates, private Messenger $messenger, private Looks $looks, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->book->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    /**
     * @param  array{day: string, time: ?string, nights: ?int, ward: ?string, doctor: ?string, why: string}  $what
     * @return array{plan: StayPlan, told: string} Why no message went out. Empty: one did
     */
    public function plan(string $patient, array $what, string $key, Centre $centre, StaffMember $me): array
    {
        $plan = $this->book->alone(function () use ($patient, $what, $key, $centre, $me): StayPlan {
            // Tapped twice.
            $known = StayPlan::query()->where('key', $key)->first();

            if ($known !== null) {
                return $known;
            }

            $who = Patient::query()->findOrFail($patient);
            $this->fits($what['day'], $centre);
            $this->free($who->id, $what['day'], null);
            $what['ward'] === null || Ward::query()->where('active', true)->whereKey($what['ward'])->exists() || throw new Refusal('This ward is closed. Choose another one.');
            $what['doctor'] === null || StaffMember::query()->whereKey($what['doctor'])->where('status', 'active')->exists() || throw new Refusal('This person does not work here now.');
            $plan = StayPlan::create(['patient_id' => $who->id, 'day' => $what['day'], 'time' => $what['time'], 'nights' => $what['nights'], 'ward_id' => $what['ward'], 'doctor_id' => $what['doctor'], 'why' => $what['why'], 'made_by' => $me->id, 'key' => $key]);
            $this->say('coming.planned', $plan, $me, ['day' => $what['day']]);

            return $plan;
        });

        return ['plan' => $plan, 'told' => $plan->told_at === null ? $this->tell($plan, 'stay_prepare', $centre) : ''];
    }

    /** @return string Why no message went out. Empty: one did */
    public function move(string $id, string $day, ?string $time, Centre $centre, StaffMember $me): string
    {
        $plan = $this->book->alone(function () use ($id, $day, $time, $centre, $me): StayPlan {
            $plan = $this->open($id);
            $this->fits($day, $centre);
            $this->free($plan->patient_id, $day, $plan->id);
            // A new day, so a new reminder.
            $plan->update(['day' => $day, 'time' => $time, 'reminded_at' => null]);
            app(BeforeDesk::class)->moved($plan);
            $this->say('coming.moved', $plan, $me, ['day' => $day]);

            return $plan;
        });

        return $this->tell($plan, 'stay_changed', $centre);
    }

    /** @return string Why no message went out. Empty: one did */
    public function off(string $id, string $why, Centre $centre, StaffMember $me): string
    {
        $plan = $this->book->alone(function () use ($id, $why, $me): StayPlan {
            $plan = $this->open($id);
            $plan->update(['state' => 'off', 'off_words' => $why, 'ended_by' => $me->id, 'ended_at' => now()]);
            $this->say('coming.off', $plan, $me, ['why' => $why]);

            return $plan;
        });

        return $this->tell($plan, 'stay_changed', $centre);
    }

    /** Somebody has come. From here on it is a stay that waits for a bed. */
    public function here(string $id, Centre $centre, StaffMember $me): Stay
    {
        return $this->book->alone(function () use ($id, $centre, $me): Stay {
            $plan = $this->open($id);
            Stay::query()->where('patient_id', $plan->patient_id)->whereIn('state', ['asked', 'in'])->exists() && throw new Refusal('This person has a stay already. Look on the page Beds.');
            $plan->day <= Country::of($centre->country)->today()->toDateString() || throw new Refusal('This day is not here yet. Move it to today first.');
            $stay = Stay::create(['number' => (int) Stay::query()->max('number') + 1, 'patient_id' => $plan->patient_id, 'ward_id' => $plan->ward_id, 'why' => $plan->why, 'asked_by' => $me->id, 'asked_at' => now(), 'key' => (string) str()->uuid(), 'wishes' => $plan->wishes]);
            // What was prepared for the day belongs to the stay now.
            Admission::query()->where('plan_id', $plan->id)->update(['stay_id' => $stay->id]);
            Relative::query()->where('plan_id', $plan->id)->update(['stay_id' => $stay->id]);
            $plan->update(['state' => 'here', 'stay_id' => $stay->id, 'ended_by' => $me->id, 'ended_at' => now()]);
            $this->say('coming.here', $plan, $me, ['number' => (string) $stay->number]);

            return $stay;
        });
    }

    /**
     * For somebody without the app. Medicines come only from people who may read them. Without them the form stays open.
     *
     * @param  ?array{medicines: string, allergies: string, more: string}  $health
     * @param  array{callName: string, callPhone: string, callWho: string, food: string, help: string}  $about
     */
    public function write(string $id, ?array $health, array $about, string $told, StaffMember $me): bool
    {
        return $this->book->alone(function () use ($id, $health, $about, $told, $me): bool {
            $plan = $this->open($id);
            $form = StayForm::query()->firstOrNew(['plan_id' => $plan->id]);
            $form->fill(['about' => $about, ...($health === null ? [] : ['health' => $health, 'filled_at' => now()]), 'written_by' => $me->id, 'told_by' => $told])->save();
            $this->say('coming.form', $plan, $me);

            return $form->filled_at !== null;
        });
    }

    /** Somebody said yes or no at the desk or by phone. */
    public function answer(string $id, string $paper, bool $yes, string $told, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $paper, $yes, $told, $me): void {
            $plan = $this->open($id);
            $of = StayPaper::query()->where('active', true)->find($paper) ?? throw new Refusal('The words of this paper have changed. Read them aloud again.');
            StayAnswer::create(['plan_id' => $plan->id, 'paper_id' => $of->id, 'answer' => $yes, 'by' => $told, 'written_by' => $me->id]);
            $this->say('coming.answer', $plan, $me, ['what' => $of->title, 'answer' => $yes ? 'yes' : 'no']);
        });
    }

    /** What the patient was told stays. New numbers stand beside the old ones. */
    public function cost(string $id, int $total, int $least, int $most, string $words, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $total, $least, $most, $words, $me): void {
            $plan = $this->open($id);
            $least <= $most && $most <= $total || throw new Refusal('The patient cannot pay more than the whole stay, and the first number is the smaller one.');
            StayCost::create(['plan_id' => $plan->id, 'total_cents' => $total, 'least_cents' => $least, 'most_cents' => $most, 'words' => $words === '' ? null : $words, 'made_by' => $me->id]);
            $this->say('coming.cost', $plan, $me);
        });
    }

    /** New words are a new paper. Whoever said yes to the old words is asked again, as long as the day has not come. */
    public function paper(?string $id, string $title, string $body, string $no, StaffMember $me): StayPaper
    {
        return $this->book->alone(function () use ($id, $title, $body, $no, $me): StayPaper {
            $old = $id === null ? null : StayPaper::query()->where('active', true)->findOrFail($id);
            $old !== null || StayPaper::query()->where('active', true)->count() < $this->rules->mostPapers || throw new Refusal("At most {$this->rules->mostPapers} papers. Nobody reads more.");
            $old?->update(['active' => false]);
            $paper = StayPaper::create(['title' => $title, 'body' => $body, 'no' => $no, 'replaces_id' => $old?->id, 'place' => $old->place ?? (int) StayPaper::query()->max('place') + 1, 'made_by' => $me->id]);
            $this->log->centre($me, 'coming.paper', ['what' => $title]);

            return $paper;
        });
    }

    public function paperOff(string $id, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            $paper = StayPaper::query()->where('active', true)->findOrFail($id);
            $paper->update(['active' => false]);
            $this->log->centre($me, 'coming.paper_off', ['what' => $paper->title]);
        });
    }

    public function thing(string $words, StaffMember $me): void
    {
        $this->book->alone(function () use ($words, $me): void {
            StayThing::query()->where('active', true)->whereRaw('lower(words) = lower(?)', [$words])->exists() && throw new Refusal('This stands on the list already.');
            StayThing::query()->where('active', true)->count() < $this->rules->mostThings || throw new Refusal("At most {$this->rules->mostThings} lines.");
            StayThing::create(['words' => $words, 'place' => (int) StayThing::query()->max('place') + 1, 'made_by' => $me->id]);
            $this->log->centre($me, 'coming.thing', ['what' => $words]);
        });
    }

    public function thingOff(string $id, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            $thing = StayThing::query()->where('active', true)->findOrFail($id);
            $thing->update(['active' => false]);
            $this->log->centre($me, 'coming.thing_off', ['what' => $thing->words]);
        });
    }

    /** The message names no illness, and not that somebody stays overnight. */
    public function tell(StayPlan $plan, string $template, Centre $centre): string
    {
        $patient = Patient::query()->findOrFail($plan->patient_id);
        $values = ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('me.stay')];

        try {
            $this->messenger->toPatient($template, $template === 'stay_changed' ? $values : [...$values, 'day' => Carbon::parse($plan->day)->format('D j M')], $patient);
        } catch (Refusal $no) {
            return $no->getMessage();
        }

        $plan->update([$template === 'stay_reminder' ? 'reminded_at' : 'told_at' => now()]);

        return '';
    }

    private function open(string $id): StayPlan
    {
        $plan = StayPlan::query()->findOrFail($id);

        return $plan->state === 'planned' ? $plan : throw new Refusal($plan->state === 'here' ? 'This person is here already.' : 'This was called off.');
    }

    private function fits(string $day, Centre $centre): void
    {
        $today = Country::of($centre->country)->today();
        $day >= $today->toDateString() || throw new Refusal('This day is over.');
        $day <= $today->copy()->addDays($this->rules->comingDays)->toDateString() || throw new Refusal('Plan at most one year ahead.');
    }

    private function free(string $patient, string $day, ?string $but): void
    {
        StayPlan::query()->where(['patient_id' => $patient, 'day' => $day, 'state' => 'planned'])->when($but !== null, fn ($q) => $q->whereKeyNot($but))->exists() && throw new Refusal('This person is planned for that day already.');
    }

    /** @param  array<string, string>  $more */
    private function say(string $action, StayPlan $plan, StaffMember $me, array $more = []): void
    {
        $this->log->centre($me, $action, ['person' => $plan->patient->name(), ...$more], patientId: $plan->patient_id);
    }
}
