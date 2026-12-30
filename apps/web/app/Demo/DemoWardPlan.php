<?php

declare(strict_types=1);

namespace App\Demo;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Updates\Update;
use App\Updates\Updates;
use App\WardPlan\Champion;
use App\WardPlan\PlanSign;
use App\WardPlan\ReadyTick;
use App\WardPlan\WardDate;
use App\WardPlan\WardLife;
use App\WardPlan\WardPlanDesk;
use App\WardPlan\WardPlanRules;
use App\WardPlan\WardPlanSums;
use App\WardPlan\WardQuestion;
use App\WardPlan\WardStates;
use App\Wards\Ward;
use App\Wards\WardShift;
use Illuminate\Support\Facades\DB;

/** A hospital that goes ward by ward. Everything is invented: no hospital has decided any of it. */
final readonly class DemoWardPlan
{
    public function __construct(private Updates $updates, private WardPlanDesk $desk, private WardStates $states, private WardPlanSums $sums) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => WardPlanRules::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();

        foreach (['Mothers', 'Children'] as $name) {
            Ward::query()->where('name', $name)->exists() || Ward::create(['name' => $name]);
        }

        $wards = Ward::query()->where('active', true)->orderBy('name')->get();
        $team = StaffMember::query()->where('status', 'active')->orderBy('id')->get();
        $nurses = $team->filter(fn (StaffMember $m): bool => $m->id !== $owner->id && $m->may(Ability::LeadPilotAsNurse))->values();
        $lead = $nurses->firstWhere('name', 'Sister Grace Moloi') ?? $nurses->first();
        $shifts = WardShift::query()->where('active', true)->orderBy('starts')->get()->values();
        [$first, $second, $third] = [$wards->firstWhere('name', 'Ward A'), $wards->firstWhere('name', 'Ward B'), $wards->firstWhere('name', 'Mothers')];

        if ($lead === null || $first === null || $second === null || $third === null) {
            return;
        }

        $this->desk->list(array_map(fn (string $w): array => ['key' => null, 'words' => $w], ['Made-up example: everybody has practised, day and night', 'Made-up example: four tablets with chargers', 'Made-up example: the paper for a failure lies ready', 'Made-up example: champions have no own patients on the first days']), $centre, $owner);
        $keys = array_column(WardStates::list(), 'key');
        $today = $country->today();
        $date = function (string $ward, int $in, ?string $why, int $ago) use ($today, $owner, $lead): void {
            $d = new WardDate(['ward_id' => $ward, 'goes_on' => $today->copy()->addDays($in)->toDateString(), 'doctor_id' => $owner->id, 'nurse_id' => $lead->id, 'why' => $why, 'key' => (string) str()->uuid(), 'made_by' => $owner->id]);
            $d->created_at = now()->subDays($ago);
            $d->save();
        };
        $tick = function (string $ward, int $many) use ($keys, $lead): void {
            foreach (array_slice($keys, 0, $many) as $key) {
                ReadyTick::create(['ward_id' => $ward, 'ready' => $key, 'done' => true, 'made_by' => $lead->id]);
            }
        };

        // The first ward works with it since three weeks.
        $date($first->id, -21, null, 40);
        $tick($first->id, 4);
        PlanSign::create(['ward_id' => $first->id, 'kind' => 'doctor', 'print' => $this->states->print($first->id), 'words' => 'Made-up example: I was there on two mornings.', 'name' => $owner->name, 'made_by' => $owner->id]);
        PlanSign::create(['ward_id' => $first->id, 'kind' => 'nurse', 'print' => $this->states->print($first->id), 'words' => 'Made-up example: the night has practised too.', 'name' => $lead->name, 'made_by' => $lead->id]);
        $life = new WardLife(['ward_id' => $first->id, 'live' => true, 'made_by' => $owner->id]);
        $life->created_at = now()->subDays(21);
        $life->save();
        $date($second->id, 5, null, 20);
        $date($second->id, 12, 'Made-up example: two champions are on leave in that week', 6);
        $tick($second->id, 3);
        $date($third->id, 33, null, 3);
        $tick($third->id, 1);

        foreach ($shifts as $i => $shift) {
            foreach ([[$first->id, $nurses[$i % max(1, $nurses->count())] ?? $lead], [$second->id, $i === 0 ? $lead : null]] as [$ward, $who]) {
                $who === null || Champion::create(['ward_id' => $ward, 'shift_id' => $shift->id, 'staff_member_id' => $who->id, 'made_by' => $owner->id, 'agreed_at' => now()->subDays(9)]);
            }
        }

        $shifts->isEmpty() || Champion::create(['ward_id' => $third->id, 'shift_id' => $shifts[0]->id, 'staff_member_id' => $owner->id, 'made_by' => $lead->id]);

        foreach ([
            [$first->id, 'Made-up example: how do I hand over when the next nurse is late?', 'Made-up example: begin the handover and leave it open. The next one says yes later, and until then you are named.', 16, 3],
            [$first->id, 'Made-up example: the band does not scan. What now?', 'Made-up example: clean the band, then try once more. After that print a new one at the desk, and read name and birth date aloud.', 12, 1],
            [$first->id, 'Made-up example: where do I see who comes tonight?', 'Made-up example: under Beds, Who comes. The bed manager writes it there.', 7, 20],
            [$second->id, 'Made-up example: do we write on paper too in the first week?', null, 1, 0],
        ] as [$ward, $words, $answer, $days, $hours]) {
            $at = now()->subDays($days);
            $q = new WardQuestion(['ward_id' => $ward, 'words' => $words, 'key' => (string) str()->uuid(), 'made_by' => $lead->id, 'answer' => $answer, 'answered_by' => $answer === null ? null : $owner->id, 'answered_at' => $answer === null ? null : $at->copy()->addHours($hours)]);
            $q->created_at = $at;
            $q->save();
        }

        $this->sums->keep($centre);
    }
}
