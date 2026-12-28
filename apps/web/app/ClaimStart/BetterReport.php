<?php

declare(strict_types=1);

namespace App\ClaimStart;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Claims\SwitchGate;
use App\Country\Country;
use App\Patients\Patient;
use App\Prices\Service;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** For a centre: how many claims are paid at the first try, what comes back most, and what its own checks do. */
final readonly class BetterReport
{
    private const int REASONS = 5;

    public function __construct(private ClaimStartRules $rules, private Tries $tries) {}

    /** @return array<string, mixed> */
    public function page(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $tries = $this->tries->first(now()->subDays($this->rules->number('backDays')), $this->rules->number('backMost'));
        $recent = $tries->filter(fn (ClaimTry $t): bool => $t->ended_at?->gte(now()->subDays($this->rules->number('days'))) ?? false);
        $bad = $tries->where('result', '<>', 'paid');
        $names = StaffMember::query()->pluck('name', 'id');
        $services = Service::query()->orderBy('name')->get(['id', 'centre_id', 'name']);

        return [
            'aim' => $this->rules->number('aim'), 'days' => $this->rules->number('days'), 'back' => $this->rules->number('backDays'), 'few' => $this->rules->number('fewWarnings'),
            'numbers' => ['known' => $recent->count(), 'paid' => $recent->where('result', 'paid')->count(), 'waits' => ClaimTry::query()->whereNull('result')->count(), 'all' => $tries->count(), 'bad' => $bad->count()],
            'weeks' => $this->weeks($tries, $country), 'kinds' => $bad->countBy('result')->sortDesc()->all(), 'reasons' => $this->reasons($bad),
            'checks' => array_values(OwnCheck::query()->where('state', '<>', 'off')->orderByDesc('created_at')->orderByDesc('id')->get()->map(fn (OwnCheck $c): array => $this->check($c, $tries, $names, $services, $country, $me))->all()),
            'off' => array_values(OwnCheck::query()->where('state', 'off')->orderByDesc('off_at')->orderByDesc('id')->limit(5)->get()->map(fn (OwnCheck $c): array => ['id' => $c->id, 'words' => $c->words, 'by' => (string) $names->get((string) $c->off_by), 'day' => (string) $c->off_at?->copy()->setTimezone($country->timezone)->toDateString()])->all()),
            'schemes' => $this->schemes($tries), 'services' => array_values($services->map(fn (Service $s): array => ['id' => $s->id, 'name' => $s->name])->all()),
        ];
    }

    /**
     * @param  Collection<int, ClaimTry>  $tries
     * @param  Collection<array-key, mixed>  $names
     * @param  Collection<int, Service>  $services
     * @return array<string, mixed>
     */
    private function check(OwnCheck $c, Collection $tries, Collection $names, Collection $services, Country $country, StaffMember $me): array
    {
        return [
            'id' => $c->id, 'words' => $c->words, 'scheme' => $c->scheme, 'service' => $c->service_id === null ? null : (string) $services->firstWhere('id', $c->service_id)?->name, 'what' => $c->what, 'number' => $c->number,
            'state' => $c->state, 'by' => (string) $names->get($c->made_by), 'day' => $c->created_at->copy()->setTimezone($country->timezone)->toDateString(), 'onBy' => $c->on_by === null ? null : (string) $names->get($c->on_by), 'mine' => $c->made_by === $me->id,
            ...OwnChecks::would($c, $tries),
        ];
    }

    /**
     * @param  Collection<int, ClaimTry>  $tries
     * @return array{labels: list<string>, paid: list<int>, back: list<int>}
     */
    private function weeks(Collection $tries, Country $country): array
    {
        $from = Carbon::now($country->timezone)->startOfWeek()->subWeeks($this->rules->number('weeks') - 1);
        $weeks = array_map(fn (int $i): Carbon => $from->copy()->addWeeks($i), range(0, $this->rules->number('weeks') - 1));
        $by = $tries->groupBy(fn (ClaimTry $t): string => (string) $t->ended_at?->copy()->setTimezone($country->timezone)->startOfWeek()->toDateString());
        $of = fn (Carbon $w, bool $paid): int => ($by->get($w->toDateString()) ?? collect())->filter(fn (ClaimTry $t): bool => ($t->result === 'paid') === $paid)->count();

        return ['labels' => array_map(fn (Carbon $w): string => $w->format('j M'), $weeks), 'paid' => array_map(fn (Carbon $w): int => $of($w, true), $weeks), 'back' => array_map(fn (Carbon $w): int => $of($w, false), $weeks)];
    }

    /**
     * @param  Collection<int, ClaimTry>  $bad
     * @return list<array{words: string, scheme: string, many: int, result: string}>
     */
    private function reasons(Collection $bad): array
    {
        $groups = $bad->groupBy(fn (ClaimTry $t): string => SwitchGate::plain($t->facts['scheme']).'|'.mb_strtolower(trim((string) $t->reason)).'|'.($t->reason === null ? $t->result : ''));

        return array_values($groups->map(function (Collection $some): array {
            /** @var ClaimTry $one */
            $one = $some->firstOrFail();

            return ['words' => (string) $one->reason, 'scheme' => $one->facts['scheme'], 'many' => $some->count(), 'result' => (string) $one->result];
        })->sortBy(fn (array $r): array => [-$r['many'], $r['scheme'], $r['words']])->take(self::REASONS)->all());
    }

    /**
     * @param  Collection<int, ClaimTry>  $tries
     * @return list<string> As this centre writes them
     */
    private function schemes(Collection $tries): array
    {
        $files = Patient::query()->where('payer', 'medical_aid')->latest('updated_at')->latest('id')->limit(500)->get()->map(fn (Patient $p): string => (string) ($p->medical_aid['scheme'] ?? ''));

        return array_values($tries->map(fn (ClaimTry $t): string => $t->facts['scheme'])->concat($files)->filter()->unique(fn (string $s): string => SwitchGate::plain($s))->sort()->all());
    }
}
