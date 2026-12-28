<?php

declare(strict_types=1);

namespace App\Wards;

use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\DaysAway;
use App\Diary\Visit;
use App\Refusal;
use Illuminate\Support\Carbon;

/** Who works on which ward, and when. The shifts and the numbers are those of the hospital. */
final readonly class DutyDesk
{
    public function __construct(private WardRules $rules, private WardBook $book, private ActivityLog $log) {}

    public function shift(string $name, string $starts, string $ends, StaffMember $me): WardShift
    {
        return $this->book->alone(function () use ($name, $starts, $ends, $me): WardShift {
            WardShift::query()->where('active', true)->whereRaw('lower(name) = lower(?)', [$name])->exists() && throw new Refusal('There is a shift with this name already.');
            $shift = WardShift::create(['name' => $name, 'starts' => $starts, 'ends' => $ends]);
            $this->log->centre($me, 'ward.shift', ['what' => "{$name}, {$starts} to {$ends}"]);

            return $shift;
        });
    }

    /** What is planned stays. Nobody new comes into it. */
    public function shiftOff(string $id, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            $shift = WardShift::query()->where('active', true)->findOrFail($id);
            WardDuty::query()->where('shift_id', $shift->id)->whereNull('off_at')->where('until_at', '>', now())->exists() && throw new Refusal('People are planned in this shift. Take them out first.');
            $shift->update(['active' => false]);
            $this->log->centre($me, 'ward.shift_off', ['what' => $shift->name]);
        });
    }

    public function need(string $ward, string $shift, int $many, StaffMember $me): void
    {
        $this->book->alone(function () use ($ward, $shift, $many, $me): void {
            [$w, $s] = [Ward::query()->findOrFail($ward), WardShift::query()->findOrFail($shift)];
            WardNeed::query()->updateOrCreate(['ward_id' => $w->id, 'shift_id' => $s->id], ['many' => $many, 'made_by' => $me->id]);
            $this->log->centre($me, 'ward.need', ['what' => "{$w->name}, {$s->name}", 'many' => (string) $many]);
        });
    }

    /** @return string What the planner should know. Empty: nothing */
    public function plan(string $ward, string $shift, string $day, string $person, bool $leads, Country $country, StaffMember $me): string
    {
        return $this->book->alone(function () use ($ward, $shift, $day, $person, $leads, $country, $me): string {
            $w = Ward::query()->where('active', true)->findOrFail($ward);
            $s = WardShift::query()->where('active', true)->findOrFail($shift);
            $who = StaffMember::query()->findOrFail($person);
            $who->status === 'active' || throw new Refusal('This person does not work here now.');
            [$from, $until] = self::hours($s, $day, $country);
            $until->isPast() && throw new Refusal('This shift is over.');
            $from->lte(now()->addDays($this->rules->planDays)) || throw new Refusal("Plan at most {$this->rules->planDays} days ahead.");
            $first = $from->copy()->setTimezone($country->timezone)->toDateString();
            $last = $until->copy()->setTimezone($country->timezone)->toDateString();
            DaysAway::query()->where('staff_member_id', $who->id)->where('first_day', '<=', $last)->where('last_day', '>=', $first)->exists() && throw new Refusal("{$who->name} is away on that day.");
            $clash = WardDuty::query()->where('staff_member_id', $who->id)->whereNull('off_at')->where('from_at', '<', $until)->where('until_at', '>', $from)->first();
            $clash === null || throw new Refusal("{$who->name} works at that time already, on {$this->wardName($clash)}.");
            $leads && WardDuty::query()->where(['ward_id' => $w->id, 'shift_id' => $s->id, 'day' => $day, 'leads' => true])->whereNull('off_at')->exists() && throw new Refusal('Somebody leads this shift already.');
            $near = WardDuty::query()->where('staff_member_id', $who->id)->whereNull('off_at');
            $before = (clone $near)->where('until_at', '<=', $from)->max('until_at');
            $after = (clone $near)->where('from_at', '>=', $until)->min('from_at');
            WardDuty::create(['ward_id' => $w->id, 'shift_id' => $s->id, 'day' => $day, 'staff_member_id' => $who->id, 'from_at' => $from, 'until_at' => $until, 'leads' => $leads, 'made_by' => $me->id]);
            $this->log->centre($me, 'ward.duty', ['person' => $who->name, 'what' => "{$w->name}, {$s->name}", 'day' => $day]);
            // Facts, no judgement: how much rest is enough stands in the law and in the contract.
            $visits = Visit::query()->where('staff_member_id', $who->id)->whereNotIn('state', ['cancelled', 'missed', 'done'])->where('starts_at', '<', $until)->where('ends_at', '>', $from)->count();
            $facts = [];
            $before !== null && ($h = (int) Carbon::parse((string) $before)->diffInHours($from)) < 24 && $facts[] = $h === 0 ? 'It begins right after the last shift.' : "Only {$h} hours after the last shift.";
            $after !== null && ($h = (int) $until->diffInHours(Carbon::parse((string) $after))) < 24 && $facts[] = $h === 0 ? 'The next shift begins right after it.' : "Only {$h} hours before the next shift.";
            $visits > 0 && $facts[] = "{$visits} ".($visits === 1 ? 'visit stands' : 'visits stand').' in the diary at that time.';

            return implode(' ', $facts);
        });
    }

    public function off(string $id, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            $duty = WardDuty::query()->findOrFail($id);
            $duty->off_at === null || throw new Refusal('This person is out of the plan already.');
            $duty->until_at->isPast() && throw new Refusal('This shift is over. It stays as it was.');
            $duty->update(['off_at' => now(), 'off_by' => $me->id]);
            $this->log->centre($me, 'ward.duty_off', ['person' => (string) StaffMember::query()->whereKey($duty->staff_member_id)->value('name'), 'what' => $this->wardName($duty), 'day' => $duty->day]);
        });
    }

    /** @return array{Carbon, Carbon} */
    public static function hours(WardShift $shift, string $day, Country $country): array
    {
        $from = Carbon::parse("{$day} {$shift->starts}", $country->timezone);
        $until = Carbon::parse("{$day} {$shift->ends}", $country->timezone);

        return [$from->copy()->utc(), ($until->lte($from) ? $until->addDay() : $until)->utc()];
    }

    private function wardName(WardDuty $duty): string
    {
        return Ward::query()->findOrFail($duty->ward_id)->name;
    }
}
