<?php

declare(strict_types=1);

namespace App\LabMachines;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Lab\LabMachine;
use App\Lab\LabTest;
use App\Refusal;
use App\Start\PracticeGate;
use App\Tenancy\CentreContext;
use App\Updates\Updates;
use Illuminate\Validation\ValidationException;

/** How a machine talks to us: written down by a person who has its manual. And its key. */
final readonly class LinkDesk
{
    public const string UPDATE = 'lab-machines';

    public function __construct(private LinkRules $rules, private MachineReader $reader, private Updates $updates, private ActivityLog $log, private PracticeGate $practice) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre) && ! $this->practice->isHere();
    }

    /**
     * @param  array{way: string, sample_at: string, columns: array<string, string>, plain: list<string>, quiet_hours: ?int}  $said
     */
    public function way(LabMachine $machine, array $said, StaffMember $me): MachineLink
    {
        $machine->active || throw new Refusal('This machine is not used any more.');

        if ($said['way'] === 'file') {
            $names = array_filter($said['columns'], fn (string $c): bool => $c !== '');
            count($names) === count(array_unique($names)) || throw ValidationException::withMessages(['columns' => 'Each column needs a heading of its own.']);
        }

        $link = $this->find($machine) ?? new MachineLink(['machine_id' => $machine->id, 'codes' => [], 'controls' => []]);
        $link->fill([...$said, 'set_by' => $me->id])->save();
        $this->log->centre($me, 'lab.link', ['what' => $machine->name]);

        return $link;
    }

    /**
     * @param  list<array{code: string, test: string, part: string, unit: string}>  $codes
     * @param  list<array{sample: string, code: string, level: string, unit: string}>  $controls
     * @return int How many old messages were read again
     */
    public function codes(MachineLink $link, array $codes, array $controls, StaffMember $me): int
    {
        $machine = LabMachine::query()->findOrFail($link->machine_id);
        $tests = LabTest::query()->where('machine_id', $machine->id)->get()->keyBy('id');
        $seen = $clean = [];

        foreach ($codes as $i => $c) {
            $part = $c['test'] === '' ? null : (array_column($tests->get($c['test'])->parts ?? [], null, 'key')[$c['part']] ?? null);
            $c['test'] !== '' && $part === null && throw ValidationException::withMessages(["codes.{$i}" => 'Choose the value of one of the tests that this machine does.']);
            // One code may go to two tests. But two codes for one value, or "not used" beside a test, cannot both be right.
            $slot = $c['test'] === '' ? "code:{$c['code']}" : "part:{$c['test']}:{$c['part']}";
            (isset($seen[$slot]) || ($c['test'] !== '' && isset($seen["code:{$c['code']}"]))) && throw ValidationException::withMessages(["codes.{$i}" => 'This stands on the list twice.']);
            $seen[$slot] = true;
            $clean[] = ['code' => $c['code'], 'test' => $c['test'], 'part' => $part === null ? '' : $c['part'], 'unit' => $c['unit'], 'ours' => (string) ($part['unit'] ?? '')];
        }

        $levels = array_column($machine->levels, 'key');
        $used = [];

        foreach ($controls as $i => $c) {
            in_array($c['level'], $levels, true) || throw ValidationException::withMessages(["controls.{$i}" => 'Choose one of the controls of this machine.']);
            (in_array($c['level'], $used, true) || in_array([$c['sample'], $c['code']], array_map(fn (array $x): array => [$x['sample'], $x['code']], array_slice($controls, 0, $i)), true)) && throw ValidationException::withMessages(["controls.{$i}" => 'This stands on the list twice.']);
            $used[] = $c['level'];
        }

        $link->update(['codes' => $clean, 'controls' => $controls, 'set_by' => $me->id]);
        $this->log->centre($me, 'lab.link', ['what' => $machine->name]);
        $messages = MachineSay::query()->where(['machine_id' => $machine->id, 'state' => 'wait'])->orderBy('created_at')->orderBy('id')->limit(200)->pluck('message_id')->unique();
        $messages->each(fn (string $id) => $this->again(MachineMessage::query()->findOrFail($id), $link));

        return $messages->count();
    }

    /** Read one message again, with what we know now. What a person has decided stays. */
    public function again(MachineMessage $message, MachineLink $link): void
    {
        MachineSay::query()->where(['message_id' => $message->id, 'state' => 'wait'])->update(['state' => 'old']);
        $this->reader->read($message, $link);
    }

    /** @return string The new key. It is shown once. The old one stops now */
    public function key(MachineLink $link, StaffMember $me): string
    {
        $key = bin2hex(random_bytes(32));
        $link->update(['state' => 'on', 'key_print' => hash('sha256', $key), 'key_at' => now(), 'beat_at' => null, 'queue' => 0, 'trouble' => null]);
        $this->log->centre($me, 'lab.link.key', ['what' => LabMachine::query()->findOrFail($link->machine_id)->name]);

        return $key;
    }

    public function stop(MachineLink $link, StaffMember $me): void
    {
        $link->state === 'on' || throw new Refusal('This machine does not send now.');
        $link->update(['state' => 'stopped', 'key_print' => null, 'queue' => 0, 'trouble' => null]);
        $this->log->centre($me, 'lab.link.stop', ['what' => LabMachine::query()->findOrFail($link->machine_id)->name]);
    }

    public function find(LabMachine $machine): ?MachineLink
    {
        return MachineLink::query()->where('machine_id', $machine->id)->first();
    }

    /** Its own control came back outside the limits, and nobody has looked at it yet. Until then the machine counts as not right. */
    public function isControlOutside(string $machineId): bool
    {
        return MachineSay::query()->where(['machine_id' => $machineId, 'kind' => 'control', 'state' => 'wait', 'outside' => true])->exists() && $this->on(Centre::query()->findOrFail(app(CentreContext::class)->requireCentreId()));
    }

    /** @return 'off'|'stopped'|'never'|'silent'|'trouble'|'quiet'|'on' */
    public function state(MachineLink $link): string
    {
        return match (true) {
            $link->state !== 'on' => $link->state === 'stopped' ? 'stopped' : 'off',
            $link->beat_at === null => 'never',
            $link->beat_at->lt(now()->subMinutes($this->rules->silentMinutes)) => 'silent',
            (string) $link->trouble !== '' => 'trouble',
            $link->quiet_hours !== null && ($link->last_at ?? $link->key_at)?->lt(now()->subHours($link->quiet_hours)) === true => 'quiet',
            default => 'on',
        };
    }
}
