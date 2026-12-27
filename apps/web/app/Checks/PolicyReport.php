<?php

declare(strict_types=1);

namespace App\Checks;

use App\Access\Ability;
use App\Access\RoleBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\LabQuality\LabMethod;
use App\LabQuality\LabMethodRead;
use App\LabQuality\LabMethodVersion;
use App\LabQuality\MethodDesk;
use App\Look\Looks;
use App\Messages\Messenger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Policies of the centre: which version counts, who has to read it, and who has not. Kept like the methods of the laboratory.
 *
 * @phpstan-type Row array{id: string, name: string, roles: list<string>, number: ?int, until: ?string, days: ?int, draft: bool, must: list<string>, has: list<string>}
 */
final readonly class PolicyReport
{
    public function __construct(private RoleBook $roles, private ChecksRules $rules, private Messenger $messenger, private Looks $looks) {}

    /** How many this person still has to read, and for the lead how many wait for a second person. */
    public function waiting(Centre $centre, StaffMember $me): int
    {
        return count(array_filter($this->rows($centre), fn (array $r): bool => self::isMine($r, $me)));
    }

    /** @return array<string, mixed> */
    public function page(Centre $centre, StaffMember $me): array
    {
        $lead = $me->may(Ability::HandleSafety);
        $rows = $this->rows($centre);
        $shown = $lead ? $rows : array_values(array_filter($rows, fn (array $r): bool => $r['number'] !== null));

        return [
            'rows' => array_map(fn (array $r): array => [...array_diff_key($r, ['must' => 0, 'has' => 0]), 'roles' => array_map($this->roles->title(...), $r['roles']), 'read' => in_array($me->id, $r['has'], true), 'mustRead' => in_array($me->id, $r['must'], true), 'readers' => count(array_intersect($r['must'], $r['has'])), 'people' => count($r['must'])], $shown),
            'lead' => $lead, 'today' => Country::of($centre->country)->today()->toDateString(), 'allRoles' => $lead ? $this->choices() : [], 'missing' => $lead ? count($this->late($centre)) : 0,
        ];
    }

    /** @return array<string, mixed> The same shape as a method, so the same page shows it */
    public function one(LabMethod $policy, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $at = fn (Carbon $c): string => $c->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
        $names = StaffMember::query()->pluck('name', 'id');
        $versions = LabMethodVersion::query()->where('method_id', $policy->id)->orderByDesc('number')->get();
        [$current, $draft] = [$versions->firstWhere('state', 'current'), $versions->firstWhere('state', 'draft')];
        $reads = $current === null ? collect() : LabMethodRead::query()->where('version_id', $current->id)->get()->toBase()->keyBy('staff_member_id');
        $must = $this->must($policy, $this->people());
        $lead = $me->may(Ability::HandleSafety);
        $version = fn (LabMethodVersion $v): array => [
            'id' => $v->id, 'print' => $v->print(), 'number' => $v->number, 'words' => (string) $v->words, 'changed' => (string) $v->changed, 'pdf' => $v->pdf_bytes === null ? null : (int) ceil($v->pdf_bytes / 1024), 'state' => $v->state, 'by' => (string) $names->get($v->made_by), 'mine' => $v->made_by === $me->id,
            'approved' => $v->approved_at === null ? null : ['by' => (string) $names->get($v->approved_by ?? $v->made_by), 'at' => $at($v->approved_at)], 'until' => $v->valid_until, 'alone' => $v->alone,
        ];

        return [
            'id' => $policy->id, 'name' => $policy->name, 'active' => $policy->active, 'testIds' => $policy->roles, 'tests' => array_map($this->roles->title(...), $policy->roles),
            'current' => $current === null ? null : $version($current), 'draft' => $draft === null || ! $lead ? null : $version($draft), 'before' => $lead ? array_values($versions->where('state', 'old')->map($version)->all()) : [],
            'read' => $reads->has($me->id) ? $at($reads[$me->id]->created_at) : null, 'mustRead' => in_array($me->id, $must, true),
            // Names only for the lead.
            'people' => $lead ? array_map(fn (string $id): array => ['id' => $id, 'name' => (string) $names->get($id), 'at' => $reads->has($id) ? $at($reads[$id]->created_at) : null], $must) : null,
            'allTests' => $lead ? $this->choices() : [], 'keep' => $lead, 'today' => $country->today()->toDateString(), 'alone' => $lead && self::alone($me),
        ];
    }

    /** Asks who has not read, not more often than every few days. @return int How many were asked */
    public function nudge(Centre $centre, StaffMember $me): int
    {
        $asked = 0;

        foreach ($this->people()->whereIn('id', $this->late($centre)) as $person) {
            if ($person->id === $me->id || PolicyNudge::query()->where('staff_member_id', $person->id)->where('created_at', '>', now()->subDays($this->rules->number('remindDays')))->exists()) {
                continue;
            }

            PolicyNudge::create(['staff_member_id' => $person->id, 'by_id' => $me->id]);
            $this->messenger->toStaff('policy_read', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('centre.policies')], $person->phone);
            $asked++;
        }

        return $asked;
    }

    /** @return list<Row> */
    public function rows(Centre $centre): array
    {
        $today = Carbon::parse(Country::of($centre->country)->today()->toDateString());
        $policies = MethodDesk::of('policy')->where('active', true)->orderBy('name')->orderBy('id')->get();
        $versions = LabMethodVersion::query()->whereIn('method_id', $policies->modelKeys())->whereIn('state', ['draft', 'current'])->get(['id', 'centre_id', 'method_id', 'number', 'state', 'valid_until'])->groupBy('method_id');
        $reads = LabMethodRead::query()->whereIn('version_id', $versions->flatten()->where('state', 'current')->pluck('id')->all())->get()->groupBy('version_id');
        $people = $this->people();

        return array_values($policies->map(function (LabMethod $p) use ($versions, $reads, $people, $today): array {
            $current = $versions->get($p->id)?->firstWhere('state', 'current');

            return [
                'id' => $p->id, 'name' => $p->name, 'roles' => $p->roles, 'number' => $current?->number, 'until' => $current?->valid_until, 'days' => $current?->valid_until === null ? null : (int) $today->diffInDays(Carbon::parse($current->valid_until), false),
                'draft' => $versions->get($p->id)?->contains('state', 'draft') === true, 'must' => $this->must($p, $people),
                'has' => $current === null ? [] : array_values(($reads->get($current->id) ?? collect())->map(fn (LabMethodRead $r): string => $r->staff_member_id)->all()),
            ];
        })->all());
    }

    /** Nobody else here may approve a policy or look at a repair. */
    public static function alone(StaffMember $me): bool
    {
        return ! StaffMember::query()->where('status', 'active')->whereKeyNot($me->id)->get()->contains(fn (StaffMember $m): bool => $m->may(Ability::HandleSafety));
    }

    /** @param  Row  $r */
    private static function isMine(array $r, StaffMember $me): bool
    {
        return $r['number'] !== null && in_array($me->id, $r['must'], true) && ! in_array($me->id, $r['has'], true);
    }

    /** @return list<string> Who has not read something that counts */
    private function late(Centre $centre): array
    {
        return array_values(array_unique(array_merge(...array_map(fn (array $r): array => $r['number'] === null ? [] : array_values(array_diff($r['must'], $r['has'])), $this->rows($centre)))));
    }

    /**
     * @param  Collection<int, StaffMember>  $people
     * @return list<string>
     */
    private function must(LabMethod $p, Collection $people): array
    {
        return array_values($people->filter(fn (StaffMember $m): bool => $p->roles === [] || array_intersect($m->roles, $p->roles) !== [])->map(fn (StaffMember $m): string => $m->id)->all());
    }

    /** @return Collection<int, StaffMember> */
    private function people(): Collection
    {
        return StaffMember::query()->where('status', 'active')->orderBy('id')->get()->toBase();
    }

    /** @return list<array{id: string, name: string}> Only roles that somebody has here */
    private function choices(): array
    {
        return array_map(fn (string $r): array => ['id' => $r, 'name' => $this->roles->title($r)], array_values($this->people()->flatMap(fn (StaffMember $m): array => $m->roles)->unique()->sort()->all()));
    }
}
