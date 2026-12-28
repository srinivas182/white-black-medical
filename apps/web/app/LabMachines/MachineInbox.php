<?php

declare(strict_types=1);

namespace App\LabMachines;

use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Lab\LabBench;
use App\Lab\LabMachine;
use App\Lab\LabResultLine;
use App\Lab\LabWork;
use App\Lab\MachineDesk;
use App\Lab\ValueReader;
use App\Refusal;
use Illuminate\Validation\ValidationException;

/**
 * A person looks at what a machine says. Confirmed values go the same way as typed ones: a second person still releases them.
 */
final readonly class MachineInbox
{
    public function __construct(private LinkRules $rules, private LabBench $bench, private MachineDesk $machines, private LinkDesk $links, private ActivityLog $log) {}

    /**
     * What stands against it now. Some reasons only come up while it waits.
     *
     * @param  int  $same  How many wait for the same test
     * @return list<string>
     */
    public function reasons(MachineSay $say, ?LabWork $work, int $same): array
    {
        $late = $work !== null && ($work->state !== 'todo' || $work->released_id !== null);

        return [...$say->reasons, ...($late ? ['late'] : []), ...($same > 1 && ! $late ? ['twice'] : [])];
    }

    /**
     * @param  ?array<string, mixed>  $typed  Null: just as the machine said it
     * @param  bool  $looked  The person has looked at everything that stands against it
     * @param  bool  $sure  A value that is hardly possible was looked at again
     */
    public function take(MachineSay $say, ?array $typed, bool $looked, bool $sure, string $words, StaffMember $me, ?int $seen = null): LabWork
    {
        $now = $this->waiting($say, 'result');
        $work = $now->work_id === null ? null : LabWork::query()->lockForUpdate()->findOrFail($now->work_id);
        $reasons = $this->reasons($now, $work, MachineSay::query()->where(['work_id' => $now->work_id, 'state' => 'wait'])->count());

        // Typed by a person instead: then what the machine wrote is only something to compare with.
        if ($work === null || $this->rules->isHard($reasons)) {
            $hard = array_values(array_filter($reasons, fn (string $r): bool => $this->rules->reasons[$r]['hard']))[0] ?? 'sample';

            throw new Refusal("{$this->rules->reasons[$hard]['words']}. {$this->rules->reasons[$hard]['next']}");
        }

        $reasons !== [] && ! $looked && throw ValidationException::withMessages(['looked' => 'Look at what stands above, then tick the box.']);
        $says = array_column($now->said['rows'], 'value', 'key');
        $typed === null && in_array('part', $reasons, true) && throw new Refusal('Not every value has come. Open it and type what is missing.');
        $values = $typed ?? $says;
        $work = $this->bench->type($work, $values, $words, '', $sure, $seen ?? $work->version, $me);
        $tidy = fn (mixed $v): string => str_replace([',', ' '], ['.', ''], is_string($v) ? $v : '');
        $changed = array_filter($says, fn (string $v, string $k): bool => $tidy($values[$k] ?? '') !== $tidy($v), ARRAY_FILTER_USE_BOTH) !== [];
        $now->update(['state' => 'taken', 'result_id' => $work->result_id, 'changed' => $changed, 'done_by' => $me->id, 'done_at' => now()]);
        MachineSay::query()->where(['work_id' => $work->id, 'state' => 'wait'])->update(['state' => 'old']);
        $name = LabMachine::query()->findOrFail($now->machine_id)->name;
        LabResultLine::create(['work_id' => $work->id, 'words' => "The values came from {$name} by themselves. ".($changed ? 'The person changed something before it counted' : 'The person confirmed them as they came').($reasons === [] ? '' : '. Looked at: '.mb_strtolower(implode(', ', array_map(fn (string $r): string => $this->rules->reasons[$r]['words'], $reasons)))), 'actor' => $me->name]);

        return $work;
    }

    /** It is not used, and the reason stands beside it. The message itself stays. */
    public function away(MachineSay $say, string $why, StaffMember $me): void
    {
        $now = $this->waiting($say, null);
        // A check can have come in several messages. They belong together.
        $ids = $now->kind === 'control' ? $this->controls(LabMachine::query()->findOrFail($now->machine_id))['says'] : [];
        $now->update(['state' => 'away', 'words' => $why, 'done_by' => $me->id, 'done_at' => now()]);
        $now->outside && $this->log->centre($me, 'lab.link.away', ['what' => LabMachine::query()->findOrFail($now->machine_id)->name]);
        MachineSay::query()->whereKey(array_diff($ids, [$now->id]))->update(['state' => 'away', 'done_by' => $me->id, 'done_at' => now()]);
        $now->work_id === null || LabResultLine::create(['work_id' => $now->work_id, 'words' => "What the machine sent was put away: {$why}", 'actor' => $me->name]);
    }

    public function again(MachineSay $say): void
    {
        $now = $this->waiting($say, null);
        $link = MachineLink::query()->where('machine_id', $now->machine_id)->firstOrFail();
        $this->links->again(MachineMessage::query()->findOrFail($now->message_id), $link);
    }

    /**
     * The control as the machine sent it. The person makes the check of it.
     *
     * @return array{ok: bool, back: int, again: int}
     */
    public function check(LabMachine $machine, string $words, bool $looked, StaffMember $me): array
    {
        $c = $this->controls($machine, true);
        $c['says'] === [] && throw new Refusal('There is no control to look at. Look at the list again.');
        $c['hard'] === '' || throw new Refusal("{$this->rules->reasons[$c['hard']]['words']}. {$this->rules->reasons[$c['hard']]['next']}");
        $c['missing'] === [] || throw new Refusal('Still missing: '.implode(', ', $c['missing']).'. Wait for the machine, or type the whole check by hand.');
        $c['soft'] && ! $looked && throw ValidationException::withMessages(['looked' => 'Look at what stands above, then tick the box.']);
        $done = $this->machines->check($machine, $c['values'], $words, $me);
        MachineSay::query()->whereKey($c['says'])->update(['state' => 'taken', 'done_by' => $me->id, 'done_at' => now()]);

        return $done;
    }

    /**
     * Levels can come in several messages. The newest one of each level counts, but one outside the limits is never passed over.
     *
     * @return array{says: list<string>, values: array<string, string>, missing: list<string>, hard: string, soft: bool, outside: bool}
     */
    public function controls(LabMachine $machine, bool $lock = false): array
    {
        $says = MachineSay::query()->where(['machine_id' => $machine->id, 'kind' => 'control', 'state' => 'wait'])->when($lock, fn ($q) => $q->lockForUpdate())->orderBy('created_at')->orderBy('id')->get();
        $values = $why = $later = [];
        $hard = '';
        $limits = array_column($machine->levels, null, 'key');
        $bad = function (string $key, string $value) use ($limits): bool {
            $n = ValueReader::number($value);

            return $n !== null && isset($limits[$key]) && ($n < (float) $limits[$key]['low'] || $n > (float) $limits[$key]['high']);
        };

        foreach ($says as $s) {
            $s->said['rows'] === [] && $hard = $hard === '' ? ($s->reasons[0] ?? 'level') : $hard;

            foreach ($s->said['rows'] as $r) {
                if ($r['key'] === '') {
                    $hard = $r['why'];

                    continue;
                }

                // Measured again until it fits does not count. What was outside is looked at first, and the newer one waits.
                if (isset($values[$r['key']]) && $bad($r['key'], $values[$r['key']])) {
                    $later[] = $s->id;

                    continue;
                }

                [$values[$r['key']], $why[$r['key']]] = [$r['value'], $r['why']];
            }
        }

        foreach ($why as $w) {
            $w !== '' && $this->rules->reasons[$w]['hard'] && $hard = $w;
        }

        return [
            'says' => array_values(array_diff($says->pluck('id')->all(), $later)), 'values' => $values, 'missing' => array_column(array_filter($machine->levels, fn (array $l): bool => ! isset($values[$l['key']])), 'name'), 'hard' => $hard,
            'soft' => in_array('flag', $why, true) || $says->contains(fn (MachineSay $s): bool => in_array('cut', $s->reasons, true)), 'outside' => $says->contains('outside', true),
        ];
    }

    private function waiting(MachineSay $say, ?string $kind): MachineSay
    {
        $now = MachineSay::query()->lockForUpdate()->findOrFail($say->id);
        $now->state === 'wait' && ($kind === null || $now->kind === $kind) || throw new Refusal('Somebody has looked at this already. Look at the list again.');

        return $now;
    }
}
