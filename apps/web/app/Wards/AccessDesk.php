<?php

declare(strict_types=1);

namespace App\Wards;

use App\Access\Ability;
use App\Access\RoleBook;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Patient;
use App\Refusal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** The hospital writes who opens what, sees beforehand whom it meets, and looks at every "I need it now". */
final readonly class AccessDesk
{
    private const int PLAN_DAYS = 7;

    public function __construct(private RoleBook $roles, private ActivityLog $log) {}

    /** @param  list<string>  $always */
    public function rule(bool $on, int $before, int $after, int $open, array $always, string $words, StaffMember $me): void
    {
        $always = array_values(array_unique($always));
        $on && $always === [] && throw new Refusal('Choose at least one role that sees every ward. Else nobody can help when a plan is wrong.');
        WardAccessRule::create(['on' => $on, 'before_minutes' => $before, 'after_minutes' => $after, 'open_minutes' => $open, 'always' => $always, 'words' => $words, 'made_by' => $me->id]);
        $this->log->centre($me, $on ? 'ward.rule_on' : 'ward.rule_off', ['why' => $words]);
    }

    public function look(string $id, bool $right, ?string $words, StaffMember $me): void
    {
        // Openings cannot be changed, so also not locked. Two people who look at the same time stand in a line.
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ["ward:look:{$id}"]);
        $of = WardOpening::query()->findOrFail($id);
        $of->staff_member_id !== $me->id || throw new Refusal('Somebody else has to look at what you opened.');
        OpeningLook::query()->where('opening_id', $id)->exists() && throw new Refusal('Somebody has looked at it already.');
        $right || $words !== null || throw new Refusal('Write what you do about it.');
        OpeningLook::create(['opening_id' => $id, 'opened_by' => $of->staff_member_id, 'right' => $right, 'words' => $words, 'made_by' => $me->id]);
        $this->log->centre($me, $right ? 'ward.look_right' : 'ward.look_wrong', ['person' => (string) StaffMember::query()->whereKey($of->staff_member_id)->value('name')], patientId: $of->patient_id);
    }

    /** @return array<string, mixed> */
    public function page(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $rule = WardAccessRule::query()->orderByDesc('id')->first();
        $team = StaffMember::query()->where('status', 'active')->get();
        $names = StaffMember::query()->pluck('name', 'id');
        $planned = WardDuty::query()->whereNull('off_at')->where('until_at', '>', now())->where('from_at', '<', now()->addDays(self::PLAN_DAYS))->distinct()->pluck('staff_member_id')->flip();
        // Only people whose role opens a stay or a patient at all.
        $opens = $team->filter(fn (StaffMember $m): bool => $m->may(Ability::SeeStays) || $m->may(Ability::SeePatients));
        $roles = [];

        foreach ($opens as $m) {
            foreach ($m->roles as $r) {
                $roles[$r] = ['key' => $r, 'title' => $this->roles->title($r), 'people' => ($roles[$r]['people'] ?? 0) + 1, 'planned' => ($roles[$r]['planned'] ?? 0) + ($planned->has($m->id) ? 1 : 0)];
            }
        }

        usort($roles, fn (array $a, array $b): int => strcasecmp($a['title'], $b['title']));
        $since = $country->today()->subDays(13);
        $all = WardOpening::query()->where('created_at', '>=', now()->subDays(90))->orderByDesc('created_at')->orderByDesc('id')->limit(500)->get();
        $looks = OpeningLook::query()->whereIn('opening_id', $all->modelKeys())->get()->keyBy('opening_id');
        $wards = Ward::query()->pluck('name', 'id');
        $people = Patient::query()->withoutGlobalScope('real')->whereKey($all->pluck('patient_id')->unique())->get()->keyBy('id');
        $time = fn (Carbon $at): string => $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
        $rows = array_values($all->map(function (WardOpening $o) use ($looks, $wards, $people, $names, $time, $me): array {
            $look = $looks->get($o->id);

            return ['id' => $o->id, 'who' => (string) ($names[$o->staff_member_id] ?? ''), 'mine' => $o->staff_member_id === $me->id, 'patient' => $people[$o->patient_id]->name(), 'ward' => $o->ward_id === null ? null : $wards[$o->ward_id], 'why' => $o->why, 'at' => $time($o->created_at),
                'look' => $look === null ? null : ['right' => $look->right, 'words' => $look->words, 'by' => (string) ($names[$look->made_by] ?? ''), 'at' => $time($look->created_at)]];
        })->all());
        $days = array_map(fn (int $n): string => $since->copy()->addDays($n)->toDateString(), range(0, 13));
        $count = fn (string $day, ?bool $right): int => count(array_filter($rows, fn (array $r): bool => str_starts_with($r['at'], $day) && ($r['look']['right'] ?? null) === $right));

        return [
            'rule' => $rule === null ? null : ['on' => $rule->on, 'before' => $rule->before_minutes, 'after' => $rule->after_minutes, 'open' => $rule->open_minutes, 'always' => $rule->always, 'words' => $rule->words, 'by' => (string) ($names[$rule->made_by] ?? ''), 'at' => $time($rule->created_at)],
            'roles' => $roles, 'people' => array_values($opens->map(fn (StaffMember $m): array => ['name' => $m->name, 'roles' => $m->roles, 'planned' => $planned->has($m->id)])->sortBy(fn (array $p): string => mb_strtolower($p['name']))->all()),
            'rows' => $rows, 'chart' => ['labels' => array_map(fn (string $d): string => Carbon::parse($d)->format('j M'), $days), 'right' => array_map(fn (string $d): int => $count($d, true), $days), 'wrong' => array_map(fn (string $d): int => $count($d, false), $days), 'waits' => array_map(fn (string $d): int => $count($d, null), $days)],
            'can' => ['set' => $me->may(Ability::SetWardAccess), 'check' => $me->may(Ability::CheckOpenings), 'setup' => $me->may(Ability::SetUpWards)],
        ];
    }
}
