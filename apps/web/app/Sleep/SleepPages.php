<?php

declare(strict_types=1);

namespace App\Sleep;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Monitors\MonitorDesk;
use App\Monitors\MonitorPages;
use App\StayMedicines\HomeMedicine;
use App\StayMedicines\OrderDesk;
use App\StayMedicines\StayMedicine;
use App\Theatre\TheatreCase;
use App\Theatre\TheatrePages;
use App\Wards\Stay;
use App\Wards\WardGate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Who has to be looked at, who sleeps, who lies in recovery, and the whole record of one person. */
final readonly class SleepPages
{
    public function __construct(private SleepRules $rules, private TheatrePages $theatre, private WardGate $gate) {}

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $from = $today->copy()->subDays($this->rules->number('days') - 1);
        $cases = TheatreCase::query()->with(['patient', 'arrival'])->whereNull('off_at')->where('day', '>=', $from->toDateString())->orderBy('day')->orderByRaw('at is null')->orderBy('at')->orderBy('id')->limit(500)->get()->toBase();
        $lines = SleepLine::query()->whereIn('case_id', $cases->pluck('id'))->orderBy('id')->get()->toBase()->groupBy('case_id');
        $wards = Stay::query()->whereIn('state', ['asked', 'in'])->whereIn('patient_id', $cases->pluck('patient_id')->filter())->pluck('ward_id', 'patient_id');
        $rule = SleepRule::now('wake');
        $names = StaffMember::query()->pluck('name', 'id');
        $rows = $with = $without = $minutes = [];

        foreach ($cases as $c) {
            $s = SleepState::of($c, $lines->get($c->id) ?? new Collection);
            $phase = $s->phase();
            $gone = $s->last('left', 'without');

            if ($gone !== null) {
                $on = $gone->happened_at->copy()->setTimezone($country->timezone)->toDateString();
                $gone->kind === 'left' ? $with[$on] = ($with[$on] ?? 0) + 1 : $without[$on] = ($without[$on] ?? 0) + 1;
                $came = $s->last('came');
                $came === null || $minutes[] = (int) $came->happened_at->diffInMinutes($gone->happened_at);
            }

            // Finished: signed, and nobody has to look at anything.
            $looked = $gone?->kind !== 'without' || $s->last('seen') !== null;
            $old = $c->day < $today->toDateString() && ($phase === 'look' || $phase === 'ready');

            if ($old || ($phase === 'left' && $s->last('signed') !== null && $looked) || ! $this->gate->shows($centre, $me, $wards[$c->patient_id ?? ''] ?? null)) {
                continue;
            }

            $due = $s->due($rule);
            $score = $s->last('score');
            $rows[] = [
                'id' => $c->id, 'name' => $c->name(), 'number' => $c->file()?->file_number, 'what' => $c->what, 'side' => $c->side, 'day' => $c->day, 'at' => $this->time($c->at, $country), 'urgent' => $c->urgent !== null, 'surgeon' => (string) $names->get($c->surgeon_id),
                'phase' => $phase, 'look' => $s->look(), 'since' => $this->time($s->last('came', 'end', 'begin')?->happened_at, $country), 'due' => $this->time($due, $country), 'late' => $due !== null && $due->lt(now()->subMinute()), 'score' => $score === null ? null : ['total' => $score->body['total'], 'enough' => $score->body['enough'], 'at' => $this->time($score->happened_at, $country)],
                'signed' => $s->last('signed') !== null, 'unlooked' => ! $looked,
            ];
        }

        $days = array_map(fn (int $n): Carbon => $today->copy()->subDays($n), array_reverse(range(0, $this->rules->number('days') - 1)));

        return [
            'today' => $today->toDateString(), 'at' => $this->time(now(), $country), 'rows' => $rows, 'middle' => $minutes === [] ? null : (int) round((float) (new Collection($minutes))->median()), 'hasLook' => SleepRule::now('look') !== null, 'hasWake' => $rule !== null,
            'chart' => ['labels' => array_map(fn (Carbon $d): string => $d->format('j M'), $days), 'with' => array_map(fn (Carbon $d): int => $with[$d->toDateString()] ?? 0, $days), 'without' => array_map(fn (Carbon $d): int => $without[$d->toDateString()] ?? 0, $days)],
        ];
    }

    /** @return array<string, mixed> */
    public function case(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        // Closed doors, and who has opened the file, as on the page of the operation.
        $f = $this->theatre->case($id, $centre, $me);
        $c = TheatreCase::query()->with(['patient', 'arrival'])->findOrFail($id);
        $s = SleepState::of($c);
        [$look, $wake] = [SleepRule::now('look'), SleepRule::now('wake')];
        $said = $s->last('look', 'unseen');
        $gone = $s->last('left', 'without');
        $undone = $s->all()->where('kind', 'undo')->mapWithKeys(fn (SleepLine $l): array => [(int) $l->body['line'] => $l]);
        $gives = $me->may(Ability::GiveSleep);

        return [
            ...array_intersect_key($f, array_flip(['id', 'version', 'patient', 'name', 'arrival', 'allergies', 'child', 'what', 'side', 'day', 'at', 'urgent', 'surgeon', 'off', 'home', 'said'])),
            'now' => $this->time(now(), $country), 'phase' => $s->phase(), 'look' => $s->look(), 'said' => $f['said'], 'medicines' => $this->medicines($c, $centre),
            'questions' => $look === null ? null : ['id' => $look->id, 'list' => $look->questions()], 'score' => $wake === null ? null : ['id' => $wake->id, ...$wake->wake()],
            'last' => $said === null ? null : [...$said->body, 'kind' => $said->kind, 'at' => $this->time($said->happened_at, $country)],
            'begin' => $this->stamp($s->last('begin'), $country), 'end' => $this->stamp($s->last('end'), $country), 'came' => $this->stamp($s->last('came'), $country), 'left' => $gone === null ? null : [...(array) $this->stamp($gone, $country), 'kind' => $gone->kind], 'seen' => $this->stamp($s->last('seen'), $country), 'signed' => $this->stamp($s->last('signed'), $country),
            'scores' => array_values($s->all()->where('kind', 'score')->map(fn (SleepLine $l): array => [...$l->body, 'id' => $l->id, 'at' => $this->time($l->happened_at, $country)])->all()),
            'due' => $this->time($s->due($wake), $country), 'late' => ($d = $s->due($wake)) !== null && $d->lt(now()->subMinute()), 'stops' => $s->phase() === 'recovery' ? $s->stops($wake) : null,
            // By the time when it happened, not when it was typed.
            'steps' => array_values($s->all()->where('kind', '<>', 'undo')->sortBy([fn (SleepLine $a, SleepLine $b): int => $a->happened_at <=> $b->happened_at ?: $a->id <=> $b->id])->map(fn (SleepLine $l): array => ['id' => $l->id, 'kind' => $l->kind, 'words' => $this->say($l), 'by' => (string) $l->body['staff'], 'at' => $this->time($l->happened_at, $country), 'written' => $l->late() ? $this->time($l->created_at, $country) : null, 'undone' => ($u = $undone->get($l->id)) === null ? null : ['why' => $u->body['why'], 'by' => $u->body['staff']]])->all()),
            'numbers' => app(MonitorDesk::class)->on($centre) ? app(MonitorPages::class)->case($id, $centre, $me) : null,
            'can' => ['give' => $gives, 'watch' => $me->may(Ability::WatchWaking), 'seen' => $gives && $gone?->kind === 'without' && $gone->staff_id !== $me->id],
        ];
    }

    /** @return array<string, mixed> */
    public function rules(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = StaffMember::query()->pluck('name', 'id');

        return ['me' => $me->id, 'can' => ['write' => $me->may(Ability::WriteTheatreForms), 'sign' => $me->may(Ability::SignTheatreForms)],
            'rules' => array_values(SleepRule::query()->whereNull('off_at')->orderBy('kind')->orderByRaw('signed_at is null desc')->get()->map(fn (SleepRule $r): array => ['id' => $r->id, 'kind' => $r->kind, 'body' => $r->body, 'by' => (string) $names->get($r->made_by), 'byId' => $r->made_by, 'at' => $this->time($r->created_at, $country), 'signed' => $r->signed_at === null ? null : ['by' => (string) $names->get((string) $r->signed_by), 'at' => $this->time($r->signed_at, $country)]])->all())];
    }

    /** @return list<array{day: string, kind: string, words: string, at: string}> For "download my data" */
    public function mine(TheatreCase $case, Country $country): array
    {
        return array_values(SleepState::of($case)->all()->map(fn (SleepLine $l): array => ['day' => $case->day, 'kind' => $l->kind, 'words' => $this->say($l), 'at' => (string) $this->time($l->happened_at, $country)])->all());
    }

    /** @return ?array{home: list<string>, here: list<string>} Names only, as they were written. Null: this hospital does not write them here */
    private function medicines(TheatreCase $c, Centre $centre): ?array
    {
        $stay = $c->file() === null || ! app(OrderDesk::class)->on($centre) ? null : Stay::query()->where('patient_id', $c->file()->id)->whereIn('state', ['asked', 'in'])->value('id');

        return $stay === null ? null : [
            'home' => array_values(HomeMedicine::query()->where('stay_id', $stay)->whereNull('gone_at')->orderBy('created_at')->get()->map(fn (HomeMedicine $m): string => trim("{$m->details['name']} {$m->details['strength']}, {$m->details['how']}", ' ,'))->all()),
            'here' => array_values(StayMedicine::query()->where('stay_id', $stay)->whereNull('stopped_at')->orderBy('created_at')->get()->map(fn (StayMedicine $m): string => trim("{$m->details['name']} ".($m->details['strength'] ?? '')))->unique()->all()),
        ];
    }

    private function say(SleepLine $l): string
    {
        $b = $l->body;

        return match ($l->kind) {
            'look' => ($b['go'] ? 'Can go ahead. ' : "Not yet: {$b['why']}. ").$b['plan'], 'unseen', 'without' => (string) $b['why'].(isset($b['second']) ? ". Second person: {$b['second']}. {$this->rules->to[$b['to']]}, {$b['taker']}" : ''),
            'begin' => (string) $b['how'], 'given' => "{$b['what']}, {$b['amount']}, ".mb_strtolower($this->rules->ways[$b['way']]), 'came' => "{$b['words']} Taken over by {$b['taker']}", 'score' => "{$b['total']} points, {$b['need']} are needed. ".($b['enough'] ? 'Enough' : 'Not enough').($b['low'] === [] ? '' : ': '.implode(', ', $b['low'])).($b['words'] === '' ? '' : ". {$b['words']}"),
            'left' => trim("{$this->rules->to[$b['to']]}, taken over by {$b['taker']}. {$b['words']}"), 'end' => '', default => (string) ($b['words'] ?? ''),
        };
    }

    /** @return ?array<string, mixed> */
    private function stamp(?SleepLine $l, Country $country): ?array
    {
        return $l === null ? null : [...$l->body, 'at' => $this->time($l->happened_at, $country)];
    }

    private function time(?Carbon $at, Country $country): ?string
    {
        return $at?->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
