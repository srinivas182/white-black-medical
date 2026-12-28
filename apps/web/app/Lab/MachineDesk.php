<?php

declare(strict_types=1);

namespace App\Lab;

use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\LabMachines\LinkDesk;
use App\Refusal;
use Illuminate\Validation\ValidationException;

/** Is the machine right today? Without a good check nobody can type a result for it. */
final readonly class MachineDesk
{
    public function __construct(private ActivityLog $log, private LinkDesk $links) {}

    /** @param  array{name: string, hours: int, levels: list<array{key: ?string, name: string, unit: string, low: string, high: string}>, active: bool}  $said */
    public function save(?LabMachine $old, array $said, StaffMember $me): LabMachine
    {
        LabMachine::query()->whereRaw('lower(name) = ?', [mb_strtolower($said['name'])])->when($old !== null, fn ($q) => $q->whereKeyNot($old?->id))->exists() && throw ValidationException::withMessages(['name' => 'This machine is on the list already.']);
        $levels = [];

        foreach ($said['levels'] as $i => $l) {
            [$low, $high] = [ValueReader::number($l['low']), ValueReader::number($l['high'])];
            ($low === null || $high === null || $low >= $high) && throw ValidationException::withMessages(["levels.{$i}" => 'Copy both limits from the paper of the control. The first is the smaller one.']);
            $levels[] = ['key' => $l['key'] ?? (string) str()->uuid(), 'name' => $l['name'], 'unit' => $l['unit'], 'low' => str_replace(',', '.', $l['low']), 'high' => str_replace(',', '.', $l['high'])];
        }

        $machine = $old ?? new LabMachine;
        $changed = $old !== null && $old->levels != $levels;
        $machine->fill(['name' => $said['name'], 'hours' => $said['hours'], 'levels' => $levels, 'active' => $said['active']])->save();
        // A new control has new limits. The check of before says nothing about it.
        $changed && $this->last($machine)?->ok === true && LabMachineCheck::create(['machine_id' => $machine->id, 'kind' => 'closed', 'ok' => false, 'words' => 'New limits. It needs a check', 'done_by' => $me->id]);
        $this->log->centre($me, 'lab.setup', ['what' => $said['name']]);

        return $machine;
    }

    /**
     * @param  array<string, mixed>  $typed  By the key of the level
     * @return array{ok: bool, back: int, again: int} How many go back, and how many that are out need a second look
     */
    public function check(LabMachine $machine, array $typed, string $words, StaffMember $me): array
    {
        $now = LabMachine::query()->lockForUpdate()->findOrFail($machine->id);
        $now->active || throw new Refusal('This machine is not used any more.');
        $values = $wrong = [];

        foreach ($now->levels as $l) {
            $said = str_replace([',', ' '], ['.', ''], (string) ($typed[$l['key']] ?? ''));
            $n = ValueReader::number($said);
            $n === null && $wrong["values.{$l['key']}"] = "Type what the machine shows for {$l['name']}.";
            $values[] = [...$l, 'value' => $said, 'ok' => $n !== null && $n >= (float) $l['low'] && $n <= (float) $l['high']];
        }

        $wrong === [] || throw ValidationException::withMessages($wrong);
        $ok = ! in_array(false, array_column($values, 'ok'), true);
        ! $ok && mb_strlen($words) < 3 && throw ValidationException::withMessages(['words' => 'It is outside the limits. Write what you do about it, then save again.']);
        $good = $this->lastGood($now);
        $last = $this->last($now);
        // It was wrong already, and nobody could type a result since then.
        $known = $last === null || ($last->kind === 'check' && ! $last->ok);
        LabMachineCheck::create(['machine_id' => $now->id, 'kind' => 'check', 'ok' => $ok, 'values' => $values, 'words' => $words === '' ? null : $words, 'done_by' => $me->id]);
        $this->log->centre($me, $ok ? 'lab.good' : 'lab.bad', ['what' => $now->name]);

        return ['ok' => $ok, ...($ok || $known ? ['back' => 0, 'again' => 0] : $this->fallout($now, $good, $me))];
    }

    /** Somebody hears or sees that it is broken. */
    public function close(LabMachine $machine, string $why, StaffMember $me): void
    {
        $now = LabMachine::query()->lockForUpdate()->findOrFail($machine->id);
        LabMachineCheck::create(['machine_id' => $now->id, 'kind' => 'closed', 'ok' => false, 'words' => $why, 'done_by' => $me->id]);
        $this->log->centre($me, 'lab.bad', ['what' => $now->name]);
    }

    /** @return 'ready'|'due'|'bad'|'closed' */
    public function state(LabMachine $machine, ?LabMachineCheck $last): string
    {
        return match (true) {
            $last === null, $last->ok && $last->created_at->lte(now()->subHours($machine->hours)) => 'due',
            $last->ok => $this->links->isControlOutside($machine->id) ? 'bad' : 'ready',
            default => $last->kind === 'closed' ? 'closed' : 'bad',
        };
    }

    public function last(LabMachine $machine): ?LabMachineCheck
    {
        return LabMachineCheck::query()->where('machine_id', $machine->id)->orderByDesc('id')->first();
    }

    private function lastGood(LabMachine $machine): ?LabMachineCheck
    {
        return LabMachineCheck::query()->where(['machine_id' => $machine->id, 'ok' => true])->orderByDesc('id')->first();
    }

    /**
     * Nobody knows since when it is wrong. So everything since the last good check is in doubt.
     *
     * @return array{back: int, again: int}
     */
    private function fallout(LabMachine $machine, ?LabMachineCheck $good, StaffMember $me): array
    {
        $since = $good !== null ? $good->created_at : $machine->created_at;
        $typed = LabWork::query()->where(['machine_id' => $machine->id, 'state' => 'typed'])->lockForUpdate()->get();

        foreach ($typed as $w) {
            $w->update(['state' => 'todo']);
            LabResultLine::create(['work_id' => $w->id, 'words' => "The check of {$machine->name} failed. It has to be tested again", 'actor' => $me->name]);
        }

        // Asked by the version that counts, not by the one typed last.
        $out = LabWork::query()->where('doubt', false)->whereIn('released_id', LabResult::query()->where('machine_id', $machine->id)->where('created_at', '>=', $since)->select('id'))->lockForUpdate()->get();

        foreach ($out as $w) {
            $w->update(['doubt' => true]);
            LabResultLine::create(['work_id' => $w->id, 'words' => "The next check of {$machine->name} failed. Somebody has to look at this result again", 'actor' => $me->name]);
        }

        return ['back' => $typed->count(), 'again' => $out->count()];
    }
}
