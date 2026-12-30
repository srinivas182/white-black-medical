<?php

declare(strict_types=1);

namespace App\Monitors;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Machines\CentreMachine;
use App\Refusal;
use App\Theatre\TheatreCase;
use App\Theatre\TheatreDesk;
use App\Updates\Updates;
use App\Wards\WardBook;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Numbers from monitors, for the record. We listen, and that is all.
 *
 * No alarm, no colour for good or bad, and no command to a device: what counts is the screen beside the patient.
 */
final readonly class MonitorDesk
{
    public const string UPDATE = 'monitors';

    public function __construct(private MonitorRules $rules, private TheatreDesk $theatre, private WardBook $book, private Updates $updates, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->theatre->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    /* ---------- The list of monitors ---------- */

    /** @param  array{name: string, place: string, serial: string, machine: ?string}  $said */
    public function save(?string $id, array $said, StaffMember $me): Monitor
    {
        return $this->book->alone(function () use ($id, $said, $me): Monitor {
            $said['machine'] === null || CentreMachine::query()->findOrFail($said['machine']);
            $new = ['name' => $said['name'], 'place' => $said['place'], 'serial' => $said['serial'], 'machine_id' => $said['machine'], 'set_by' => $me->id];
            $id === null && Monitor::query()->count() >= $this->rules->number('mostMonitors') && throw new Refusal('There are too many monitors on the list. Call the help.');
            // Two with the same name in one room: then somebody connects the wrong one.
            Monitor::query()->where('state', '<>', 'stopped')->when($id !== null, fn ($q) => $q->whereKeyNot($id))->whereRaw('lower(name) = lower(?) and lower(place) = lower(?)', [$said['name'], $said['place']])->exists() && throw ValidationException::withMessages(['name' => 'There is one with this name in this room. Give each its own name, and stick it on the device.']);
            $monitor = $id === null ? Monitor::create($new) : tap(Monitor::query()->findOrFail($id))->update($new);
            $this->log->centre($me, 'monitor.saved', ['what' => $monitor->name]);

            return $monitor;
        });
    }

    /** @param  list<array{code: string, sign: string, unit: string}>  $codes */
    public function codes(string $id, array $codes, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $codes, $me): void {
            $monitor = Monitor::query()->lockForUpdate()->findOrFail($id);
            $seen = $signs = [];

            foreach ($codes as $i => $c) {
                isset($seen[$c['code']]) && throw ValidationException::withMessages(["codes.{$i}" => 'This code stands on the list twice.']);
                $seen[$c['code']] = true;

                if ($c['sign'] === '') {
                    continue;
                }

                // A pulse from the heart lines and one from the finger can differ. One of them is ours.
                isset($signs[$c['sign']]) && throw ValidationException::withMessages(["codes.{$i}" => "\"{$this->rules->signs[$c['sign']]['title']}\" comes from another code already. Choose one."]);
                $signs[$c['sign']] = true;
                in_array($c['unit'], $this->rules->signs[$c['sign']]['units'], true) || throw ValidationException::withMessages(["codes.{$i}" => 'The unit has to be '.implode(' or ', $this->rules->signs[$c['sign']]['units']).'. Nothing is converted here. Set it on the monitor.']);
            }

            $monitor->update(['codes' => array_map(fn (array $c): array => [...$c, 'unit' => $c['sign'] === '' ? '' : $c['unit']], $codes), 'strange' => array_values(array_filter($monitor->strange, fn (array $s): bool => ! isset($seen[$s['code']]))), 'set_by' => $me->id]);
            $this->log->centre($me, 'monitor.codes', ['what' => $monitor->name]);
        });
    }

    /** @return string The new key. It is shown once. The old one stops now */
    public function key(string $id, StaffMember $me): string
    {
        $key = bin2hex(random_bytes(32));
        $monitor = Monitor::query()->findOrFail($id);
        $monitor->update(['state' => 'on', 'key_print' => hash('sha256', $key), 'key_at' => now(), 'beat_at' => null]);
        $this->log->centre($me, 'monitor.key', ['what' => $monitor->name]);

        return $key;
    }

    public function stop(string $id, StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            $monitor = Monitor::query()->findOrFail($id);
            $monitor->state === 'on' || throw new Refusal('This monitor does not send now.');
            MonitorLink::query()->where('monitor_id', $id)->whereNull('till')->get()->each(fn (MonitorLink $l) => $l->end('stopped', $me));
            $monitor->update(['state' => 'stopped', 'key_print' => null]);
            $this->log->centre($me, 'monitor.stop', ['what' => $monitor->name]);
        });
    }

    /** @return 'off'|'stopped'|'never'|'silent'|'codes'|'clock'|'on' */
    public function state(Monitor $m): string
    {
        return match (true) {
            $m->state !== 'on' => $m->state,
            $m->beat_at === null => 'never',
            $m->beat_at->lt(now()->subMinutes($this->rules->number('silent'))) => 'silent',
            array_filter($m->codes, fn (array $c): bool => $c['sign'] !== '') === [] => 'codes',
            abs($m->drift) > $this->rules->number('drift') => 'clock',
            default => 'on',
        };
    }

    /* ---------- With one patient ---------- */

    /** @param  bool  $over  It still stands at another operation, and that one is over */
    public function connect(string $caseId, string $monitorId, bool $over, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($caseId, $monitorId, $over, $key, $me): void {
            if (MonitorLink::query()->where('key', $key)->exists()) {
                return;
            }

            $case = $this->open($caseId);
            // The door waits for the same line. So no number falls between two patients.
            $monitor = Monitor::query()->lockForUpdate()->findOrFail($monitorId);
            $monitor->state === 'on' || throw new Refusal('This monitor does not send. Write by hand, and tell who looks after the monitors.');
            $there = MonitorLink::query()->where('monitor_id', $monitorId)->whereNull('till')->first();
            $there?->case_id === $caseId && throw new Refusal('This monitor is connected here already.');
            $there !== null && ! $over && throw new Refusal('This monitor still stands at another operation. Look at the name on the device. Is the other operation over? Then say so, and connect it here.');
            $there?->end('moved', $me);
            MonitorLink::create(['key' => $key, 'monitor_id' => $monitorId, 'case_id' => $caseId, 'since' => now(), 'made_by' => $me->id]);
            $this->log->centre($me, 'monitor.connected', ['what' => "{$monitor->name}, {$monitor->place}", 'person' => $case->name()], patientId: $case->file()?->id);
        });
    }

    /** Somebody looked at the screen of the monitor and at our page. No: then it belongs to somebody else, and nothing of it is shown. */
    public function same(string $caseId, string $linkId, bool $same, StaffMember $me): void
    {
        $this->book->alone(function () use ($caseId, $linkId, $same, $me): void {
            $link = $this->here($caseId, $linkId);
            $same ? $link->update(['sure_by' => $me->id, 'sure_at' => now()]) : $link->end('wrong', $me);
            $same || $this->log->centre($me, 'monitor.wrong', ['what' => Monitor::query()->findOrFail($link->monitor_id)->name]);
        });
    }

    public function end(string $caseId, string $linkId, StaffMember $me): void
    {
        $this->book->alone(fn () => $this->here($caseId, $linkId)->end('hand', $me));
    }

    /**
     * From the paper or from the screen, when nothing comes by itself.
     *
     * @param  array<string, string>  $values  Sign => value
     * @param  ?string  $at  Y-m-d H:i by the clock of the hospital. Null: now
     */
    public function type(string $caseId, array $values, string $carbon, ?string $at, string $key, Centre $centre, StaffMember $me): void
    {
        $this->book->alone(function () use ($caseId, $values, $carbon, $at, $key, $centre, $me): void {
            if (MonitorNumber::query()->where('key', $key)->exists()) {
                return;
            }

            $case = TheatreCase::query()->whereNull('off_at')->findOrFail($caseId);
            $when = $at === null ? now() : $this->when($at, $case, $centre);
            $out = [];

            foreach ($values as $sign => $value) {
                $rule = $this->rules->signs[$sign];
                $n = str_replace(',', '.', $value);
                (preg_match('/^\d{1,3}(\.\d{1,2})?$/', $n) === 1 && (float) $n >= $rule['low'] && (float) $n <= $rule['high']) || throw ValidationException::withMessages(["values.{$sign}" => "Look at this number again. {$rule['low']} to {$rule['high']}."]);
                $out[$sign] = [$n, $sign === 'carbon' ? $carbon : $rule['units'][0]];
            }

            $out === [] && throw ValidationException::withMessages(['values' => 'Type at least one number.']);
            isset($out['upper'], $out['lower']) && (float) $out['lower'][0] > (float) $out['upper'][0] && throw ValidationException::withMessages(['values.lower' => 'The lower one is higher than the upper one.']);
            MonitorNumber::create(['case_id' => $caseId, 'made_by' => $me->id, 'key' => $key, 'at' => $when, 'values' => $out]);
        });
    }

    /** Crossed out, with a reason. Nothing is deleted. */
    public function wrong(string $caseId, ?string $sign, string $since, string $till, string $words, string $key, Centre $centre, StaffMember $me): void
    {
        $this->book->alone(function () use ($caseId, $sign, $since, $till, $words, $key, $centre, $me): void {
            if (MonitorMark::query()->where('key', $key)->exists()) {
                return;
            }

            $case = TheatreCase::query()->whereNull('off_at')->findOrFail($caseId);
            [$a, $b] = [$this->when($since, $case, $centre), $this->when($till, $case, $centre)];
            $b->lt($a) && throw ValidationException::withMessages(['till' => 'The end has to come after the beginning.']);
            MonitorMark::create(['key' => $key, 'case_id' => $caseId, 'sign' => $sign, 'since' => $a, 'till' => $b->copy()->endOfMinute(), 'words' => $words, 'made_by' => $me->id]);
            $this->log->centre($me, 'monitor.crossed', ['what' => $sign === null ? 'all numbers' : $this->rules->signs[$sign]['title'], 'person' => $case->name()], patientId: $case->file()?->id);
        });
    }

    public function right(string $caseId, string $markId, StaffMember $me): void
    {
        $this->book->alone(function () use ($caseId, $markId, $me): void {
            $mark = MonitorMark::query()->where('case_id', $caseId)->findOrFail($markId);
            $mark->undone_at === null || throw new Refusal('A colleague has taken this back already.');
            $mark->update(['undone_by' => $me->id, 'undone_at' => now()]);
        });
    }

    private function when(string $at, TheatreCase $case, Centre $centre): Carbon
    {
        $when = Carbon::parse($at, Country::of($centre->country)->timezone)->utc();
        $when->isFuture() && throw new Refusal('This time has not come yet.');
        $when->lt(Carbon::parse($case->day)->subDay()) && throw new Refusal('This is before the day of the operation.');

        return $when;
    }

    private function open(string $id): TheatreCase
    {
        $case = TheatreCase::query()->with(['patient', 'arrival'])->whereNull('off_at')->findOrFail($id);
        $case->closed_at === null || throw new Refusal('The note is signed. No monitor is connected any more.');

        return $case;
    }

    private function here(string $caseId, string $linkId): MonitorLink
    {
        $link = MonitorLink::query()->where('case_id', $caseId)->findOrFail($linkId);
        $link->till === null || throw new Refusal('This monitor is not connected any more.');
        Monitor::query()->lockForUpdate()->findOrFail($link->monitor_id);

        return $link->refresh();
    }
}
