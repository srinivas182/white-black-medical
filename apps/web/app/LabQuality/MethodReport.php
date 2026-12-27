<?php

declare(strict_types=1);

namespace App\LabQuality;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Lab\LabResult;
use App\Lab\LabTest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Who has to read what, and who has not. Nothing here stops anybody from working: it is shown, and people decide. */
final readonly class MethodReport
{
    private const array ROLES = ['lab-technologist', 'pathologist', 'laboratory-quality-lead', 'lab-or-imaging-manager'];

    public function __construct(private LabQualityRules $rules) {}

    /** @return array<string, mixed> */
    public function page(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $rows = $this->rows($centre);
        $tests = LabTest::query()->where('active', true)->whereNotNull('parts')->orderBy('name')->get(['id', 'centre_id', 'name']);
        $covered = array_merge(...array_column($rows, 'testIds'));

        return [
            'rows' => array_map(fn (array $r): array => [...array_diff_key($r, ['must' => 0, 'has' => 0]), 'read' => in_array($me->id, $r['has'], true), 'mustRead' => in_array($me->id, $r['must'], true), 'readers' => count(array_intersect($r['must'], $r['has'])), 'people' => count($r['must'])], $rows),
            'tests' => array_values($tests->map(fn (LabTest $t): array => ['id' => $t->id, 'name' => $t->name])->all()), 'without' => array_values($tests->whereNotIn('id', $covered)->pluck('name')->all()),
            'keep' => $me->may(Ability::KeepLab), 'today' => $country->today()->toDateString(),
        ];
    }

    /** @return array<string, mixed> */
    public function one(LabMethod $method, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = StaffMember::query()->pluck('name', 'id');
        $versions = LabMethodVersion::query()->where('method_id', $method->id)->orderByDesc('number')->get();
        $current = $versions->firstWhere('state', 'current');
        $draft = $versions->firstWhere('state', 'draft');
        $reads = $current === null ? new Collection : LabMethodRead::query()->where('version_id', $current->id)->get()->toBase()->keyBy('staff_member_id');
        $must = $this->must($method, $this->people(), $this->did());
        $keep = $me->may(Ability::KeepLab);
        $version = fn (LabMethodVersion $v): array => [
            'id' => $v->id, 'print' => $v->print(), 'number' => $v->number, 'words' => (string) $v->words, 'changed' => (string) $v->changed, 'pdf' => $v->pdf_bytes === null ? null : (int) ceil($v->pdf_bytes / 1024), 'state' => $v->state, 'by' => (string) $names->get($v->made_by), 'mine' => $v->made_by === $me->id,
            'approved' => $v->approved_at === null ? null : ['by' => (string) $names->get($v->approved_by), 'at' => $this->at($v->approved_at, $centre)], 'until' => $v->valid_until,
        ];

        return [
            'id' => $method->id, 'name' => $method->name, 'active' => $method->active, 'testIds' => $method->test_ids, 'tests' => array_values(LabTest::query()->whereKey($method->test_ids)->orderBy('name')->pluck('name')->all()),
            'current' => $current === null ? null : $version($current), 'draft' => $draft === null || ! $keep ? null : $version($draft), 'before' => array_values($versions->where('state', 'old')->map($version)->all()),
            'read' => $reads->has($me->id) ? $this->at($reads[$me->id]->created_at, $centre) : null, 'mustRead' => in_array($me->id, $must, true),
            // Names only for who looks after the laboratory.
            'people' => $keep ? array_map(fn (string $id): array => ['id' => $id, 'name' => (string) $names->get($id), 'at' => $reads->has($id) ? $this->at($reads[$id]->created_at, $centre) : null], $must) : null,
            'allTests' => $keep ? array_values(LabTest::query()->where('active', true)->orderBy('name')->get(['id', 'centre_id', 'name'])->map(fn (LabTest $t): array => ['id' => $t->id, 'name' => $t->name])->all()) : [],
            'keep' => $keep, 'today' => $country->today()->toDateString(),
        ];
    }

    /** @return int How many this person still has to read */
    public function unread(Centre $centre, StaffMember $me): int
    {
        return count(array_filter($this->rows($centre), fn (array $r): bool => $r['number'] !== null && in_array($me->id, $r['must'], true) && ! in_array($me->id, $r['has'], true)));
    }

    /**
     * Beside a test, for the person who does it now.
     *
     * @return list<array{id: string, name: string, number: int, read: bool, over: bool}>
     */
    public function forTest(string $test, Centre $centre, StaffMember $me): array
    {
        $rows = array_filter($this->rows($centre), fn (array $r): bool => $r['number'] !== null && in_array($test, $r['testIds'], true));

        return array_values(array_map(fn (array $r): array => ['id' => $r['id'], 'name' => $r['name'], 'number' => (int) $r['number'], 'read' => in_array($me->id, $r['has'], true), 'over' => $r['days'] !== null && $r['days'] < 0], $rows));
    }

    /** @return list<array{id: string, name: string, tests: list<string>, testIds: list<string>, number: ?int, until: ?string, days: ?int, draft: bool, must: list<string>, has: list<string>}> */
    public function rows(Centre $centre): array
    {
        $today = Carbon::parse(Country::of($centre->country)->today()->toDateString());
        $methods = LabMethod::query()->where('active', true)->orderBy('name')->get();
        $versions = LabMethodVersion::query()->whereIn('method_id', $methods->pluck('id')->all())->whereIn('state', ['draft', 'current'])->get(['id', 'centre_id', 'method_id', 'number', 'state', 'valid_until'])->groupBy('method_id');
        $reads = LabMethodRead::query()->whereIn('version_id', $versions->flatten()->where('state', 'current')->pluck('id')->all())->get()->groupBy('version_id');
        $names = LabTest::query()->pluck('name', 'id');
        [$people, $did] = [$this->people(), $this->did()];

        return array_values($methods->map(function (LabMethod $m) use ($versions, $reads, $names, $people, $did, $today): array {
            $current = $versions->get($m->id)?->firstWhere('state', 'current');

            return [
                'id' => $m->id, 'name' => $m->name, 'tests' => array_values(array_filter(array_map(fn (string $t): string => (string) $names->get($t, ''), $m->test_ids))), 'testIds' => $m->test_ids, 'number' => $current?->number, 'until' => $current?->valid_until,
                'days' => $current?->valid_until === null ? null : (int) $today->diffInDays(Carbon::parse($current->valid_until), false), 'draft' => $versions->get($m->id)?->contains('state', 'draft') === true, 'must' => $this->must($m, $people, $did),
                'has' => $current === null ? [] : array_values(($reads->get($current->id) ?? new Collection)->pluck('staff_member_id')->map(fn (mixed $id): string => (string) $id)->all()),
            ];
        })->all());
    }

    /** @return Collection<int, StaffMember> */
    private function people(): Collection
    {
        return StaffMember::query()->where('status', 'active')->orderBy('id')->get()->toBase();
    }

    /** @return array<string, array<string, true>> Who typed which test in the last 90 days */
    private function did(): array
    {
        $found = [];

        foreach (LabResult::query()->toBase()->join('lab_works as w', 'w.id', '=', 'lab_results.work_id')->where('lab_results.created_at', '>=', now()->subDays($this->rules->number('didDays')))->distinct()->get(['lab_results.typed_by', 'w.test_id']) as $row) {
            $found[(string) $row->typed_by][(string) $row->test_id] = true;
        }

        return $found;
    }

    /**
     * Everybody with a role in the laboratory, and whoever typed this test in the last 90 days.
     *
     * @param  Collection<int, StaffMember>  $people
     * @param  array<string, array<string, true>>  $did
     * @return list<string>
     */
    private function must(LabMethod $m, Collection $people, array $did): array
    {
        return array_values($people->filter(fn (StaffMember $p): bool => array_intersect($p->roles, self::ROLES) !== [] || array_intersect_key(array_flip($m->test_ids), $did[$p->id] ?? []) !== [])->map(fn (StaffMember $p): string => $p->id)->all());
    }

    private function at(Carbon $at, Centre $centre): string
    {
        return $at->copy()->setTimezone(Country::of($centre->country)->timezone)->format('Y-m-d H:i');
    }
}
