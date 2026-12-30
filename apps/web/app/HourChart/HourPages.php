<?php

declare(strict_types=1);

namespace App\HourChart;

use App\Access\Ability;
use App\Care\CareBook;
use App\Care\VitalSigns;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\LastDays\WordDesk;
use App\Patients\Patient;
use App\Specialists\SpecialistBook;
use App\Wards\ShiftPages;
use App\Wards\Stay;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The chart by the hour: what was written, what was not, and what was measured in between. */
final readonly class HourPages
{
    public function __construct(private CloseRules $rules, private ShiftPages $shift, private SpecialistBook $people, private WordDesk $words) {}

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $here = $this->shift->here($centre, $me)['stays'];
        $charts = HourChart::query()->whereIn('stay_id', $here->map(fn (array $s): string => $s['stay']->id)->all())->whereNull('ended_at')->get()->keyBy('stay_id');
        $sheets = CareSheet::query()->whereIn('id', $charts->pluck('sheet_id'))->get()->keyBy('id');
        $first = now()->subHours(11)->startOfHour();
        $lines = HourLine::query()->whereIn('chart_id', $charts->pluck('id'))->whereNull('corrects_id')->where('hour', '>=', now()->subDays(2))->orderBy('hour')->get(['id', 'chart_id', 'hour'])->toBase()->groupBy('chart_id');
        $rows = [];
        $bars = ['done' => array_fill(0, 12, 0), 'none' => array_fill(0, 12, 0)];

        foreach ($here as $s) {
            $chart = $charts->get($s['stay']->id);
            $sheet = $chart === null ? null : $sheets->get($chart->sheet_id);

            if ($chart === null || $sheet === null) {
                continue;
            }

            $every = $sheet->hours()['every'];
            $there = ($lines->get($chart->id) ?? new Collection)->map(fn (HourLine $l): int => $l->hour->getTimestamp())->flip();
            $missing = 0;

            foreach ($this->slots($chart, $every, $first) as $slot) {
                // The time that runs now is not missing yet.
                $done = $there->has($slot->getTimestamp());
                $over = $slot->copy()->addMinutes($every)->lte(now());
                $missing += $done || ! $over ? 0 : 1;
                $at = (int) $first->diffInHours($slot);

                if ($at < 12 && ($done || $over)) {
                    $bars[$done ? 'done' : 'none'][$at]++;
                }
            }

            $last = $there->keys()->max();
            $now = HourDesk::slot(now(), $every);
            $rows[] = ['id' => $s['stay']->id, 'name' => $s['stay']->patient->name(), 'place' => $s['place'], 'sheet' => $sheet->name, 'every' => $every, 'last' => $last === null ? null : $this->clock(Carbon::createFromTimestampUTC($last), $country), 'missing' => $missing, 'due' => ! $there->has($now->getTimestamp())];
        }

        return ['at' => now()->setTimezone($country->timezone)->format('H:i'), 'rows' => $rows, 'sheets' => CareSheet::query()->where('kind', 'hours')->whereNotNull('signed_at')->whereNull('off_at')->count(), 'waits' => $this->words->waiting(array_values($here->map(fn (array $s): string => $s['stay']->id)->all())), 'lastDays' => $this->words->on($centre),
            'chart' => ['labels' => array_map(fn (int $i): string => $first->copy()->addHours($i)->setTimezone($country->timezone)->format('H:i'), range(0, 11)), 'done' => array_values($bars['done']), 'none' => array_values($bars['none'])]];
    }

    /** @return array<string, mixed> */
    public function stay(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $stay = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->findOrFail($id);
        $this->people->read('hours', $stay->patient, $me);
        $chart = HourChart::query()->where('stay_id', $stay->id)->orderByRaw('ended_at is null desc')->orderByDesc('began_at')->first();
        $sheet = $chart === null ? new CareSheet : CareSheet::query()->findOrFail($chart->sheet_id);
        $names = StaffMember::query()->get()->toBase()->pluck('name', 'id');

        return [
            'id' => $stay->id, 'patient' => $this->people->who($stay->patient), 'place' => $this->shift->here($centre, $me, true)['stays']->first(fn (array $s): bool => $s['stay']->id === $stay->id)['place'] ?? null, 'open' => $stay->state === 'in', 'now' => $this->clock(now(), $country),
            'can' => ['round' => $me->may(Ability::RoundWards)], 'lastDays' => $this->words->on($centre), 'decision' => $this->words->on($centre) ? $this->words->short($stay->id, $country) : null,
            'sheets' => $chart !== null && $chart->ended_at === null ? [] : array_values(CareSheet::query()->where('kind', 'hours')->whereNotNull('signed_at')->whereNull('off_at')->orderBy('name')->get()->map(fn (CareSheet $s): array => ['id' => $s->id, 'name' => $s->name, 'every' => $s->hours()['every'], 'lines' => array_column($s->hours()['lines'], 'title')])->all()),
            'chart' => $chart === null ? null : ['id' => $chart->id, 'name' => $sheet->name, 'every' => $sheet->hours()['every'], 'lines' => $sheet->hours()['lines'], 'began' => $this->clock($chart->began_at, $country), 'by' => (string) $names->get($chart->began_by), 'ended' => $chart->ended_at === null ? null : $this->clock($chart->ended_at, $country), 'slots' => $this->grid($chart, $sheet, $stay->patient, $names, $country)],
        ];
    }

    /** @return array<string, mixed> */
    public function sheets(Centre $centre, StaffMember $me, string $kind): array
    {
        $country = Country::of($centre->country);
        $names = StaffMember::query()->get()->toBase()->pluck('name', 'id');

        return ['me' => $me->id, 'can' => ['write' => $me->may(Ability::WriteScores), 'sign' => $me->may(Ability::RoundWards)], 'sheets' => array_values(CareSheet::query()->where('kind', $kind)->whereNull('off_at')->orderByRaw('signed_at is null desc')->orderBy('name')->get()->map(fn (CareSheet $s): array => [
            'id' => $s->id, 'name' => $s->name, 'body' => $s->body, 'replaces' => $s->replaces_id, 'by' => (string) $names->get($s->made_by), 'byId' => $s->made_by, 'at' => $this->clock($s->created_at, $country), 'signed' => $s->signed_at === null ? null : ['by' => (string) $names->get((string) $s->signed_by), 'at' => $this->clock($s->signed_at, $country)]])->all())];
    }

    /**
     * The newest first. An hour without a line stays in it, so nobody can overlook it.
     *
     * @param  Collection<array-key, string>  $names
     * @return list<array<string, mixed>>
     */
    private function grid(HourChart $chart, CareSheet $sheet, Patient $patient, Collection $names, Country $country): array
    {
        $every = $sheet->hours()['every'];
        $till = $chart->ended_at ?? now();
        $from = $till->copy()->subHours($this->rules->number('backHours'));
        $lines = HourLine::query()->where('chart_id', $chart->id)->where('hour', '>=', $from->copy()->subMinutes($every))->orderBy('created_at')->get()->toBase()->groupBy(fn (HourLine $l): int => $l->hour->getTimestamp());
        $sets = VitalSigns::query()->with('person')->whereIn('patient_id', CareBook::files($patient))->where('taken_at', '>=', $from->copy()->subMinutes($every))->orderBy('taken_at')->orderBy('created_at')->get()->toBase();
        $old = $sets->whereNotNull('corrects_id')->pluck('corrects_id')->flip();
        $sets = $sets->filter(fn (VitalSigns $v): bool => ! $old->has($v->id) && $v->values !== []);

        return array_reverse(array_map(function (Carbon $slot) use ($lines, $sets, $names, $country, $every): array {
            $of = $lines->get($slot->getTimestamp()) ?? new Collection;
            $last = $of->last();

            return ['at' => $this->clock($slot, $country), 'now' => $slot->copy()->addMinutes($every)->gt(now()),
                'line' => $last === null ? null : ['id' => $last->id, 'values' => (object) $last->body['values'], 'note' => $last->body['note'], 'by' => (string) $names->get($last->staff_id), 'written' => $this->clock($last->created_at, $country), 'late' => $last->corrects_id === null && $last->created_at->gt($slot->copy()->addMinutes($every + $this->rules->number('lateMinutes')))],
                'before' => array_values($of->slice(0, -1)->map(fn (HourLine $l): array => ['values' => (object) $l->body['values'], 'note' => $l->body['note'], 'by' => (string) $names->get($l->staff_id), 'why' => (string) ($of->first(fn (HourLine $n): bool => $n->corrects_id === $l->id)->body['why'] ?? '')])->all()),
                'measured' => array_values($sets->filter(fn (VitalSigns $v): bool => $v->taken_at->gte($slot) && $v->taken_at->lt($slot->copy()->addMinutes($every)))->map(fn (VitalSigns $v): array => ['at' => $this->clock($v->taken_at, $country), 'by' => $v->person->name, 'values' => (object) $v->values])->all())];
        }, $this->slots($chart, $every, $from)));
    }

    /** @return list<Carbon> */
    private function slots(HourChart $chart, int $every, Carbon $from): array
    {
        $out = [];
        $till = $chart->ended_at ?? now();

        for ($at = HourDesk::slot($chart->began_at->max($from), $every); $at->lte($till); $at = $at->copy()->addMinutes($every)) {
            $out[] = $at;
        }

        return $out;
    }

    private function clock(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
