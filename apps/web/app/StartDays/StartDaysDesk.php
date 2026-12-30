<?php

declare(strict_types=1);

namespace App\StartDays;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Refusal;
use App\Updates\Updates;
use App\Wards\WardBook;
use Closure;
use Illuminate\Validation\ValidationException;

/**
 * Theatre and emergency begin with real work. The hospital writes the list, the day and the names. Two leads sign, and a person says that it begins.
 * Nothing is switched on or off here. An operation, the board and the first hour never ask this page.
 *
 * @phpstan-import-type Department from StartStates
 */
final readonly class StartDaysDesk
{
    public function __construct(private Updates $updates, private WardBook $book, private StartStates $states, private StartDaysRules $rules, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(StartDaysRules::UPDATE, $centre) && $this->states->here($centre) !== [];
    }

    /**
     * @param  Department  $d
     * @param  list<array{key: ?string, words: string}>  $lines
     */
    public function list(string $d, array $lines, Centre $centre, StaffMember $me): void
    {
        $this->change($centre, function () use ($d, $lines, $centre, $me): void {
            $this->waits($d, $centre);
            $now = $this->states->list($d);
            $old = array_column($now, 'words', 'key');
            $used = [];
            $new = array_map(function (array $l) use ($old, &$used): array {
                // Other words are another thing: nobody has ticked these.
                $key = $l['key'] !== null && ($old[$l['key']] ?? null) === $l['words'] && ! isset($used[$l['key']]) ? $l['key'] : str()->lower(str()->random(8));
                $used[$key] = true;

                return ['key' => $key, 'words' => $l['words']];
            }, $lines);

            if ($new !== $now) {
                StartList::create(['department' => $d, 'lines' => $new, 'made_by' => $me->id]);
                $this->log->centre($me, 'startdays.list', ['where' => $d]);
            }
        });
    }

    /** @param  Department  $d */
    public function tick(string $d, string $ready, bool $done, Centre $centre, StaffMember $me): void
    {
        $this->change($centre, function () use ($d, $ready, $done, $centre, $me): void {
            $this->waits($d, $centre);
            in_array($ready, array_column($this->states->list($d), 'key'), true) || abort(404);
            isset($this->states->ready($d)[$ready]) === $done || StartTick::create(['department' => $d, 'ready' => $ready, 'done' => $done, 'made_by' => $me->id]);
        });
    }

    /**
     * @param  Department  $d
     * @param  array{on: string, doctor: string, nurse: string, why: ?string, key: string}  $said
     */
    public function date(string $d, array $said, Centre $centre, StaffMember $me): void
    {
        $this->change($centre, function () use ($d, $said, $centre, $me): void {
            if (StartDate::query()->where('key', $said['key'])->exists()) {
                return;
            }

            $this->waits($d, $centre);
            $last = $this->states->date($d);
            $errors = array_filter([
                'on' => $said['on'] < Country::of($centre->country)->today()->toDateString() ? 'Choose today or a day to come.' : null,
                'doctor' => $this->may($said['doctor'], Ability::LeadStartAsDoctor) ? null : 'Choose a doctor who works here.',
                'nurse' => match (true) {
                    $said['doctor'] === $said['nurse'] => 'Two different people have to look at it.', ! $this->may($said['nurse'], Ability::LeadStartAsNurse) => 'Choose a nurse who works here.', default => null
                },
                'why' => $last?->goes_on !== null && $last->goes_on !== $said['on'] && $said['why'] === null ? 'Write why the day moves. The team wants to know it.' : null,
            ]);
            $errors === [] || throw ValidationException::withMessages($errors);
            StartDate::create(['department' => $d, 'goes_on' => $said['on'], 'doctor_id' => $said['doctor'], 'nurse_id' => $said['nurse'], 'why' => $said['why'], 'key' => $said['key'], 'made_by' => $me->id]);
            $this->log->centre($me, 'startdays.date', ['where' => $d, 'day' => $said['on']]);
        });
    }

    /**
     * Only the named lead, with own words, and only for what stood on the page.
     *
     * @param  Department  $d
     */
    public function sign(string $d, string $print, string $words, Centre $centre, StaffMember $me): void
    {
        $this->change($centre, function () use ($d, $print, $words, $centre, $me): void {
            $row = $this->waits($d, $centre);
            $date = $this->states->date($d);
            $kind = match (true) {
                $date?->goes_on === null => throw new Refusal('It has no day yet.'), $date->doctor_id === $me->id => 'doctor', $date->nurse_id === $me->id => 'nurse', default => throw new Refusal('Only the two named leads sign here.')
            };
            array_intersect(StartStates::missing($row, $date->goes_on), ['list', 'ready']) === [] || throw new Refusal('Something on the list is not ready yet.');
            hash_equals($this->states->print($d), $print) || throw new Refusal('Something has changed since you opened the page. Look at it again.');
            StartSign::query()->where(['department' => $d, 'kind' => $kind, 'print' => $print])->exists() && throw new Refusal('You have signed this already.');
            StartSign::create(['department' => $d, 'kind' => $kind, 'print' => $print, 'words' => $words, 'name' => $me->name, 'made_by' => $me->id]);
            $this->log->centre($me, 'startdays.signed', ['where' => $d]);
        });
    }

    /** @param  Department  $d */
    public function begin(string $d, Centre $centre, StaffMember $me): void
    {
        $this->change($centre, function () use ($d, $centre, $me): void {
            $row = $this->waits($d, $centre);
            StartStates::missing($row, Country::of($centre->country)->today()->toDateString()) === [] || throw new Refusal('It is too early. The page says what is missing.');
            $this->life($d, 'live', null, $me);
        });
    }

    /**
     * The first days are over: no talk each day any more. Not while a serious point is open.
     *
     * @param  Department  $d
     */
    public function over(string $d, string $words, Centre $centre, StaffMember $me): void
    {
        $this->change($centre, function () use ($d, $words, $centre, $me): void {
            $row = $this->states->row($d, $centre);
            $row['state'] === 'live' || throw new Refusal('The first days are not running.');
            $row['serious'] === 0 || throw new Refusal('A serious point is still open. Write first what was done.');
            $this->life($d, 'over', $words, $me);
        });
    }

    /**
     * Always possible, and at once. The day and both signatures are over.
     *
     * @param  Department  $d
     */
    public function back(string $d, string $why, Centre $centre, StaffMember $me): void
    {
        $this->change($centre, function () use ($d, $why, $centre, $me): void {
            in_array($this->states->row($d, $centre)['state'], ['live', 'over'], true) || throw new Refusal('It has not begun yet.');
            $this->life($d, 'back', $why, $me);
            StartDate::create(['department' => $d, 'goes_on' => null, 'why' => $why, 'key' => (string) str()->uuid(), 'made_by' => $me->id]);
        });
    }

    /** @param  Department  $d */
    public function help(string $d, string $day, int $from, int $until, string $who, Centre $centre, StaffMember $me): void
    {
        $this->change($centre, function () use ($d, $day, $from, $until, $who, $centre, $me): void {
            $errors = array_filter(['day' => $day < Country::of($centre->country)->today()->toDateString() ? 'Choose today or a day to come.' : null, 'until' => $from === $until ? 'Choose another end.' : null]);
            $errors === [] || throw ValidationException::withMessages($errors);
            StartHelp::query()->where('department', $d)->whereNull('off_at')->where('day', '>=', now()->subDay()->toDateString())->count() < $this->rules->number('mostHelps') || throw new Refusal('This plan is full. Take something out first.');
            $next = date('Y-m-d', (int) strtotime("{$day} +1 day"));

            // Over midnight: two lines, so that every hour stands on its own day.
            foreach ($from < $until ? [[$day, $from, $until]] : [[$day, $from, 1440], [$next, 0, $until]] as [$on, $a, $b]) {
                $a === $b || StartHelp::create(['department' => $d, 'day' => $on, 'from_minute' => $a, 'until_minute' => $b, 'who' => $who, 'made_by' => $me->id]);
            }
        });
    }

    /** @param  Department  $d */
    public function helpOff(string $d, string $id, Centre $centre): void
    {
        $this->change($centre, function () use ($d, $id): void {
            $of = StartHelp::query()->where('department', $d)->findOrFail($id);
            $of->off_at === null && $of->update(['off_at' => now()]);
        });
    }

    /**
     * @param  Department  $d
     * @param  list<array{words: string, serious: bool}>  $points
     */
    public function talk(string $d, string $words, array $points, string $key, Centre $centre, StaffMember $me): void
    {
        $this->change($centre, function () use ($d, $words, $points, $key, $centre, $me): void {
            // The same tap twice is one talk.
            if (StartTalk::query()->whereKey($key)->exists()) {
                return;
            }

            $this->states->row($d, $centre)['state'] === 'live' || throw new Refusal('The talk of the day belongs to the first days.');
            StartTalk::create(['id' => $key, 'department' => $d, 'day' => Country::of($centre->country)->today()->toDateString(), 'words' => $words, 'made_by' => $me->id]);
            array_map(fn (array $p) => StartPoint::create(['department' => $d, 'talk_id' => $key, 'serious' => $p['serious'], 'words' => $p['words'], 'made_by' => $me->id]), $points);
            $this->log->centre($me, 'startdays.talk', ['where' => $d]);
        });
    }

    /** @param  Department  $d */
    public function done(string $d, string $point, string $words, Centre $centre, StaffMember $me): void
    {
        $this->change($centre, function () use ($d, $point, $words, $me): void {
            $of = StartPoint::query()->where('department', $d)->findOrFail($point);
            $of->done_at === null || throw new Refusal('Somebody has written already what was done.');
            $of->update(['done_at' => now(), 'done_by' => $me->id, 'done_words' => $words]);
        });
    }

    /** @param  'live'|'over'|'back'  $state */
    private function life(string $d, string $state, ?string $why, StaffMember $me): void
    {
        StartLife::create(['department' => $d, 'state' => $state, 'why' => $why, 'made_by' => $me->id]);
        $this->log->centre($me, "startdays.{$state}", ['where' => $d]);
    }

    /**
     * It has not begun yet.
     *
     * @param  Department  $d
     * @return array{key: Department, state: 'none'|'date'|'live'|'over'|'back', goes: ?string, late: bool, since: ?string, done: int, of: int, signs: int, open: int, serious: int, talked: ?string}
     */
    private function waits(string $d, Centre $centre): array
    {
        $row = $this->states->row($d, $centre);

        return in_array($row['state'], ['live', 'over'], true) ? throw new Refusal('It has begun already.') : $row;
    }

    private function may(string $id, Ability $as): bool
    {
        return StaffMember::query()->where('status', 'active')->find($id)?->may($as) === true;
    }

    /** @param  Closure(): void  $work */
    private function change(Centre $centre, Closure $work): void
    {
        $this->book->alone(function () use ($centre, $work): void {
            $work();
            $this->states->keep($centre);
        });
    }
}
