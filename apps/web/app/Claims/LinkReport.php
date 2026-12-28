<?php

declare(strict_types=1);

namespace App\Claims;

use App\Centres\Centre;
use App\ClaimStart\ClaimStartReport;
use App\ClaimTrial\SideBySide;
use App\Country\Country;
use App\Patients\Patient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** What went to the medical aids and came back. For HQ only which links work. */
final readonly class LinkReport
{
    public function __construct(private ClaimLink $link, private ClaimRules $rules) {}

    /** @return ?array{works: bool, waiting: int, lost: int} Null: the function is off */
    public function short(Centre $centre): ?array
    {
        if (! $this->link->on($centre)) {
            return null;
        }

        return ['works' => $this->link->works($centre), 'waiting' => LinkJob::query()->where('state', 'waiting')->count(), 'lost' => LinkJob::query()->where(['kind' => 'send', 'state' => 'lost'])->count()];
    }

    /** @return ?array<string, mixed> Of one patient. Null: the function is off, or nothing is connected and nothing was asked */
    public function question(Patient $patient, Centre $centre): ?array
    {
        if (! $this->link->on($centre)) {
            return null;
        }

        $job = LinkJob::query()->where(['kind' => 'ask', 'patient_id' => $patient->id])->latest()->latest('id')->first();

        return ['works' => $this->link->begins($centre), 'job' => $job === null || $job->state === 'done' ? null : $this->job($job, Country::of($centre->country))];
    }

    /** @return ?array<string, mixed> Of one claim */
    public function sending(Claim $claim, Centre $centre): ?array
    {
        if (! $this->link->on($centre)) {
            return null;
        }

        $job = LinkJob::query()->where(['kind' => 'send', 'claim_id' => $claim->id])->latest()->latest('id')->first();

        return ['works' => $this->link->begins($centre), 'job' => $job === null ? null : [...$this->job($job, Country::of($centre->country)), 'reason' => (string) ($job->answer['reason'] ?? ''), 'cents' => $job->answer['cents'] ?? null]];
    }

    /** @return ?array{state: string, reason: string} Of a cancelled bill. Null: it did not go through the link, or the function is off */
    public function taking(Claim $claim, Centre $centre): ?array
    {
        if (! app(SideBySide::class)->on($centre) || ! $this->link->works($centre) || $this->link->sent($claim) === null) {
            return null;
        }

        $job = LinkJob::query()->where(['kind' => 'back', 'claim_id' => $claim->id])->latest()->latest('id')->first();

        return ['state' => $job->state ?? 'none', 'reason' => (string) ($job->answer['reason'] ?? '')];
    }

    /** @return array<string, mixed> */
    public function page(Centre $centre): array
    {
        $country = Country::of($centre->country);
        $from = Carbon::now($country->timezone)->startOfDay()->subDays($this->rules->link['days'] - 1);
        $calls = LinkCall::query()->where('created_at', '>=', $from->copy()->utc())->whereIn('what', ['ask', 'send'])->get(['id', 'centre_id', 'what', 'result', 'ms', 'created_at']);
        $answered = $calls->whereIn('result', ['yes', 'no']);
        $days = array_map(fn (int $i): string => $from->copy()->addDays($i)->toDateString(), range(0, $this->rules->link['days'] - 1));
        $count = fn (Collection $some): array => (function (array $by) use ($days): array {
            return array_map(fn (string $d): int => (int) ($by[$d] ?? 0), $days);
        })($some->countBy(fn (LinkCall $c): string => $c->created_at->copy()->setTimezone($country->timezone)->toDateString())->all());
        $state = LinkState::query()->find($centre->id);
        $open = LinkJob::query()->whereIn('state', ['waiting', 'lost'])->orderByRaw("case state when 'lost' then 0 else 1 end")->oldest()->limit(100)->get();
        $log = LinkCall::query()->latest('id')->limit($this->rules->link['log'])->get();
        $jobs = LinkJob::query()->whereKey($log->pluck('job_id')->unique()->all())->get()->keyBy('id');
        $names = Patient::query()->withoutGlobalScope('real')->whereKey([...$open->pluck('patient_id'), ...$jobs->pluck('patient_id')])->get()->mapWithKeys(fn (Patient $p): array => [$p->id => $p->name()]);
        $middle = $answered->pluck('ms')->sort()->values();

        return [
            'start' => app(ClaimStartReport::class)->own($centre), 'works' => $this->link->works($centre), 'state' => $state->state ?? 'off', 'workedAt' => $state?->worked_at?->copy()->setTimezone($country->timezone)->format('Y-m-d H:i'), 'downSince' => $state?->down_since?->copy()->setTimezone($country->timezone)->format('Y-m-d H:i'),
            'numbers' => ['asked' => $answered->where('what', 'ask')->count(), 'sent' => $answered->where('what', 'send')->count(), 'waiting' => $open->where('state', 'waiting')->count(), 'lost' => $open->where('state', 'lost')->where('kind', 'send')->count(), 'ms' => $middle->isEmpty() ? null : $middle[intdiv($middle->count(), 2)]],
            'days' => ['labels' => array_map(fn (string $d): string => Carbon::parse($d)->format('j M'), $days), 'answered' => $count($answered), 'silent' => $count($calls->whereNotIn('result', ['yes', 'no', 'new']))],
            'open' => array_values($open->map(fn (LinkJob $j): array => [...$this->job($j, $country), 'kind' => $j->kind, 'patient' => $names[$j->patient_id], 'patientId' => $j->patient_id, 'claimId' => $j->claim_id])->all()),
            'log' => array_values($log->map(fn (LinkCall $c): array => ['id' => $c->id, 'what' => $c->what, 'result' => $c->result, 'ms' => $c->ms, 'at' => $c->created_at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i'), 'patient' => (string) ($names[$jobs[$c->job_id]->patient_id ?? ''] ?? '')])->all()),
        ];
    }

    /** @return array<string, mixed> Which centres can reach the medical aids. No patient, no claim, only the line */
    public function forHq(): array
    {
        $states = LinkState::query()->get()->keyBy('for_centre_id');
        $centres = Centre::query()->whereKey($states->keys()->all())->where('status', 'active')->orderBy('name')->get();
        $order = ['down' => 0, 'works' => 1, 'off' => 2];
        $rows = $centres->map(fn (Centre $c): array => ['id' => $c->id, 'name' => $c->name, 'state' => $states[$c->id]->state, 'service' => $states[$c->id]->service, 'workedAt' => $states[$c->id]->worked_at?->copy()->setTimezone(Country::zone())->format('Y-m-d H:i'), 'downSince' => $states[$c->id]->down_since?->copy()->setTimezone(Country::zone())->format('Y-m-d H:i'), 'waiting' => $states[$c->id]->waiting, 'lost' => $states[$c->id]->lost])
            ->sortBy(fn (array $r): string => $order[$r['state']].$r['name'])->values();

        return ['rows' => array_values($rows->take(300)->all()), 'numbers' => ['works' => $rows->where('state', 'works')->count(), 'down' => $rows->where('state', 'down')->count(), 'off' => $rows->where('state', 'off')->count(), 'waiting' => (int) $rows->sum('waiting')], 'active' => Centre::query()->where('status', 'active')->whereNull('practice_of')->count()];
    }

    /** @return array{state: string, tries: int, note: string, at: string, next: ?string} */
    private function job(LinkJob $j, Country $country): array
    {
        return ['state' => $j->state, 'tries' => $j->tries, 'note' => $j->note ?? '', 'at' => $j->created_at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i'), 'next' => $j->state === 'waiting' && $j->note !== null ? $j->next_at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i') : null];
    }
}
