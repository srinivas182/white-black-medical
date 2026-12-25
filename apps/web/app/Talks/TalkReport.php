<?php

declare(strict_types=1);

namespace App\Talks;

use App\Access\Ability;
use App\Access\RoleBook;
use App\Care\StoryLines;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Patients\Patient;
use App\Scripts\Prescriber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Talks in the shape that screens need. Runs inside the centre.
 *
 * @phpstan-import-type Entry from StoryLines
 */
final readonly class TalkReport
{
    private const int DAYS = 90;

    public function __construct(private TalkRules $rules, private TalkDesk $desk, private Looks $looks, private RoleBook $roles, private StoryLines $lines) {}

    /** What waits for this person: a question to me, or advice that I have not used yet. */
    public function waiting(StaffMember $me): int
    {
        return $this->toMe($me)->count() + $this->answered($me)->count();
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $with = ['patient', 'asker', 'guests.person'];
        $since = now()->subDays(self::DAYS);
        $mine = Talk::query()->with($with)->whereNull('ended_at')->where('asked_by', $me->id)->orderByDesc('urgent')->oldest()->limit(100)->get();
        $toMe = $this->toMe($me)->with($with)->orderByDesc('urgent')->oldest()->limit(100)->get();
        $old = Talk::query()->with($with)->whereNotNull('ended_at')->where(fn (Builder $q) => $q->where('asked_by', $me->id)->orWhereHas('guests', fn (Builder $g) => $g->where('staff_member_id', $me->id)))->latest('ended_at')->limit(20)->get();
        $all = Talk::query()->where('created_at', '>=', $since)->get(['id', 'centre_id', 'kind', 'ended', 'created_at']);
        $first = TalkLine::query()->where('kind', 'advice')->whereIn('talk_id', $all->modelKeys())->selectRaw('talk_id, min(created_at) as at')->groupBy('talk_id')->pluck('at', 'talk_id');
        $hours = $all->filter(fn (Talk $t): bool => isset($first[$t->id]))->map(fn (Talk $t): float => $t->created_at->diffInMinutes(Carbon::parse((string) $first[$t->id])) / 60)->sort()->values();
        $used = $all->whereNotNull('ended')->where('ended', '<>', 'none');
        $line = fn (Talk $t): array => $this->row($t, $centre);

        return [
            'toMe' => array_values($toMe->map($line)->all()), 'mine' => array_values($mine->map($line)->all()), 'old' => array_values($old->map($line)->all()),
            'numbers' => ['open' => $mine->count(), 'toMe' => $toMe->count(), 'hours' => $hours->isEmpty() ? null : round((float) $hours->median(), 1), 'used' => $used->isEmpty() ? null : (int) round($used->whereIn('ended', ['yes', 'part'])->count() / $used->count() * 100)],
            'kinds' => array_map(fn (string $k): array => ['name' => $k, 'value' => $all->where('kind', $k)->count()], $this->rules->keys('kinds')),
        ];
    }

    /** @return array<string, mixed> */
    public function file(Talk $talk, Centre $centre, StaffMember $me): array
    {
        $talk->loadMissing(['patient', 'asker', 'guests.person', 'lines']);
        $asked = $talk->guests->contains(fn (TalkGuest $g): bool => $g->staff_member_id === $me->id && $g->state !== 'stopped');

        return [
            ...$this->row($talk, $centre), 'question' => $talk->question, 'shown' => $talk->shown, 'patientId' => $talk->patient_id, 'mine' => $talk->asked_by === $me->id, 'mayWrite' => $this->desk->mayWrite($talk, $me), 'mayAdvise' => $asked && $talk->ended_at === null,
            'mayEnd' => $talk->ended_at === null && ($talk->asked_by === $me->id || $talk->asker->status !== 'active'),
            'yes' => $talk->yes === null ? null : ['by' => $this->rules->title('yesBy', $talk->yes['by']), 'name' => $talk->yes['name'], 'how' => $talk->yes['how'], 'at' => $this->lines->here(Carbon::parse($talk->yes['at']), $centre), 'lines' => $talk->yes['lines'] ?? null],
            'guests' => array_values($talk->guests->map(fn (TalkGuest $g): array => [
                'id' => $g->id, 'name' => $g->name(), 'outside' => $g->details !== null, 'field' => $g->details['field'] ?? null, 'number' => $g->details['number'] ?? null, 'known' => $g->details === null ? null : $this->rules->title('known', $g->details['known']), 'state' => $g->state, 'me' => $g->staff_member_id === $me->id,
                'opened' => $g->opened_at === null ? null : $this->lines->here($g->opened_at, $centre), 'until' => $g->open_until === null ? null : $this->lines->here($g->open_until, $centre), 'over' => $g->details !== null && ! $g->mayLook(),
            ])->all()),
            'lines' => $this->words($talk, $centre, $me->id, null), 'end' => $talk->ended === null ? null : ['kind' => $talk->ended, 'words' => $talk->end_words, 'by' => StaffMember::query()->find($talk->ended_by)?->name, 'at' => $talk->ended_at === null ? null : $this->lines->here($talk->ended_at, $centre)],
        ];
    }

    /** @return array<string, mixed> What a doctor elsewhere reads. Without the name there is none, also not of others who were asked */
    public function outside(TalkGuest $guest, Centre $centre): array
    {
        $talk = $guest->talk->loadMissing(['lines', 'guests.person']);
        $look = $this->looks->of($centre);
        $asker = $talk->asker;
        $details = Prescriber::of($asker->id)?->details;

        return [
            'me' => $guest->name(), 'number' => $guest->details['number'] ?? '', 'state' => $guest->state, 'kind' => $talk->kind, 'urgent' => $talk->urgent, 'question' => $talk->question, 'shown' => $talk->shown, 'at' => $this->lines->here($talk->created_at, $centre), 'until' => $guest->open_until === null ? null : $this->lines->here($guest->open_until, $centre),
            'asker' => ['name' => $asker->name, 'roles' => array_map($this->roles->title(...), $asker->roles), 'phone' => $asker->phone, 'number' => $details['registration'] ?? null], 'centre' => $look->name(), 'look' => $look->front(),
            'lines' => $this->words($talk, $centre, null, $guest->id),
        ];
    }

    /**
     * Advice as a line of the story. For the care team with the words. Also when the function is off: it belongs to the file.
     *
     * @param  list<string>  $files
     * @return list<Entry>
     */
    public function entries(array $files, Centre $centre, string $name): array
    {
        return array_values(Talk::query()->with(['asker', 'guests.person', 'lines'])->whereIn('patient_id', $files)->latest()->limit(50)->get()->toBase()->map(function (Talk $t) use ($centre, $name): array {
            $parts = [['key' => 'question', 'title' => 'Question', 'text' => $t->question]];

            foreach ($t->lines->where('kind', 'advice') as $l) {
                $parts[] = ['key' => $l->id, 'title' => "Advice of {$this->writer($l, $t)}", 'text' => (string) $l->words];
            }

            $t->ended === null || $parts[] = ['key' => 'end', 'title' => $this->rules->title('ends', $t->ended), 'text' => $t->end_words ?? "{$t->asker->name} decided this."];

            return [...$this->lines->entry($t->id, 'advice', $this->lines->here($t->created_at, $centre), $t->ended === null ? 'Another doctor is asked' : 'Another doctor was asked', by: $t->asker->name, centre: $name), 'parts' => $parts];
        })->all());
    }

    /**
     * The patient reads that it happened and who knows the name. The words are for the doctors.
     *
     * @param  list<string>  $files
     * @return list<Entry>
     */
    public function forPatient(array $files, Centre $centre, string $name): array
    {
        return array_values(Talk::query()->with(['asker', 'guests'])->where('kind', '<>', 'team')->whereIn('patient_id', $files)->latest()->limit(50)->get()->toBase()->map(fn (Talk $t): array => $this->lines->entry(
            $t->id, 'advice', $this->lines->here($t->created_at, $centre), 'Your doctor asked another doctor',
            text: $t->kind === 'nameless' ? 'Your name was not told.' : 'With your yes: '.$t->guests->map(fn (TalkGuest $g): string => $g->name())->implode(', '), by: $t->asker->name, centre: $name,
        ))->all());
    }

    /** @return list<array<string, mixed>> */
    private function words(Talk $talk, Centre $centre, ?string $staffId, ?string $guestId): array
    {
        return array_values($talk->lines->map(fn (TalkLine $l): array => [
            'id' => $l->id, 'kind' => $l->kind, 'words' => $l->words, 'by' => $this->writer($l, $talk), 'at' => $this->lines->here($l->created_at, $centre),
            'mine' => $staffId !== null ? $l->staff_member_id === $staffId : $l->talk_guest_id === $guestId,
        ])->all());
    }

    private function writer(TalkLine $l, Talk $talk): string
    {
        $guest = $talk->guests->firstWhere('id', $l->talk_guest_id);

        return $guest === null ? (string) StaffMember::query()->find($l->staff_member_id)?->name : $guest->name().' ('.($guest->details['number'] ?? '').')';
    }

    /** @return array<string, mixed> */
    private function row(Talk $t, Centre $centre): array
    {
        $advised = $t->guests->contains('state', 'advised');
        $hours = $t->created_at->diffInHours(now());
        $limit = $this->rules->number($t->urgent ? 'urgentHours' : 'normalHours');
        $left = $t->guests->isNotEmpty() && $t->guests->every(fn (TalkGuest $g): bool => in_array($g->state, ['declined', 'stopped'], true));

        return [
            'id' => $t->id, 'kind' => $t->kind, 'patient' => $t->patient->name(), 'by' => $t->asker->name, 'who' => array_values($t->guests->where('state', '<>', 'stopped')->map(fn (TalkGuest $g): string => $g->name())->all()), 'start' => mb_strimwidth($t->question, 0, 120, '...'), 'urgent' => $t->urgent, 'at' => $this->lines->here($t->created_at, $centre),
            'state' => $t->ended_at !== null ? 'over' : ($advised ? 'advised' : ($left ? 'nobody' : 'waits')), 'late' => $t->ended_at === null && ! $advised && $hours >= $limit, 'today' => $t->created_at->copy()->setTimezone(Country::of($centre->country)->timezone)->isSameDay(now(Country::of($centre->country)->timezone)),
        ];
    }

    /** @return Builder<Talk> */
    private function toMe(StaffMember $me): Builder
    {
        return Talk::query()->whereNull('ended_at')->whereHas('guests', fn (Builder $g) => $g->where(['staff_member_id' => $me->id, 'state' => 'asked']));
    }

    /** @return Builder<Talk> */
    private function answered(StaffMember $me): Builder
    {
        return Talk::query()->whereNull('ended_at')->where('asked_by', $me->id)->whereHas('guests', fn (Builder $g) => $g->where('state', 'advised'));
    }

    /** @return array<string, mixed> What the page for a new question needs */
    public function form(Patient $patient, Centre $centre, StaffMember $me): array
    {
        $years = (int) Carbon::parse($patient->birth_date)->diffInYears(Country::of($centre->country)->today());

        return [
            'patient' => ['id' => $patient->id, 'name' => $patient->name(), 'years' => $years, 'maySign' => $years >= $this->rules->number('signAge'), 'child' => $years < 18, 'unchecked' => $patient->unchecked],
            'team' => array_map(fn (array $m): array => ['id' => $m['id'], 'name' => $m['name'], 'role' => implode(', ', array_map($this->roles->title(...), $m['roles']))], $this->desk->team($me)),
            // What would be shown, so nobody shares something unread.
            'has' => array_diff_key($this->desk->shown($patient, 'named', $this->rules->keys('shows'), $centre), ['name' => 1, 'age' => 1, 'sex' => 1]),
            'mayAsk' => $me->may(Ability::WriteNotes),
        ];
    }
}
