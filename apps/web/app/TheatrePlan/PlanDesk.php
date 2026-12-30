<?php

declare(strict_types=1);

namespace App\TheatrePlan;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\BeforeOperation\BeforeDesk;
use App\BeforeOperation\Operation;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Refusal;
use App\Theatre\TheatreCase;
use App\Theatre\TheatreDesk;
use App\TheatreCount\CountRules;
use App\Updates\Updates;
use App\Wards\StayPlan;
use App\Wards\WardBook;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Puts an operation into a room at a time. A clash is shown, and a person decides. An emergency always gets in. */
final readonly class PlanDesk
{
    public const string UPDATE = 'theatre-plan';

    public function __construct(private CountRules $rules, private TheatreDesk $theatre, private PlanDay $days, private BeforeDesk $before, private WardBook $book, private Updates $updates, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->theatre->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    /** @param  'room'|'tool'  $kind */
    public function place(?string $id, string $kind, string $name, int $minutes, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $kind, $name, $minutes, $me): void {
            TheatrePlace::query()->whereNull('off_at')->when($id !== null, fn ($q) => $q->whereKeyNot($id))->whereRaw('lower(name) = lower(?)', [$name])->exists() && throw ValidationException::withMessages(['name' => 'This name stands on the list already.']);
            $id === null && TheatrePlace::query()->whereNull('off_at')->count() >= $this->rules->number('places') && throw new Refusal('There are too many rooms and tools on the list.');
            $id === null ? TheatrePlace::create(['kind' => $kind, 'name' => $name, 'minutes' => $minutes, 'made_by' => $me->id]) : TheatrePlace::query()->whereNull('off_at')->findOrFail($id)->update(['name' => $name, 'minutes' => $minutes]);
            $this->log->centre($me, 'plan.place', ['what' => $name]);
        });
    }

    public function placeOff(string $id, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            $place = TheatrePlace::query()->whereNull('off_at')->findOrFail($id);
            TheatreSlot::query()->whereNull('off_at')->where('till_at', '>', now())->where(fn ($q) => $q->where('room_id', $id)->orWhereJsonContains('tools', $id))->exists() && throw new Refusal('Something is planned with it. Move that first.');
            $place->update(['off_at' => now()]);
            $this->log->centre($me, 'plan.place', ['what' => $place->name]);
        });
    }

    /**
     * @param  array{room: string, from: string, minutes: int, team: list<string>, tools: list<string>, anyway: string}  $said
     * @return bool The patient has to read a new time at home
     */
    public function put(string $caseId, array $said, string $key, Centre $centre, StaffMember $me): bool
    {
        return $this->book->alone(function () use ($caseId, $said, $key, $centre, $me): bool {
            if (TheatreSlot::query()->where('key', $key)->exists()) {
                return false;
            }

            $case = TheatreCase::query()->with(['patient', 'arrival'])->whereNull('off_at')->findOrFail($caseId);
            $case->closed_at === null || throw new Refusal('This operation is over.');
            $country = Country::of($centre->country);
            $local = Carbon::parse($said['from'], $country->timezone);
            $local->lt($country->today()->subDay()) && throw new Refusal('This day is over.');
            TheatrePlace::query()->whereNull('off_at')->where('kind', 'room')->findOrFail($said['room']);
            $tools = TheatrePlace::query()->whereNull('off_at')->where('kind', 'tool')->whereIn('id', $said['tools'])->pluck('id')->all();
            $team = StaffMember::query()->where('status', 'active')->whereIn('id', $said['team'])->get()->filter(fn (StaffMember $m): bool => $m->may(Ability::CheckTheatre) && $m->id !== $case->surgeon_id)->pluck('id')->all();
            (count($tools) !== count(array_unique($said['tools'])) || count($team) < count(array_diff(array_unique($said['team']), [$case->surgeon_id]))) && throw new Refusal('Somebody or something on this list is not here any more. Load the page again.');
            $from = $local->copy()->utc();
            $slot = new TheatreSlot(['key' => $key, 'case_id' => $caseId, 'room_id' => $said['room'], 'from_at' => $from, 'till_at' => $from->copy()->addMinutes($said['minutes']), 'team' => array_values($team), 'tools' => array_values($tools), 'made_by' => $me->id]);
            $all = $this->days->blocks($from, $slot->till_at);
            $clashes = $this->days->clashes($this->days->block($slot, $case, null), $all, $country);

            if ($clashes !== [] && mb_strlen($said['anyway']) < 5) {
                $names = $this->days->names();

                throw ValidationException::withMessages(['clash' => implode('. ', array_map(fn (array $c): string => $this->days->words($c, $all, $names, $country, false), $clashes)).'.']);
            }

            $slot->fill(['anyway' => $clashes === [] ? null : $said['anyway']]);
            TheatreSlot::query()->where('case_id', $caseId)->whereNull('off_at')->update(['off_by' => $me->id, 'off_at' => now()]);
            $slot->save();
            $told = $this->tell($case, $from, $local->format('Y-m-d H:i'), $centre, $me);
            $case->update(['at' => $from, 'day' => $local->toDateString()]);
            $this->log->centre($me, $clashes === [] ? 'plan.put' : 'plan.put_anyway', ['person' => $case->name(), 'day' => $local->format('j M, H:i')], patientId: $case->file()?->id);

            return $told;
        });
    }

    public function off(string $caseId, StaffMember $me): void
    {
        $this->book->alone(function () use ($caseId, $me): void {
            $slot = TheatreSlot::query()->with(['case.patient', 'case.arrival'])->where('case_id', $caseId)->whereNull('off_at')->firstOrFail();
            $slot->update(['off_by' => $me->id, 'off_at' => now()]);
            $this->log->centre($me, 'plan.off', ['person' => $slot->case->name()], patientId: $slot->case->file()?->id);
        });
    }

    /** Whoever waits at home has hours without food that begin with this time. */
    private function tell(TheatreCase $case, Carbon $from, string $local, Centre $centre, StaffMember $me): bool
    {
        $o = $case->operation_id === null ? null : Operation::query()->whereNull('off_at')->find($case->operation_id);

        if ($o === null || $o->at?->equalTo($from) === true || StayPlan::query()->findOrFail($o->plan_id)->state !== 'planned') {
            return false;
        }

        $this->before->time($o->id, $local, $centre, $me);

        return true;
    }
}
