<?php

declare(strict_types=1);

namespace App\LocalLab;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Lab\LabPlace;
use App\Lab\LabTest;
use App\Lab\LabWork;
use Illuminate\Support\Carbon;

/** The page Names and other laboratories. */
final readonly class LocalLabPages
{
    /** @return array<string, mixed> */
    public function page(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $labs = LabPlace::query()->where('active', true)->orderBy('name')->get();
        $links = TestLink::now()->pluck('country_test_id', 'test_id');
        $names = CountryTest::inUse($centre->country)->get();
        $staff = StaffMember::query()->pluck('name', 'id');
        $time = fn (Carbon $at): string => $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
        $tests = LabTest::query()->whereIn('lab_id', $labs->modelKeys())->where('active', true)->orderBy('name')->get();
        $by = $names->mapWithKeys(fn (CountryTest $t): array => [$t->id => array_map(TestNames::plain(...), [$t->title, ...$t->names])]);
        $first = $country->today()->startOfWeek()->subWeeks(7);
        $files = OutsideFile::query()->latest()->limit(20)->get();
        $weeks = [];

        foreach (LabWork::query()->toBase()->where('outside', true)->where('came_at', '>=', $first->copy()->utc())->get(['came_at', 'first_out_at']) as $w) {
            $k = Carbon::parse($w->came_at)->setTimezone($country->timezone)->startOfWeek()->toDateString();
            $weeks[$k][$w->first_out_at === null ? 'open' : 'out'] = ($weeks[$k][$w->first_out_at === null ? 'open' : 'out'] ?? 0) + 1;
        }

        $days = array_map(fn (int $i): Carbon => $first->copy()->addWeeks($i), range(0, 7));

        return [
            'country' => $country->title, 'today' => $country->today()->toDateString(), 'month' => $country->today()->subMonth()->format('Y-m'),
            'may' => ['link' => $me->may(Ability::SetUpLab), 'read' => $me->may(Ability::TypeResults), 'month' => $me->may(Ability::KeepLab)],
            'names' => array_values($names->map(fn (CountryTest $t): array => ['id' => $t->id, 'title' => $t->title, 'names' => $t->names])->all()),
            'tests' => array_values($tests->map(function (LabTest $t) use ($labs, $links, $by): array {
                $lab = $labs->firstWhere('id', $t->lab_id);
                $said = TestNames::plain($t->name);

                return ['id' => $t->id, 'name' => $t->name, 'lab' => (string) $lab?->name, 'own' => $lab?->own === true, 'link' => $links[$t->id] ?? null, 'described' => ($t->parts ?? []) !== [],
                    // Only when the name is exactly one of them. A person still says yes.
                    'maybe' => isset($links[$t->id]) ? null : ($by->filter(fn (array $all): bool => in_array($said, $all, true))->keys()->first())];
            })->all()),
            'labs' => array_values($labs->where('own', false)->map(fn (LabPlace $l): array => ['id' => $l->id, 'name' => $l->name, 'parts' => array_values($tests->where('lab_id', $l->id)->flatMap(fn (LabTest $t): array => array_map(fn (array $p): array => ['key' => "{$t->id}:{$p['key']}", 'title' => count($t->parts ?? []) > 1 ? "{$t->name}: {$p['name']}" : $t->name, 'unit' => $p['unit']], $t->parts ?? []))->all())])->all()),
            'files' => array_values($files->map(fn (OutsideFile $f): array => ['id' => $f->id, 'lab' => (string) $labs->firstWhere('id', $f->lab_id)?->name, 'at' => $time($f->created_at), 'by' => (string) ($staff[$f->made_by] ?? ''), 'number' => $f->body['number'], 'signed' => $f->body['signed'], 'day' => $f->body['day'], 'taken' => $f->taken, 'same' => $f->same, 'look' => $f->look, 'rows' => $f->body['look']])->all()),
            'waits' => LabWork::query()->where('outside', true)->where('state', 'typed')->count(), 'missing' => LabWork::query()->where('outside', true)->where('state', 'todo')->whereNull('released_id')->count(),
            'weeks' => ['labels' => array_map(fn (Carbon $d): string => $d->format('j M'), $days), 'out' => array_map(fn (Carbon $d): int => $weeks[$d->toDateString()]['out'] ?? 0, $days), 'open' => array_map(fn (Carbon $d): int => $weeks[$d->toDateString()]['open'] ?? 0, $days)],
        ];
    }
}
