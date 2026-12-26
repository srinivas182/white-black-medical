<?php

declare(strict_types=1);

namespace App\FirstWeeks;

use App\Activity\Activity;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Refusal;
use App\Start\StartRules;
use App\Tenancy\CentreContext;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** What a centre sees and says in its first weeks. HQ gets numbers, never who said what. */
final readonly class FirstWeeks
{
    public const string UPDATE = 'first-weeks';

    /** So many days after a training people are asked if they can work alone. */
    private const int RATE_DAYS = 14;

    public function __construct(private TrainingRules $rules, private StartRules $start, private Updates $updates) {}

    /** @return ?array{next: ?array<string, mixed>, rate: ?array{id: string, day: string}, ask: bool} Null: nothing to show */
    public function card(Centre $centre, StaffMember $me): ?array
    {
        // A practice centre has no first weeks of its own.
        if ($centre->practice_of !== null || ! $this->updates->has(self::UPDATE, $centre)) {
            return null;
        }

        $near = Training::query()->where('for_centre_id', $centre->id)->whereIn('state', ['planned', 'done'])->where('starts_at', '>', now()->subDays(self::RATE_DAYS))->orderBy('starts_at')->get();
        $next = $near->first(fn (Training $t): bool => $t->state === 'planned' && $t->endsAt()->isFuture());
        $done = $near->last(fn (Training $t): bool => $t->state === 'done');
        $rate = $done !== null && DB::table('training_answers')->where(['training_id' => $done->id, 'mark' => $this->mark($done->id, $me)])->doesntExist() ? $done : null;
        $zone = Country::of($centre->country)->timezone;
        $card = [
            'next' => $next === null ? null : ['kind' => $next->kind, 'day' => $next->starts_at->copy()->setTimezone($zone)->toDateString(), 'time' => $next->starts_at->copy()->setTimezone($zone)->format('H:i'), 'until' => $next->endsAt()->setTimezone($zone)->format('H:i'), 'trainer' => $next->trainer, 'topics' => array_values(array_intersect_key($this->rules->titles(), array_flip($next->topics)))],
            'rate' => $rate === null ? null : ['id' => $rate->id, 'day' => $rate->starts_at->copy()->setTimezone($zone)->toDateString()],
            'ask' => $this->asks($centre) && (config()->boolean('platform.demo') || now($zone)->format('H:i') >= $this->rules->askFrom) && ! $this->said($centre, $me),
        ];

        return $card['next'] === null && $card['rate'] === null && ! $card['ask'] ? null : $card;
    }

    /** How the day went. One answer a day for each person. */
    public function say(Centre $centre, StaffMember $me, string $mood): void
    {
        $this->asks($centre) || throw new Refusal('We ask only in the first weeks. Use Help to tell us something.');
        $day = $this->today($centre);

        DB::transaction(function () use ($centre, $me, $mood, $day): void {
            $fresh = DB::table('day_mood_marks')->insertOrIgnore(['mark' => $this->mark("{$centre->id}|{$day}", $me), 'day' => $day]);
            $fresh === 1 && DB::statement('insert into day_moods (for_centre_id, day, mood, n) values (?, ?, ?, 1) on conflict (for_centre_id, day, mood) do update set n = day_moods.n + 1', [$centre->id, $day, $mood]);
        });
    }

    public function rate(Centre $centre, StaffMember $me, string $training, string $answer): void
    {
        $found = Training::query()->where(['for_centre_id' => $centre->id, 'state' => 'done'])->findOrFail($training);
        DB::table('training_answers')->insertOrIgnore(['training_id' => $found->id, 'mark' => $this->mark($found->id, $me), 'answer' => $answer]);
    }

    /** Called each hour outside any centre: how many work there, and how many have practised. */
    public function look(Centre $centre, CentreContext $context): void
    {
        $team = $context->run($centre->id, fn (): int => StaffMember::query()->where('status', 'active')->count());
        $practice = Centre::query()->where(['practice_of' => $centre->id, 'status' => 'practice'])->value('id');
        $practised = $practice === null ? 0 : $context->run($practice, fn (): int => Activity::query()->whereIn('action', array_merge(...array_column($this->start->tasks, 'actions')))->whereIn('staff_member_id', StaffMember::query()->whereNotNull('first_opened_at')->pluck('id'))->distinct()->count('staff_member_id'));
        // Who starts practice anew has not forgotten it.
        DB::update('update centre_starts set team = ?, practised = greatest(least(practised, ?), least(?::int, ?::int)) where for_centre_id = ?', [$team, $team, $team, $practised, $centre->id]);
    }

    /** The marks against answering twice are not needed the day after tomorrow. */
    public function forget(): void
    {
        DB::table('day_mood_marks')->where('day', '<', now()->subDays(2)->toDateString())->delete();
    }

    private function asks(Centre $centre): bool
    {
        return $centre->created_at->gt(now()->subDays($this->rules->askDays));
    }

    private function said(Centre $centre, StaffMember $me): bool
    {
        return DB::table('day_mood_marks')->where('mark', $this->mark("{$centre->id}|{$this->today($centre)}", $me))->exists();
    }

    private function today(Centre $centre): string
    {
        return Country::of($centre->country)->today()->toDateString();
    }

    private function mark(string $about, StaffMember $me): string
    {
        return hash_hmac('sha256', "{$about}|{$me->id}", config()->string('app.key'));
    }
}
