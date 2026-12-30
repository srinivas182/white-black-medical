<?php

declare(strict_types=1);

namespace App\MoneyDay;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Claims\Claim;
use App\Country\Country;
use App\Finance\MoneyCheck;
use App\Finance\Months;
use App\Patients\Patient;
use App\StayFinal\FinalPages;
use App\StayFinal\StayFinal;
use App\Wards\Admission;
use App\Wards\AdmissionDesk;
use App\Wards\Stay;
use App\Wards\StayPermission;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * One list for whoever works with the money of stays: what waits, since when, why, and what to do next.
 *
 * @phpstan-type Job array{kind: string, id: string, title: string, days: int, cents: ?int, note: ?string, who: ?string, again: ?string, path: ?string}
 */
final readonly class MoneyDayPages
{
    public function __construct(private FinalPages $finals, private MoneyGate $gate, private DaySums $sums, private MoneyCheck $check, private MoneyDayRules $rules) {}

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $names = $this->names();
        $days = $this->sums->days($country, $this->rules->number('days'));
        $jobs = [...$this->bills($centre, $me, $today, $names), ...$this->claims($today, $me), ...$this->permissions($country, $today, $me)];
        $begun = $this->gate->begun();
        $money = $me->may(Ability::SeeFinance) && $this->check->on($centre) ? $this->check->open(Months::of($today->toDateString()), $centre) : null;

        return [
            'today' => $today->toDateString(), 'jobs' => array_slice($jobs, 0, $this->rules->number('most')), 'more' => max(0, count($jobs) - $this->rules->number('most')),
            'days' => $days, 'fits' => $money, 'begun' => $begun, 'start' => $begun ? null : $this->start($names, $country, $me),
            // How far the first bills are. Null: every bill is closed by one person again.
            'first' => $this->gate->needsLook() ? ['done' => $this->gate->closed(), 'of' => (int) MoneyPlan::query()->orderByDesc('id')->first()?->looks] : null,
            'team' => array_values(StaffMember::query()->where('status', 'active')->orderBy('id')->get()->sortBy('name')->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all()),
            'may' => ['lead' => $me->may(Ability::SeeFinance)],
        ];
    }

    /** @return array<string, mixed> One day of money. Ours is shown only beside a number that somebody has typed */
    public function day(string $day, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = $this->names();
        $now = $this->sums->of($day, $country);
        $lines = MoneyClose::query()->where('day', $day)->orderBy('id')->get()->toBase();
        $said = $lines->where('print', $now['print'])->where('agrees', false)->last();
        $part = fn (string $way): array => ['read' => $now['reads'][$way], 'ours' => $now['reads'][$way] === null ? null : $now['sums'][$way], 'waits' => in_array($way, $now['waits'], true)];

        return [
            ...$this->sums->state($now, $lines), 'today' => $country->today()->toDateString(), 'print' => $now['print'], 'waits' => $now['waits'], 'drawers' => $now['drawers'], 'cash' => $now['sums']['cash'],
            'card' => $part('card'), 'bank' => $part('bank'), 'later' => ['aid' => $now['sums']['aid'], 'online' => $now['sums']['online']],
            'said' => $said === null ? null : ['words' => (string) $said->why, 'by' => (string) $names->get($said->made_by), 'mine' => $said->made_by === $me->id],
            'story' => array_values($lines->reverse()->map(fn (MoneyClose $l): array => ['agrees' => $l->agrees, 'off' => $l->off_cents, 'words' => $l->why, 'by' => (string) $names->get($l->made_by), 'at' => $this->time($l->created_at, $country), 'old' => $l->print !== $now['print']])->all()),
        ];
    }

    /** @return ?array{state: 'none'|'fine'|'found', words: ?string, by: ?string, mine: bool} For the page of a bill. Null: nobody has to look */
    public function look(?StayFinal $draft, Centre $centre, StaffMember $me): ?array
    {
        if ($draft === null || $draft->bill_id !== null || $draft->none_why !== null || ! $this->gate->on($centre) || ! $this->gate->needsLook()) {
            return null;
        }

        $look = $this->gate->look($draft->id);

        return ['state' => $look === null ? 'none' : ($look->fine ? 'fine' : 'found'), 'words' => $look?->words, 'by' => $look === null ? null : (string) $this->names()->get($look->made_by), 'mine' => $draft->made_by === $me->id];
    }

    /**
     * Stays that are over and have no bill: to write, to look at, or to close.
     *
     * @param  Collection<array-key, string>  $names
     * @return list<Job>
     */
    private function bills(Centre $centre, StaffMember $me, Carbon $today, Collection $names): array
    {
        $rows = array_filter($this->finals->board($centre, $me)['rows'], fn (array $r): bool => in_array($r['state'], ['write', 'draft'], true) && $r['gone'] !== null);
        $waits = BillWait::query()->whereIn('stay_id', array_column($rows, 'id'))->orderBy('id')->get()->toBase()->keyBy('stay_id');
        $drafts = StayFinal::query()->whereIn('stay_id', array_column($rows, 'id'))->whereNull('off_at')->whereNull('bill_id')->pluck('id', 'stay_id');
        $needs = $this->gate->needsLook();
        $jobs = [];

        foreach ($rows as $r) {
            $w = $waits->get($r['id']);
            $look = $needs && $r['state'] === 'draft' && $drafts->has($r['id']) ? $this->gate->look((string) $drafts[$r['id']]) : null;
            $kind = match (true) {
                $r['state'] === 'write' => 'write', $look !== null && ! $look->fine => 'repair', $needs && $look === null => 'look', default => 'close'
            };
            $jobs[] = $this->job($kind, $r['id'], $r['name'], (int) $r['days'], $r['total'], $w?->why, $w?->who === null ? null : (string) $names->get($w->who), $w?->until_on, "/centre/stay-bills/{$r['id']}");
        }

        // What somebody put off until later stands below. After that day it comes back by itself.
        usort($jobs, fn (array $a, array $b): int => [($a['again'] ?? '') > $today->toDateString(), -$a['days'], $a['title']] <=> [($b['again'] ?? '') > $today->toDateString(), -$b['days'], $b['title']]);

        return $jobs;
    }

    /** @return list<Job> Claims of stays that need a person */
    private function claims(Carbon $today, StaffMember $me): array
    {
        $day = Carbon::parse($today->toDateString());
        $claims = Claim::query()->with('bill')->whereIn('bill_id', StayFinal::query()->whereNotNull('bill_id')->select('bill_id'))
            ->where(fn ($q) => $q->whereIn('state', ['open', 'ready'])->orWhere(fn ($q) => $q->where('state', 'given')->whereIn('answer_kind', ['less', 'none', 'needs'])))
            ->orderByRaw('coalesce(back_until, until)')->orderBy('id')->limit($this->rules->number('most'))->get();
        $names = Patient::query()->withoutGlobalScope('real')->whereIn('id', $claims->pluck('patient_id'))->get()->keyBy('id');

        return array_values($claims->map(function (Claim $c) use ($day, $names, $me): array {
            $kind = match (true) {
                $c->state !== 'given' => 'send', $c->answer_kind === 'needs' => 'asked', $c->answer_kind === 'none' => 'refused', default => 'less'
            };

            return $this->job($kind, $c->id, (string) $names->get($c->patient_id)?->name(), (int) Carbon::parse($c->day)->diffInDays($day), $c->bill->total_cents, null, null, $c->back_until ?? $c->until, $me->may(Ability::WorkClaims) ? "/centre/stay-claims/{$c->id}" : null);
        })->all());
    }

    /** @return list<Job> People who are here, and the yes of the medical aid is over or ends soon */
    private function permissions(Country $country, Carbon $today, StaffMember $me): array
    {
        $stays = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->where('state', 'in')->get()->keyBy('id');
        $admissions = Admission::query()->whereIn('stay_id', $stays->keys())->pluck('stay_id', 'id');
        $soon = $today->copy()->addDays($this->rules->number('ahead'))->toDateString();
        $jobs = [];

        foreach (StayPermission::query()->whereIn('admission_id', $admissions->keys())->orderBy('id')->get()->keyBy('admission_id') as $p) {
            $stay = $stays->get((string) $admissions[$p->admission_id]);
            $stands = AdmissionDesk::stands($p, $stay, $country);

            if ($stay !== null && $stands !== null && ($stands['late'] || $stands['state'] === 'no' || ($p->until_day !== null && $p->until_day <= $soon))) {
                $jobs[] = $this->job($stands['late'] || $stands['state'] === 'no' ? 'over' : 'ends', $stay->id, $stay->patient->name(), $stay->in_at === null ? 0 : (int) $stay->in_at->diffInDays(now()), null, null, null, $p->until_day, $me->may(Ability::SeeStays) ? "/centre/beds/admissions/{$p->admission_id}" : null);
            }
        }

        return $jobs;
    }

    /**
     * @param  Collection<array-key, string>  $names
     * @return array<string, mixed>
     */
    private function start(Collection $names, Country $country, StaffMember $me): array
    {
        $plan = MoneyPlan::query()->orderByDesc('id')->first();
        $ticks = MoneyTick::query()->orderBy('id')->get()->toBase()->keyBy('ready');
        $print = MoneyGate::print();
        $signs = MoneySign::query()->orderByDesc('id')->limit(6)->get()->toBase();

        return [
            'looks' => $plan?->looks, 'print' => $print, 'ready' => MoneyDayDesk::ready(), 'signed' => $signs->contains(fn (MoneySign $s): bool => $s->made_by === $me->id && $s->print === $print),
            'lines' => array_map(function (array $l) use ($ticks, $names, $country): array {
                $t = $ticks->get($l['key']);

                return [...$l, 'done' => $t === null || ! $t->done ? null : ['by' => (string) $names->get($t->made_by), 'at' => $this->time($t->created_at, $country)]];
            }, $plan->lines ?? []),
            'signs' => array_values($signs->map(fn (MoneySign $s): array => ['name' => $s->name, 'words' => $s->words, 'at' => $this->time($s->created_at, $country), 'old' => $s->print !== $print])->all()),
        ];
    }

    /** @return Job */
    private function job(string $kind, string $id, string $title, int $days, ?int $cents, ?string $note, ?string $who, ?string $again, ?string $path): array
    {
        return ['kind' => $kind, 'id' => $id, 'title' => $title, 'days' => $days, 'cents' => $cents, 'note' => $note, 'who' => $who, 'again' => $again, 'path' => $path];
    }

    /** @return Collection<array-key, string> */
    private function names(): Collection
    {
        return StaffMember::query()->pluck('name', 'id')->toBase();
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
