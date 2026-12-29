<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Identity\Phone;
use App\Updates\Update;
use App\Updates\Updates;
use App\Wards\AccessDesk;
use App\Wards\DutyDesk;
use App\Wards\Stay;
use App\Wards\Ward;
use App\Wards\WardGate;
use App\Wards\WardOpening;
use App\Wards\WardShift;
use Illuminate\Support\Facades\DB;

/** A made-up rule who opens patients of which ward, and people who needed one of another ward. After DemoWards. */
final readonly class DemoAccess
{
    public function __construct(private Updates $updates, private Team $team, private DutyDesk $duties, private AccessDesk $desk) {}

    public function fill(Centre $centre, StaffMember $owner, Country $country, string $phone): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
        $row = Update::query()->firstOrNew(['key' => WardGate::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        $row->state === 'done' || $row->fill(['state' => 'running', 'first' => [...$row->first, $centre->id]])->save();
        $this->updates->forget();
        $nurse = $this->team->invite($phone === '' ? Phone::madeUp() : Phone::from($phone), 'Lerato Nkosi', ['ward-nurse'], $owner);
        $nurse->update(['status' => 'active']);
        $ward = Ward::query()->where('name', 'Ward A')->sole();

        // Whatever the clock says, one of these is now.
        foreach ([-1, 0] as $n) {
            foreach (WardShift::query()->orderBy('id')->get() as $shift) {
                $on = $country->today()->addDays($n)->toDateString();
                DutyDesk::hours($shift, $on, $country)[1]->isFuture() && $this->duties->plan($ward->id, $shift->id, $on, $nurse->id, false, $country, $owner);
            }
        }

        $this->desk->rule(true, 60, 60, 120, ['centre-owner', 'practice-manager', 'bed-manager', 'ward-manager', 'admissions-clerk', 'case-manager', 'ward-doctor', 'doctor-and-solo-gp'], 'Made-up example. A real rule needs your clinical lead and a lawyer.', $owner);
        $stays = Stay::query()->whereIn('state', ['in', 'gone'])->orderBy('id')->limit(6)->get();

        foreach (['Called for help on Ward B, the nurse there is with an emergency', 'Covers the break of a colleague', 'The family asks at our desk', 'Moved here, the board is not changed yet', 'I know this person', 'Helps with a transfer'] as $i => $why) {
            $stay = $stays[$i] ?? null;

            if ($stay === null) {
                break;
            }

            $of = new WardOpening(['patient_id' => $stay->patient_id, 'ward_id' => Ward::query()->where('name', $i % 2 === 0 ? 'Ward B' : 'Mothers')->value('id'), 'staff_member_id' => $nurse->id, 'why' => $why, 'until_at' => now()->subDays($i)->subHour()]);
            $of->created_at = now()->subDays($i)->subHours(3);
            $of->save();
            $i > 1 && $this->desk->look($of->id, $i !== 4, $i === 4 ? 'Made-up example. We talked about it, and the information officer knows.' : null, $owner);
        }
    }
}
