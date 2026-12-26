<?php

declare(strict_types=1);

namespace App\Lab;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Refusal;
use Illuminate\Validation\ValidationException;

/** Which laboratories a centre works with, and what their handbook says about each test. */
final readonly class LabSetup
{
    public function __construct(private ActivityLog $log) {}

    public function place(?LabPlace $old, string $name, bool $own, string $phone, bool $active, StaffMember $me): LabPlace
    {
        LabPlace::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->when($old !== null, fn ($q) => $q->whereKeyNot($old?->id))->exists() && throw ValidationException::withMessages(['name' => 'This laboratory is on the list already.']);
        $old !== null && $old->own !== $own && LabSample::query()->where('lab_id', $old->id)->exists() && throw new Refusal('There are samples of this laboratory already. Add a new one instead.');
        $place = $old ?? new LabPlace;
        $place->fill(['name' => $name, 'own' => $own, 'phone' => $phone, 'active' => $active])->save();
        $this->log->centre($me, 'lab.setup', ['what' => $name]);

        return $place;
    }

    /**
     * @param  list<array<string, mixed>>  $parts  What a result looks like. The ranges come from the laboratory itself
     * @param  ?array{signer: string, grouped: bool}  $signing  Who signs, and if several may be signed together. Null: leave it
     */
    public function parts(LabTest $test, array $parts, ?int $minutes, ?string $machine, Country $country, StaffMember $me, ?array $signing = null): void
    {
        $machine === null || LabMachine::query()->where('active', true)->findOrFail($machine);
        ($signing['signer'] ?? '') === 'pathologist' && ! StaffMember::query()->where('status', 'active')->get()->contains(fn (StaffMember $m): bool => $m->may(Ability::SignResults)) && throw ValidationException::withMessages(['signer' => 'Nobody here is a pathologist yet. Add one under Team first.']);
        $n = fn (mixed $v): string => str_replace(',', '.', (string) $v);
        $clean = [];

        foreach ($parts as $i => $p) {
            $p['kind'] === 'pick' && count($p['words'] ?? []) < 2 && throw ValidationException::withMessages(["parts.{$i}.words" => 'Write at least two words to choose from.']);
            $ranges = [];

            foreach ($p['kind'] === 'number' ? $p['ranges'] ?? [] : [] as $k => $r) {
                $row = ['sex' => $r['sex'], 'from' => (int) ($r['from'] ?? 0), 'to' => isset($r['to']) ? (int) $r['to'] : null, 'low' => $n($r['low'] ?? ''), 'high' => $n($r['high'] ?? ''), 'callLow' => $n($r['callLow'] ?? ''), 'callHigh' => $n($r['callHigh'] ?? '')];
                $line = array_map(floatval(...), array_values(array_filter([$row['callLow'], $row['low'], $row['high'], $row['callHigh']], fn (string $v): bool => $v !== '')));
                $sorted = $line;
                sort($sorted);
                ($line === [] || $line !== $sorted || ($row['to'] !== null && $row['to'] < $row['from'])) && throw ValidationException::withMessages(["parts.{$i}.ranges.{$k}" => 'Look at this range again. The numbers have to go up: call below, normal from, normal to, call above.']);

                foreach ($ranges as $o) {
                    ($o['sex'] === 'any' || $row['sex'] === 'any' || $o['sex'] === $row['sex']) && $row['from'] <= ($o['to'] ?? 200) && $o['from'] <= ($row['to'] ?? 200) && throw ValidationException::withMessages(["parts.{$i}.ranges.{$k}" => 'Two ranges are for the same people. Then nobody knows which one counts.']);
                }

                $ranges[] = $row;
            }

            $clean[] = ['key' => $p['key'] ?? (string) str()->uuid(), 'name' => str($p['name'])->squish()->toString(), 'unit' => str($p['unit'] ?? '')->squish()->toString(), 'kind' => $p['kind'], 'words' => $p['kind'] === 'pick' ? array_values(array_map(fn (array $w): array => ['word' => str($w['word'])->squish()->toString(), 'flag' => $w['flag'] ?? ''], $p['words'])) : [], 'ranges' => $ranges, 'least' => $n($p['least'] ?? ''), 'most' => $n($p['most'] ?? ''), 'jump' => $p['kind'] === 'number' ? (string) ($p['jump'] ?? '') : ''];
        }

        $test->update(['parts' => $clean, 'parts_by' => $me->id, 'parts_on' => $country->today()->toDateString(), 'ready_minutes' => $minutes, 'machine_id' => $machine, ...($signing ?? [])]);
        // What waits already goes to the right machine too.
        LabWork::query()->where('test_id', $test->id)->where('state', 'todo')->whereNull('released_id')->update(['machine_id' => $machine]);
        $this->log->centre($me, 'lab.setup', ['what' => $test->name]);
    }

    /** @param  array{lab_id: string, name: string, tube: string, keep: string, hours: ?int, prepare: string, alone: bool, active: bool, careful?: bool}  $said */
    public function test(?LabTest $old, array $said, Country $country, StaffMember $me): LabTest
    {
        LabPlace::query()->findOrFail($said['lab_id']);
        LabTest::query()->where('lab_id', $said['lab_id'])->whereRaw('lower(name) = ?', [mb_strtolower($said['name'])])->when($old !== null, fn ($q) => $q->whereKeyNot($old?->id))->exists() && throw ValidationException::withMessages(['name' => 'This laboratory has a test with this name already.']);
        $test = $old ?? new LabTest;
        // Orders keep what was true when somebody ordered.
        $test->fill([...$said, 'copied_by' => $me->id, 'copied_on' => $country->today()->toDateString()])->save();
        $this->log->centre($me, 'lab.setup', ['what' => $said['name']]);

        return $test;
    }
}
