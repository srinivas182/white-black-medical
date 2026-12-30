<?php

declare(strict_types=1);

namespace App\WardPlan;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Refusal;
use App\Updates\Updates;
use App\Wards\Ward;
use App\Wards\WardBook;
use App\Wards\WardShift;
use Closure;
use Illuminate\Validation\ValidationException;

/**
 * Ward by ward. The hospital writes the list, the days and the names. Two leads sign, and a person says that it begins.
 * The program switches nothing on, and never says that a ward is safe.
 */
final readonly class WardPlanDesk
{
    public function __construct(private Updates $updates, private WardBook $book, private WardStates $states, private WardPlanSums $sums, private WardPlanRules $rules, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->book->on($centre) && $this->updates->has(WardPlanRules::UPDATE, $centre);
    }

    /** @param  list<array{key: ?string, words: string}>  $lines */
    public function list(array $lines, Centre $centre, StaffMember $me): void
    {
        $this->change($centre, function () use ($lines, $me): void {
            $old = array_column(WardStates::list(), 'words', 'key');
            $used = [];
            $new = array_map(function (array $l) use ($old, &$used): array {
                // Other words are another thing: nobody has ticked these.
                $key = $l['key'] !== null && ($old[$l['key']] ?? null) === $l['words'] && ! isset($used[$l['key']]) ? $l['key'] : str()->lower(str()->random(8));
                $used[$key] = true;

                return ['key' => $key, 'words' => $l['words']];
            }, $lines);

            if ($new !== WardStates::list()) {
                ReadyList::create(['lines' => $new, 'made_by' => $me->id]);
                $this->log->centre($me, 'wardplan.list', ['count' => (string) count($new)]);
            }
        });
    }

    public function tick(string $ward, string $ready, bool $done, Centre $centre, StaffMember $me): void
    {
        $this->change($centre, function () use ($ward, $ready, $done, $me): void {
            $this->waits($ward);
            in_array($ready, array_column(WardStates::list(), 'key'), true) || abort(404);
            $last = ReadyTick::query()->where(['ward_id' => $ward, 'ready' => $ready])->orderByDesc('id')->first();
            ($last->done ?? false) === $done || ReadyTick::create(['ward_id' => $ward, 'ready' => $ready, 'done' => $done, 'made_by' => $me->id]);
        });
    }

    /** @param  array{on: string, doctor: string, nurse: string, why: ?string, key: string}  $said */
    public function date(string $ward, array $said, Centre $centre, StaffMember $me): void
    {
        $this->change($centre, function () use ($ward, $said, $centre, $me): void {
            if (WardDate::query()->where('key', $said['key'])->exists()) {
                return;
            }

            $of = $this->waits($ward);
            $last = $this->last($ward);
            $errors = array_filter([
                'on' => $said['on'] < Country::of($centre->country)->today()->toDateString() ? 'Choose today or a day to come.' : null,
                'doctor' => $this->may($said['doctor'], Ability::LeadPilotAsDoctor) ? null : 'Choose a doctor who works here.',
                'nurse' => match (true) {
                    $said['doctor'] === $said['nurse'] => 'Two different people have to look at it.', ! $this->may($said['nurse'], Ability::LeadPilotAsNurse) => 'Choose a nurse who works here.', default => null
                },
                'why' => $last?->goes_on !== null && $last->goes_on !== $said['on'] && $said['why'] === null ? 'Write why the day moves. The ward wants to know it.' : null,
            ]);
            $errors === [] || throw ValidationException::withMessages($errors);
            WardDate::create(['ward_id' => $ward, 'goes_on' => $said['on'], 'doctor_id' => $said['doctor'], 'nurse_id' => $said['nurse'], 'why' => $said['why'], 'key' => $said['key'], 'made_by' => $me->id]);
            $this->log->centre($me, $last?->goes_on === null || $last->goes_on === $said['on'] ? 'wardplan.date' : 'wardplan.moved', ['what' => $of->name, 'day' => $said['on']]);
        });
    }

    public function noDate(string $ward, string $why, Centre $centre, StaffMember $me): void
    {
        $this->change($centre, function () use ($ward, $why, $me): void {
            $of = $this->waits($ward);

            if ($this->last($ward)?->goes_on !== null) {
                $this->drop($ward, $why, $me);
                $this->log->centre($me, 'wardplan.nodate', ['what' => $of->name]);
            }
        });
    }

    /** Named by the hospital. It counts only after this person has said yes. */
    public function champion(string $ward, string $who, string $shift, Centre $centre, StaffMember $me): void
    {
        $this->change($centre, function () use ($ward, $who, $shift, $me): void {
            $of = Ward::query()->where('active', true)->findOrFail($ward);
            $errors = array_filter(['who' => $this->may($who, Ability::ComparePilot) ? null : 'Choose somebody who works on a ward.', 'shift' => WardShift::query()->where('active', true)->whereKey($shift)->exists() ? null : 'Choose a shift.']);
            $errors === [] || throw ValidationException::withMessages($errors);
            Champion::query()->where(['ward_id' => $ward, 'shift_id' => $shift, 'staff_member_id' => $who])->whereNull('off_at')->exists() && throw new Refusal('This person is named for this shift already.');
            Champion::query()->where('ward_id', $ward)->whereNull('off_at')->count() < $this->rules->number('mostChampions') || throw new Refusal('This ward has enough names.');
            Champion::create(['ward_id' => $ward, 'shift_id' => $shift, 'staff_member_id' => $who, 'made_by' => $me->id, 'agreed_at' => $who === $me->id ? now() : null]);
            $this->log->centre($me, 'wardplan.champion', ['what' => $of->name]);
        });
    }

    /** Yes or no, by this person alone. Whoever leads can take a name away. */
    public function champ(string $id, bool $yes, Centre $centre, StaffMember $me): void
    {
        $this->change($centre, function () use ($id, $yes, $me): void {
            $of = Champion::query()->whereNull('off_at')->findOrFail($id);
            $mine = $of->staff_member_id === $me->id;
            $mine || (! $yes && $me->may(Ability::RunPilot)) || abort(403);

            if ($yes) {
                $of->agreed_at === null && $of->update(['agreed_at' => now()]);
            } else {
                $of->update(['off_at' => now(), 'off_by' => $me->id]);
            }
        });
    }

    public function ask(string $ward, string $words, string $key, Centre $centre, StaffMember $me): void
    {
        $this->change($centre, function () use ($ward, $words, $key, $me): void {
            Ward::query()->where('active', true)->findOrFail($ward);
            WardQuestion::query()->where('key', $key)->exists() || WardQuestion::create(['ward_id' => $ward, 'words' => $words, 'key' => $key, 'made_by' => $me->id]);
        });
    }

    /** By a champion of any ward: what one ward has learned helps the next one. */
    public function answer(string $question, string $words, Centre $centre, StaffMember $me): void
    {
        $this->change($centre, function () use ($question, $words, $me): void {
            $this->helps($me) || throw new Refusal('Champions and leaders of the wards answer here.');
            $of = WardQuestion::query()->findOrFail($question);
            $of->answered_at === null || throw new Refusal('Somebody has answered this already. Load the page again.');
            $of->update(['answer' => $words, 'answered_by' => $me->id, 'answered_at' => now()]);
        });
    }

    public function helps(StaffMember $me): bool
    {
        return $me->may(Ability::RunPilot) || Champion::query()->where('staff_member_id', $me->id)->whereNotNull('agreed_at')->whereNull('off_at')->exists();
    }

    /** Only the named lead, with own words, and only for what stood on the page. */
    public function sign(string $ward, string $print, string $words, Centre $centre, StaffMember $me): void
    {
        $this->change($centre, function () use ($ward, $print, $words, $centre, $me): void {
            $of = $this->waits($ward);
            $date = $this->last($ward);
            $kind = match (true) {
                $date?->goes_on === null => throw new Refusal('This ward has no day yet.'), $date->doctor_id === $me->id => 'doctor', $date->nurse_id === $me->id => 'nurse', default => throw new Refusal('Only the two leads of this ward sign.')
            };
            $row = $this->row($ward, $centre);
            array_intersect(WardStates::missing($row, $date->goes_on), ['list', 'ready']) === [] || throw new Refusal('Something on the list is not ready yet.');
            hash_equals($this->states->print($ward), $print) || throw new Refusal('Something has changed since you opened the page. Look at it again.');
            PlanSign::query()->where(['ward_id' => $ward, 'kind' => $kind, 'print' => $print])->exists() && throw new Refusal('You have signed this already.');
            PlanSign::create(['ward_id' => $ward, 'kind' => $kind, 'print' => $print, 'words' => $words, 'name' => $me->name, 'made_by' => $me->id]);
            $this->log->centre($me, 'wardplan.signed', ['what' => $of->name]);
        });
    }

    /** A person says it. Nothing is switched on by this. */
    public function begin(string $ward, Centre $centre, StaffMember $me): void
    {
        $this->change($centre, function () use ($ward, $centre, $me): void {
            $of = $this->waits($ward);
            WardStates::missing($this->row($ward, $centre), Country::of($centre->country)->today()->toDateString()) === [] || throw new Refusal('It is too early. The page says what is missing.');
            WardLife::create(['ward_id' => $ward, 'live' => true, 'made_by' => $me->id]);
            $this->log->centre($me, 'wardplan.live', ['what' => $of->name]);
        });
    }

    /** The ward works as before again. The day and both signatures are over: for a new day everybody looks again. */
    public function back(string $ward, string $why, Centre $centre, StaffMember $me): void
    {
        $this->change($centre, function () use ($ward, $why, $me): void {
            $of = Ward::query()->findOrFail($ward);
            $this->lives($ward) || throw new Refusal('This ward does not work with it yet.');
            WardLife::create(['ward_id' => $ward, 'live' => false, 'why' => $why, 'made_by' => $me->id]);
            $this->drop($ward, $why, $me);
            $this->log->centre($me, 'wardplan.back', ['what' => $of->name]);
        });
    }

    public function last(string $ward): ?WardDate
    {
        return WardDate::query()->where('ward_id', $ward)->orderByDesc('id')->first();
    }

    private function drop(string $ward, string $why, StaffMember $me): void
    {
        WardDate::create(['ward_id' => $ward, 'goes_on' => null, 'why' => $why, 'key' => (string) str()->uuid(), 'made_by' => $me->id]);
    }

    private function lives(string $ward): bool
    {
        return WardLife::query()->where('ward_id', $ward)->orderByDesc('id')->first()->live ?? false;
    }

    /** A ward that has not begun yet. */
    private function waits(string $ward): Ward
    {
        $of = Ward::query()->where('active', true)->findOrFail($ward);

        return $this->lives($ward) ? throw new Refusal('This ward works with it already.') : $of;
    }

    /** @return array{id: string, name: string, state: 'live'|'pilot'|'date'|'none', back: bool, goes: ?string, late: bool, moved: int, done: int, of: int, champions: int, asked: int, gaps: list<string>, signs: int, open: int} */
    private function row(string $ward, Centre $centre): array
    {
        return array_find($this->states->all(Country::of($centre->country)->today()->toDateString()), fn (array $r): bool => $r['id'] === $ward) ?? abort(404);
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
            $this->sums->keep($centre);
        });
    }
}
