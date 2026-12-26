<?php

declare(strict_types=1);

namespace App\FirstWeeks;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Identity\HqMember;
use App\Messages\Messenger;
use App\Refusal;
use App\Tenancy\CentreContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Plans trainings, tells the centre, and writes down what people can do afterwards. */
final readonly class TrainingDesk
{
    public function __construct(private Messenger $messenger, private CentreContext $context, private ActivityLog $log) {}

    /** @param  list<string>  $topics */
    public function plan(Centre $centre, HqMember $trainer, string $kind, string $day, string $time, int $minutes, array $topics, string $key, HqMember $by): Training
    {
        return DB::transaction(function () use ($centre, $trainer, $kind, $day, $time, $minutes, $topics, $key, $by): Training {
            // The second tap finds the first training, also in the same second.
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["trainer:{$trainer->id}"]);
            $old = Training::query()->firstWhere('key', $key);

            if ($old !== null) {
                return $old;
            }

            $starts = $this->free($centre, $trainer, $day, $time, $minutes);
            $training = Training::create(['for_centre_id' => $centre->id, 'hq_member_id' => $trainer->id, 'trainer' => $trainer->name, 'kind' => $kind, 'starts_at' => $starts, 'minutes' => $minutes, 'topics' => $topics, 'key' => $key]);
            $this->log->hq($by, 'training.planned', ['centre' => $centre->name, 'day' => $day]);
            $this->tell($training, 'training_set');

            return $training;
        });
    }

    public function move(Training $training, string $day, string $time, HqMember $by): void
    {
        DB::transaction(function () use ($training, $day, $time, $by): void {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["trainer:{$training->hq_member_id}"]);
            $training = $this->still($training);
            $starts = $this->free($training->centre, HqMember::query()->findOrFail($training->hq_member_id), $day, $time, $training->minutes, $training->id);

            // Tapped twice, or nothing changed: no second message.
            if ($starts->equalTo($training->starts_at)) {
                return;
            }

            $training->update(['starts_at' => $starts]);
            $this->log->hq($by, 'training.moved', ['centre' => $training->centre->name, 'day' => $day]);
            $this->tell($training, 'training_moved');
        });
    }

    public function callOff(Training $training, string $why, HqMember $by): void
    {
        DB::transaction(function () use ($training, $why, $by): void {
            $training = $this->still($training);
            $training->update(['state' => 'off', 'note' => $why]);
            $this->log->hq($by, 'training.off', ['centre' => $training->centre->name, 'why' => $why]);
            $training->endsAt()->isFuture() && $this->tell($training, 'training_off');
        });
    }

    /** @param  array<string, string>  $results  Topic: alone, again or left */
    public function finish(Training $training, int $people, array $results, ?string $note, HqMember $by): void
    {
        DB::transaction(function () use ($training, $people, $results, $note, $by): void {
            $training = $this->still($training);
            $training->starts_at->isFuture() && throw new Refusal('This training has not begun yet.');
            $training->update(['state' => 'done', 'people' => $people, 'results' => $results, 'note' => $note]);
            $this->log->hq($by, 'training.done', ['centre' => $training->centre->name, 'people' => (string) $people]);
        });
    }

    private function still(Training $training): Training
    {
        $training = Training::query()->with('centre')->lockForUpdate()->findOrFail($training->id);
        $training->state === 'planned' || throw new Refusal('This training is finished or called off already.');

        return $training;
    }

    private function free(Centre $centre, HqMember $trainer, string $day, string $time, int $minutes, ?string $not = null): Carbon
    {
        $starts = Carbon::parse("{$day} {$time}", Country::of($centre->country)->timezone)->utc();
        $starts->isPast() && throw new Refusal('This time is over. Choose a later one.');
        $busy = Training::query()->with('centre')->where(['hq_member_id' => $trainer->id, 'state' => 'planned'])->when($not, fn ($q, string $id) => $q->whereKeyNot($id))
            ->where('starts_at', '<', $starts->copy()->addMinutes($minutes))->whereRaw("starts_at + minutes * interval '1 minute' > ?", [$starts])->first();
        $busy !== null && throw new Refusal("{$trainer->name} is at {$busy->centre->name} at that time. Choose another time or another trainer.");

        return $starts;
    }

    /** The people who look after the team of the centre. */
    private function tell(Training $training, string $template): void
    {
        $centre = $training->centre;
        $phones = $this->context->run($centre->id, fn (): array => StaffMember::query()->whereIn('status', ['active', 'invited'])->get()->filter(fn (StaffMember $m): bool => $m->may(Ability::LetHqIn))->pluck('phone')->all());
        $at = $training->starts_at->copy()->setTimezone(Country::of($centre->country)->timezone);

        foreach ($phones as $phone) {
            $this->messenger->fromHq($template, ['centre' => $centre->name, 'day' => $at->format('j F'), 'time' => $at->format('H:i'), 'link' => route('sign-in')], $phone, "training:{$training->id}:{$at->getTimestamp()}");
        }
    }
}
