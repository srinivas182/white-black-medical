<?php

declare(strict_types=1);

namespace App\Monitors;

use App\Centres\Centre;
use App\Tenancy\CentreContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;

/**
 * Where the small program beside the monitors rings. It can only put numbers in. It never gets a name or a number back, and there is nothing here that could steer a device.
 *
 * A number that belongs to nobody is not kept.
 *
 * @phpstan-type Reply array{status: int, body: array<string, mixed>}
 */
final readonly class MonitorDoor
{
    public function __construct(private CentreContext $context, private MonitorRules $rules) {}

    /**
     * @param  mixed  $now  What the clock of the device says at this moment
     * @return Reply
     */
    public function say(string $centreId, string $key, mixed $now, mixed $said): array
    {
        $no = ['status' => 401, 'body' => ['got' => false, 'why' => 'This key does not fit.']];
        $centre = Str::isUuid($centreId) && $key !== '' ? Centre::query()->find($centreId) : null;

        return $centre === null ? $no : $this->context->run($centre->id, function () use ($centre, $key, $now, $said, $no): array {
            // Two messages of one monitor at the same moment: the second one waits here.
            $monitor = app(MonitorDesk::class)->on($centre) ? Monitor::query()->where(['key_print' => hash('sha256', $key), 'state' => 'on'])->lockForUpdate()->first() : null;

            if ($monitor === null) {
                return $no;
            }

            $clock = $this->time($now);

            if ($clock === null || ! is_array($said) || ! array_is_list($said) || count($said) > $this->rules->number('mostSaid')) {
                return ['status' => 422, 'body' => ['got' => false, 'why' => "Send the clock of the device as \"now\", with its time zone, and at most {$this->rules->number('mostSaid')} moments as \"said\"."]];
            }

            // Both clocks at the same moment. What waited in the device gets the right time too.
            $drift = (int) round($clock->diffInMilliseconds(now()) / 1000);
            $strange = array_column($monitor->strange, null, 'code');
            $any = false;

            foreach ($said as $moment) {
                $told = is_array($moment) ? $this->time($moment['at'] ?? null) : null;
                $values = is_array($moment) ? $this->values($moment['rows'] ?? null, $monitor, $strange) : [];

                if ($told !== null && $values !== []) {
                    $any = true;
                    $this->keep($monitor, $told, $told->copy()->addSeconds($drift), $values);
                }
            }

            $monitor->update(['beat_at' => now(), 'drift' => max(-2_000_000_000, min(2_000_000_000, $drift)), 'strange' => array_slice(array_values($strange), 0, $this->rules->number('mostStrange')), ...($any ? ['last_at' => now()] : [])]);

            return ['status' => 200, 'body' => ['got' => true, 'every' => $this->rules->number('every')]];
        });
    }

    /** @param  array<string, array{0: string, 1: string}>  $values */
    private function keep(Monitor $monitor, Carbon $told, Carbon $at, array $values): void
    {
        if ($at->gt(now()->addSeconds(5)) || $at->lt(now()->subHours($this->rules->number('lateHours')))) {
            return;
        }

        $link = MonitorLink::query()->where('monitor_id', $monitor->id)->where('since', '<=', $at)->where(fn ($q) => $q->whereNull('till')->orWhere('till', '>=', $at))->orderByDesc('since')->first();

        // Nobody has said whose numbers these are. Then they are gone, and that is right.
        if ($link === null || ($link->till === null && $link->since->lt(now()->subHours($this->rules->number('mostHours'))))) {
            return;
        }

        MonitorNumber::query()->where(['link_id' => $link->id, 'told_at' => $told->format('Y-m-d H:i:s.vP')])->exists() || MonitorNumber::create(['case_id' => $link->case_id, 'link_id' => $link->id, 'told_at' => $told, 'at' => $at, 'values' => $values]);
    }

    /**
     * Only codes that a person has explained, only in the unit that was agreed. Nothing is guessed and nothing is converted.
     *
     * @param  array<string, array{code: string, unit: string, why: string}>  $strange
     * @return array<string, array{0: string, 1: string}>
     */
    private function values(mixed $rows, Monitor $monitor, array &$strange): array
    {
        $codes = array_column($monitor->codes, null, 'code');
        $out = [];

        foreach (is_array($rows) ? array_slice(array_values($rows), 0, $this->rules->number('mostRows')) : [] as $row) {
            $text = fn (string $k): string => is_array($row) && (is_string($row[$k] ?? null) || is_int($row[$k] ?? null) || is_float($row[$k] ?? null)) ? trim((string) $row[$k]) : '';
            [$code, $unit, $value] = [mb_substr($text('code'), 0, 60), mb_substr($text('unit'), 0, 20), $text('value')];
            $known = $codes[$code] ?? null;

            if ($code === '' || ($known !== null && $known['sign'] === '')) {
                continue;
            }

            if ($known === null || $known['unit'] !== $unit) {
                count($strange) < $this->rules->number('mostStrange') && $strange[$code] = ['code' => $code, 'unit' => $unit, 'why' => $known === null ? 'code' : 'unit'];

                continue;
            }

            // Three lines, or a word: the device measures nothing now. That is a gap, not a nought.
            preg_match('/^-?\d{1,4}(\.\d{1,2})?$/', $value) === 1 && $out[$known['sign']] = [$value, $unit];
        }

        return $out;
    }

    private function time(mixed $said): ?Carbon
    {
        if (! is_string($said) || preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(\.\d{1,6})?(Z|[+-]\d\d:\d\d)$/', $said) !== 1) {
            return null;
        }

        try {
            return Carbon::parse($said)->utc();
        } catch (Throwable) {
            return null;
        }
    }
}
