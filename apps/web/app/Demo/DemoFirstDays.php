<?php

declare(strict_types=1);

namespace App\Demo;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\StartDays\StartDate;
use App\StartDays\StartDaysDesk;
use App\StartDays\StartDaysRules;
use App\StartDays\StartHelp;
use App\StartDays\StartLife;
use App\StartDays\StartPoint;
use App\StartDays\StartSign;
use App\StartDays\StartStates;
use App\StartDays\StartTalk;
use App\StartDays\StartTick;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Theatre in its first days, and an emergency department that begins soon. Everything is invented: no hospital has decided any of it. */
final readonly class DemoFirstDays
{
    public function __construct(private Updates $updates, private StartDaysDesk $desk, private StartStates $states) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => StartDaysRules::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $lead = StaffMember::query()->where('status', 'active')->orderBy('id')->get()->first(fn (StaffMember $m): bool => $m->id !== $owner->id && $m->may(Ability::LeadStartAsNurse));

        if ($lead === null) {
            return;
        }

        $today = $country->today();
        $old = function (Model $m, int $ago): void {
            $m->setAttribute('created_at', now()->subDays($ago));
            $m->save();
        };

        foreach (['theatre' => ['Made-up example: every team has practised one whole operation', 'Made-up example: paper forms lie in each room', 'Made-up example: fewer operations are planned for two weeks'], 'emergency' => ['Made-up example: day and night have practised', 'Made-up example: more people are on duty in the first week', 'Made-up example: paper lies at the desk', 'Made-up example: the board hangs where visitors cannot see it']] as $d => $words) {
            $this->desk->list($d, array_map(fn (string $w): array => ['key' => null, 'words' => $w], $words), $centre, $owner);
            $theatre = $d === 'theatre';
            $old(new StartDate(['department' => $d, 'goes_on' => $today->copy()->addDays($theatre ? -6 : 9)->toDateString(), 'doctor_id' => $owner->id, 'nurse_id' => $lead->id, 'key' => (string) str()->uuid(), 'made_by' => $owner->id]), $theatre ? 20 : 4);

            foreach (array_slice(array_column($this->states->list($d), 'key'), 0, $theatre ? 3 : 2) as $key) {
                StartTick::create(['department' => $d, 'ready' => $key, 'done' => true, 'made_by' => $lead->id]);
            }

            foreach ([0, 1, 2] as $n) {
                StartHelp::create(['department' => $d, 'day' => $today->copy()->addDays($n + ($theatre ? 0 : 9))->toDateString(), 'from_minute' => 420, 'until_minute' => 960, 'who' => $n === 1 ? 'Made-up trainer from outside' : $lead->name, 'made_by' => $owner->id]);
            }
        }

        foreach ([['doctor', $owner, 'Made-up example: I was there for two operations of the practice.'], ['nurse', $lead, 'Made-up example: the team asked for paper in each room, and it is there.']] as [$kind, $who, $words]) {
            StartSign::create(['department' => 'theatre', 'kind' => $kind, 'print' => $this->states->print('theatre'), 'words' => $words, 'name' => $who->name, 'made_by' => $who->id]);
        }

        $old(new StartLife(['department' => 'theatre', 'state' => 'live', 'made_by' => $owner->id]), 6);

        foreach ([[6, 'Made-up example: a slow morning, but nobody was in a hurry.', true, 'Made-up example: the label of a sample came out at the wrong desk', 'Made-up example: each room has its own printer now, and we tried it three times.'], [4, 'Made-up example: better. The first operation began in time.', false, 'Made-up example: the tablet in room 2 is empty at noon', null], [1, 'Made-up example: the team asks less. Two questions were about the count.', false, 'Made-up example: a short lesson about the count for new people', null]] as [$ago, $words, $serious, $point, $done]) {
            $key = (string) str()->uuid();
            $old(new StartTalk(['id' => $key, 'department' => 'theatre', 'day' => $today->copy()->subDays($ago)->toDateString(), 'words' => $words, 'made_by' => $ago === 4 ? $owner->id : $lead->id]), $ago);
            $old(new StartPoint(['department' => 'theatre', 'talk_id' => $key, 'serious' => $serious, 'words' => $point, 'done_at' => $done === null ? null : now()->subDays($ago - 1), 'done_by' => $done === null ? null : $lead->id, 'done_words' => $done, 'made_by' => $lead->id]), $ago);
        }

        $this->states->keep($centre);
    }
}
