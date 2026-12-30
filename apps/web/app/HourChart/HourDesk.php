<?php

declare(strict_types=1);

namespace App\HourChart;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Refusal;
use App\Updates\Updates;
use App\Wards\Stay;
use App\Wards\WardBook;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Writes by the hour. An hour that nobody wrote stays empty, and the program never fills it. */
final readonly class HourDesk
{
    public const string UPDATE = 'hour-chart';

    public function __construct(private WardBook $book, private CloseRules $rules, private Updates $updates, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->book->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    public function begin(string $stayId, string $sheetId, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($stayId, $sheetId, $key, $me): void {
            $stay = Stay::query()->findOrFail($stayId);
            $stay->state === 'in' || throw new Refusal('This stay is over.');

            if (HourChart::query()->where('key', $key)->exists()) {
                return;
            }

            $sheet = CareSheet::query()->where('kind', 'hours')->whereNotNull('signed_at')->whereNull('off_at')->findOrFail($sheetId);
            HourChart::query()->where('stay_id', $stay->id)->whereNull('ended_at')->exists() && throw new Refusal('Somebody writes by the hour already.');
            HourChart::create(['stay_id' => $stay->id, 'sheet_id' => $sheet->id, 'key' => $key, 'began_by' => $me->id, 'began_at' => self::slot(now(), $sheet->hours()['every'])]);
            $this->log->centre($me, 'hours.begun', ['what' => $sheet->name], patientId: $stay->patient_id);
        });
    }

    public function end(string $stayId, StaffMember $me): void
    {
        $this->book->alone(function () use ($stayId, $me): void {
            $chart = $this->open($stayId);
            $chart->update(['ended_by' => $me->id, 'ended_at' => now()]);
            $this->log->centre($me, 'hours.ended', [], patientId: Stay::query()->findOrFail($stayId)->patient_id);
        });
    }

    /** The stay is over: nobody has to write any more. */
    public static function close(string $stayId, StaffMember $me): void
    {
        HourChart::query()->where('stay_id', $stayId)->whereNull('ended_at')->update(['ended_by' => $me->id, 'ended_at' => now()]);
    }

    /** @param  array<array-key, mixed>  $values */
    public function write(string $stayId, Carbon $hour, array $values, string $note, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($stayId, $hour, $values, $note, $key, $me): void {
            $chart = $this->open($stayId);

            if (HourLine::query()->where('key', $key)->exists()) {
                return;
            }

            $sheet = CareSheet::query()->findOrFail($chart->sheet_id)->hours();
            $hour = self::slot($hour, $sheet['every']);
            $hour->lte(now()) && $hour->gte($chart->began_at) && $hour->gte(now()->subHours($this->rules->number('typeBackHours'))) || throw ValidationException::withMessages(['hour' => 'Choose an hour of this chart that has begun already.']);
            HourLine::query()->where('chart_id', $chart->id)->where('hour', $hour)->exists() && throw new Refusal('Somebody has written this hour already. Look at it, and correct it when it is wrong.');
            $clean = $this->clean($sheet, $values);
            $clean === [] && $note === '' && throw ValidationException::withMessages(['values' => 'Write at least one line.']);
            HourLine::create(['chart_id' => $chart->id, 'key' => $key, 'hour' => $hour, 'body' => ['values' => $clean, 'note' => $note, 'why' => ''], 'staff_id' => $me->id]);
        });
    }

    /** @param  array<array-key, mixed>  $values */
    public function correct(string $stayId, string $lineId, array $values, string $note, string $why, string $key, StaffMember $me): void
    {
        $this->book->alone(function () use ($stayId, $lineId, $values, $note, $why, $key, $me): void {
            if (HourLine::query()->where('key', $key)->exists()) {
                return;
            }

            // Also after the chart has ended: what is wrong has to be put right.
            $line = HourLine::query()->whereIn('chart_id', HourChart::query()->where('stay_id', $stayId)->select('id'))->findOrFail($lineId);
            HourLine::query()->where('corrects_id', $line->id)->exists() && throw new Refusal('Somebody has corrected this line already. Look at the new one.');
            $sheet = CareSheet::query()->findOrFail(HourChart::query()->findOrFail($line->chart_id)->sheet_id)->hours();
            HourLine::create(['chart_id' => $line->chart_id, 'key' => $key, 'hour' => $line->hour, 'body' => ['values' => $this->clean($sheet, $values), 'note' => $note, 'why' => $why], 'corrects_id' => $line->id, 'staff_id' => $me->id]);
            $this->log->centre($me, 'hours.corrected', [], patientId: Stay::query()->findOrFail($stayId)->patient_id);
        });
    }

    /** The beginning of the time to which a moment belongs. */
    public static function slot(Carbon $at, int $every): Carbon
    {
        return Carbon::createFromTimestampUTC(intdiv($at->getTimestamp(), $every * 60) * $every * 60);
    }

    /**
     * Only what somebody really wrote. A number is a number, and nothing here knows if it is a good one.
     *
     * @param  array{every: int, lines: list<array{key: string, title: string, kind: string, unit: string}>}  $sheet
     * @param  array<array-key, mixed>  $values
     * @return array<string, string>
     */
    private function clean(array $sheet, array $values): array
    {
        [$out, $errors] = [[], []];

        foreach ($sheet['lines'] as $l) {
            $v = $values[$l['key']] ?? null;
            $v = is_scalar($v) ? str((string) $v)->squish()->toString() : '';

            if ($v === '') {
                continue;
            }

            if ($l['kind'] === 'words') {
                mb_strlen($v) <= 200 ? $out[$l['key']] = $v : $errors["values.{$l['key']}"] = 'Use at most 200 letters.';

                continue;
            }

            $n = str_replace(',', '.', $v);
            preg_match('/^-?\d{1,6}(\.\d{1,2})?$/', $n) === 1 && ($l['kind'] === 'number' || (float) $n >= 0) ? $out[$l['key']] = $n : $errors["values.{$l['key']}"] = $l['kind'] === 'number' ? 'Write a number.' : 'Write a number, 0 or more.';
        }

        $errors === [] || throw ValidationException::withMessages($errors);

        return $out;
    }

    private function open(string $stayId): HourChart
    {
        return HourChart::query()->where('stay_id', $stayId)->whereNull('ended_at')->first() ?? throw new Refusal('Nobody writes by the hour now.');
    }
}
