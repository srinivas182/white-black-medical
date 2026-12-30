<?php

declare(strict_types=1);

namespace App\BeforeOperation;

use App\Access\Ability;
use App\Booking\CareLink;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Specialists\SpecialistBook;
use App\Wards\MyStays;
use App\Wards\StayPlan;
use App\Wards\WardGate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * For the hospital: who is ready, what somebody has to read, and the sheets.
 *
 * @phpstan-type State array{answers: bool, times: bool, read: ?string, no: bool, noSeen: bool, tell: int, unseen: ?int, asks: int, ready: bool}
 */
final readonly class BeforePages
{
    public function __construct(private BeforeRules $rules, private SpecialistBook $people, private WardGate $gate) {}

    /** For the menu: people of whom somebody has to read or answer something. */
    public function waiting(Centre $centre): int
    {
        return count(array_filter($this->rows($centre, null), fn (array $r): bool => $r['wants']));
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $rows = $this->rows($centre, $me);
        $days = array_map(fn (int $n): Carbon => $today->copy()->addDays($n), range(0, $this->rules->number('days') - 1));
        $on = fn (Carbon $d, bool $ready): int => count(array_filter($rows, fn (array $r): bool => $r['day'] === $d->toDateString() && ($r['ready'] && ! $r['wants']) === $ready));
        $taken = Operation::query()->whereNull('off_at')->pluck('plan_id');

        return [
            'rows' => $rows, 'today' => $today->toDateString(), 'sheets' => array_values(OperationSheet::query()->whereNotNull('signed_at')->whereNull('off_at')->orderBy('name')->get()->map(fn (OperationSheet $s): array => ['id' => $s->id, 'name' => $s->name])->all()),
            'chart' => ['labels' => array_map(fn (Carbon $d): string => $d->format('j M'), $days), 'ready' => array_map(fn (Carbon $d): int => $on($d, true), $days), 'open' => array_map(fn (Carbon $d): int => $on($d, false), $days)],
            'free' => array_values(StayPlan::query()->with('patient')->where('state', 'planned')->where('day', '>=', $today->toDateString())->whereNotIn('id', $taken)->orderBy('day')->orderBy('id')->limit(200)->get()->filter(fn (StayPlan $p): bool => $this->gate->shows($centre, $me, $p->ward_id))
                ->map(fn (StayPlan $p): array => ['id' => $p->id, 'name' => $p->patient->name(), 'number' => $p->patient->file_number, 'day' => $p->day])->all()),
            'mayWrite' => $me->may(Ability::WriteOperationSheets),
        ];
    }

    /** @return array<string, mixed> */
    public function file(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $o = Operation::query()->findOrFail($id);
        $plan = StayPlan::query()->with('patient')->findOrFail($o->plan_id);
        abort_unless($this->gate->shows($centre, $me, $plan->ward_id), 404);
        $this->people->read('operation', $plan->patient, $me);
        $sheet = OperationSheet::query()->findOrFail($o->sheet_id);
        $lines = BeforeDesk::lines($o);
        $sheets = OperationSheet::query()->whereKey($lines->pluck('sheet_id')->unique()->all())->get()->keyBy('id');
        $seen = $lines->where('kind', 'seen')->groupBy(fn (OperationLine $l): int => (int) $l->body['of']);
        $replies = $lines->where('kind', 'reply')->keyBy(fn (OperationLine $l): int => (int) $l->body['of']);
        $said = $lines->where('kind', 'answers')->where('sheet_id', $o->sheet_id)->last();

        return [
            'id' => $o->id, 'plan' => $plan->id, 'patient' => $this->people->who($plan->patient), 'day' => $plan->day, 'at' => $this->time($o->at, $country), 'name' => $sheet->name, 'sheet' => $sheet->id, 'on' => $o->off_at === null && $plan->state === 'planned', 'child' => Carbon::parse($plan->patient->birth_date)->diffInYears($country->today()) < 18,
            'state' => $this->state($o, $sheet, $lines), 'inApp' => $this->inApp([$plan->patient_id])->isNotEmpty(), 'told' => $o->tell === null, 'reminded' => $o->reminded_for !== null && $o->at !== null && $o->reminded_for->eq($o->at),
            'questions' => $sheet->body['questions'], 'stops' => $this->stops($o, $sheet, $country), 'answers' => $said === null ? null : ['id' => $said->id, 'said' => $said->body['answers'], 'by' => $said->by, 'at' => $this->time($said->created_at, $country), 'staff' => $said->staff_id !== null, 'seen' => $this->marks($seen->get($said->id), $country)],
            'asks' => array_values($lines->where('kind', 'ask')->map(fn (OperationLine $l): array => ['id' => $l->id, 'words' => $l->body['words'], 'by' => $l->by, 'at' => $this->time($l->created_at, $country), 'reply' => ($r = $replies->get($l->id)) === null ? null : ['words' => $r->body['words'], 'by' => $r->by, 'at' => $this->time($r->created_at, $country)]])->all()),
            'refused' => ($no = $lines->whereIn('kind', ['no', 'again'])->last())?->kind !== 'no' ? null : ['id' => $no->id, 'words' => $no->body['words'], 'by' => $no->by, 'at' => $this->time($no->created_at, $country), 'seen' => $this->marks($seen->get($no->id), $country)],
            // Every step, also about older versions.
            'lines' => array_values($lines->reverse()->map(fn (OperationLine $l): array => ['id' => $l->id, 'kind' => $l->kind, 'words' => is_string($l->body['words'] ?? null) ? $l->body['words'] : '', 'lang' => isset($l->body['lang']) ? $this->rules->languages[$l->body['lang']] : null, 'by' => $l->by, 'at' => $this->time($l->created_at, $country), 'old' => $l->sheet_id !== $o->sheet_id, 'sheet' => $sheets->firstOrFail('id', $l->sheet_id)->name])->all()),
        ];
    }

    /** @return array<string, mixed> */
    public function sheets(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = StaffMember::query()->pluck('name', 'id');
        $words = OperationWords::query()->whereNull('off_at')->orderBy('lang')->orderByRaw('checked_at is null')->get()->toBase()->groupBy('sheet_id');
        $used = Operation::query()->whereNull('off_at')->whereIn('plan_id', StayPlan::query()->where('state', 'planned')->select('id'))->pluck('sheet_id')->countBy();

        return [
            'me' => $me->id, 'can' => ['write' => $me->may(Ability::WriteOperationSheets), 'sign' => $me->may(Ability::SignOperationSheets)], 'most' => ['questions' => $this->rules->number('questions'), 'stops' => $this->rules->number('stops'), 'hours' => $this->rules->number('mostHours')],
            'sheets' => array_values(OperationSheet::query()->whereNull('off_at')->orderByRaw('signed_at is null desc')->orderBy('name')->get()->map(fn (OperationSheet $s): array => [
                'id' => $s->id, 'name' => $s->name, ...$s->body, 'by' => (string) $names->get($s->made_by), 'byId' => $s->made_by, 'at' => $this->time($s->created_at, $country), 'replaces' => $s->replaces_id !== null, 'used' => (int) ($used[$s->id] ?? 0) + ($s->replaces_id === null || $s->signed_at !== null ? 0 : (int) ($used[$s->replaces_id] ?? 0)),
                'signed' => $s->signed_at === null ? null : ['by' => (string) $names->get($s->signed_by), 'at' => $this->time($s->signed_at, $country)],
                'words' => array_values(($words->get($s->id) ?? new Collection)->map(fn (OperationWords $w): array => ['id' => $w->id, 'lang' => $w->lang, 'title' => $this->rules->languages[$w->lang], 'body' => $w->body, 'by' => (string) $names->get($w->made_by), 'byId' => $w->made_by, 'checked' => $w->checked_at === null ? null : ['by' => (string) $names->get($w->checked_by), 'at' => $this->time($w->checked_at, $country)]])->all()),
            ])->all()),
        ];
    }

    /**
     * What counts is only what was said about these words and this hour.
     *
     * @param  Collection<int, OperationLine>  $lines
     * @return State
     */
    public function state(Operation $o, OperationSheet $sheet, Collection $lines): array
    {
        $now = $lines->where('sheet_id', $o->sheet_id);
        $answers = $now->where('kind', 'answers')->last();
        $seen = $lines->where('kind', 'seen')->map(fn (OperationLine $l): int => (int) $l->body['of'])->flip();
        $replied = $lines->where('kind', 'reply')->map(fn (OperationLine $l): int => (int) $l->body['of'])->flip();
        $no = $lines->whereIn('kind', ['no', 'again'])->last();
        $no = $no?->kind === 'no' ? $no : null;
        $tell = $answers === null ? 0 : count(array_filter($sheet->body['questions'], fn (array $q): bool => self::tells($q, (string) $answers->body['answers'][$q['key']])));
        $times = $sheet->body['stops'] === [] || ($o->at !== null && $now->contains(fn (OperationLine $l): bool => $l->kind === 'times' && $l->body['at'] === $o->at?->getTimestamp()));
        $asked = $sheet->body['questions'] === [] || $answers !== null;
        $read = $now->where('kind', 'read')->last();

        return ['answers' => $asked, 'times' => $times, 'read' => $read === null ? null : $this->rules->languages[(string) $read->body['lang']], 'no' => $no !== null, 'noSeen' => $no !== null && $seen->has($no->id), 'tell' => $tell, 'unseen' => $answers !== null && $tell > 0 && ! $seen->has($answers->id) ? $answers->id : null,
            'asks' => $lines->where('kind', 'ask')->reject(fn (OperationLine $l): bool => $replied->has($l->id))->count(), 'ready' => $asked && $times && $read !== null && $no === null];
    }

    /**
     * "I do not know" is something that a person has to look at, always.
     *
     * @param  array{kind: string, tell: string, ...}  $q
     */
    public static function tells(array $q, string $answer): bool
    {
        return $q['kind'] === 'yesno' ? $answer === 'unknown' || $answer === $q['tell'] : $q['tell'] === 'yes';
    }

    /** @return list<array{key: string, words: string, minutes: int, until: ?string, stamp: ?int}> */
    public function stops(Operation $o, OperationSheet $sheet, Country $country): array
    {
        return array_map(function (array $s) use ($o, $country): array {
            $until = $o->at?->copy()->subMinutes($s['minutes']);

            return [...$s, 'until' => $this->time($until, $country), 'stamp' => $until?->getTimestamp()];
        }, $sheet->body['stops']);
    }

    /** @return list<array<string, mixed>> */
    private function rows(Centre $centre, ?StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $plans = StayPlan::query()->with('patient')->where('state', 'planned')->where('day', '>=', $today->toDateString())->get()->filter(fn (StayPlan $p): bool => $me === null || $this->gate->shows($centre, $me, $p->ward_id))->keyBy('id');
        $all = Operation::query()->whereNull('off_at')->whereIn('plan_id', $plans->keys())->get();
        $sheets = OperationSheet::query()->whereKey($all->pluck('sheet_id')->unique()->all())->get()->keyBy('id');
        $lines = OperationLine::query()->whereIn('operation_id', $all->modelKeys())->orderBy('id')->get()->toBase()->groupBy('operation_id');
        $inApp = $this->inApp(array_values($plans->pluck('patient_id')->all()));

        return array_values($all->toBase()->map(function (Operation $o) use ($plans, $sheets, $lines, $inApp, $country, $today): array {
            $plan = $plans->firstOrFail('id', $o->plan_id);
            $sheet = $sheets->firstOrFail('id', $o->sheet_id);
            $s = $this->state($o, $sheet, $lines->get($o->id) ?? new Collection);

            return ['id' => $o->id, 'name' => $plan->patient->name(), 'number' => $plan->patient->file_number, 'day' => $plan->day, 'days' => (int) $today->diffInDays(Carbon::parse($plan->day, $country->timezone)), 'at' => $this->time($o->at, $country), 'what' => $sheet->name, 'inApp' => $inApp->has($plan->patient_id), ...$s,
                'wants' => $s['unseen'] !== null || $s['asks'] > 0 || ($s['no'] && ! $s['noSeen'])];
        })->sortBy(fn (array $r): string => $r['day'].($r['at'] ?? '9').$r['id'])->all());
    }

    /**
     * @param  ?Collection<int, OperationLine>  $marks
     * @return list<array{words: string, by: string, at: ?string}>
     */
    private function marks(?Collection $marks, Country $country): array
    {
        return array_values(($marks ?? new Collection)->map(fn (OperationLine $l): array => ['words' => (string) $l->body['words'], 'by' => $l->by, 'at' => $this->time($l->created_at, $country)])->all());
    }

    /**
     * @param  list<mixed>  $patients
     * @return Collection<array-key, int>
     */
    private function inApp(array $patients): Collection
    {
        return CareLink::query()->with('person')->whereIn('patient_id', $patients)->where('sees_all', true)->get()->filter(MyStays::sees(...))->pluck('patient_id')->flip()->toBase();
    }

    public function time(?Carbon $at, Country $country): ?string
    {
        return $at?->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
