<?php

declare(strict_types=1);

namespace App\Inbox;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Refusal;
use App\Tenancy\CentreContext;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Who reads the results of somebody who is away. The same person is asked first about a result that cannot wait, see App\FollowUps\HandOrder. */
final readonly class StandIns
{
    public const string UPDATE = 'result-inbox';

    public function __construct(private InboxRules $rules, private Updates $updates, private CentreContext $context, private Messenger $messenger, private Looks $looks) {}

    /** @return array<string, string> Who is away today, and who stands in */
    public function today(Country $country): array
    {
        $day = $country->today()->toDateString();
        $rows = ResultStandIn::query()->whereNull('ended_at')->where('first_day', '<=', $day)->where('last_day', '>=', $day)->pluck('cover_id', 'staff_id')->all();
        $centre = $rows === [] ? null : Centre::query()->find($this->context->currentCentreId());

        // Switched off: as if nobody had written it down.
        return $centre !== null && $this->updates->has(self::UPDATE, $centre) ? $rows : [];
    }

    public function ask(string $who, string $cover, string $first, string $last, Centre $centre, StaffMember $me): ResultStandIn
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $who === $me->id || $me->may(Ability::ManageTeam) || throw new Refusal('You can only say who stands in for yourself. The owner or a manager can do it for others.');
        $person = $this->person($who, 'who');
        $stand = $this->person($cover, 'cover');
        $who === $cover && throw ValidationException::withMessages(['cover' => 'Choose somebody else.']);
        $person->may(Ability::ShowResults) && ! $stand->may(Ability::ShowResults) && throw ValidationException::withMessages(['cover' => 'Only a doctor can stand in for a doctor.']);
        $first < $today->toDateString() && throw ValidationException::withMessages(['first' => 'Choose today or a later day.']);
        $first > $today->copy()->addDays($this->rules->aheadDays)->toDateString() && throw ValidationException::withMessages(['first' => "At most {$this->rules->aheadDays} days ahead."]);
        $last < $first && throw ValidationException::withMessages(['last' => 'The last day comes after the first day.']);
        $last > $today->copy()->parse($first)->addDays($this->rules->standDays - 1)->toDateString() && throw ValidationException::withMessages(['last' => "At most {$this->rules->standDays} days at once."]);

        $row = DB::transaction(function () use ($who, $cover, $first, $last, $centre, $me): ResultStandIn {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["stand:{$centre->id}"]);
            $other = ResultStandIn::query()->whereNull('ended_at')->where('first_day', '<=', $last)->where('last_day', '>=', $first);
            (clone $other)->where('staff_id', $who)->exists() && throw new Refusal('Somebody stands in on one of these days already. End that first.');
            // Then the results would go round in a circle, and nobody is here.
            (clone $other)->where('staff_id', $cover)->exists() && throw ValidationException::withMessages(['cover' => 'This colleague is away on one of these days too.']);
            (clone $other)->where('cover_id', $who)->exists() && throw new Refusal('On one of these days you stand in for somebody else. Find another colleague for that first.');

            return ResultStandIn::create(['staff_id' => $who, 'cover_id' => $cover, 'first_day' => $first, 'last_day' => $last, 'made_by' => $me->id]);
        });
        $stand->phone === '' || $stand->id === $me->id || $this->messenger->toStaff('stand_in', ['centre' => $this->looks->of($centre)->messageName(), 'day' => $country->today()->parse($first)->format('j M'), 'link' => route('centre.results')], $stand->phone);

        return $row;
    }

    /** Back earlier, or the colleague cannot do it. From now on it is as if nobody stood in. */
    public function end(string $id, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $me): void {
            $row = ResultStandIn::query()->whereNull('ended_at')->lockForUpdate()->findOrFail($id);
            self::mayEnd($row, $me) || abort(404);
            $row->update(['ended_at' => now(), 'ended_by' => $me->id]);
        });
    }

    public static function mayEnd(ResultStandIn $row, StaffMember $me): bool
    {
        return in_array($me->id, [$row->staff_id, $row->cover_id], true) || $me->may(Ability::ManageTeam);
    }

    private function person(string $id, string $field): StaffMember
    {
        $found = StaffMember::query()->where('status', 'active')->find($id);

        return $found instanceof StaffMember && $found->may(Ability::OrderTests) && $found->may(Ability::SeePatients) ? $found : throw ValidationException::withMessages([$field => 'Choose somebody who works here and reads results.']);
    }
}
