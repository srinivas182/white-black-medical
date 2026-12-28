<?php

declare(strict_types=1);

namespace App\ClaimTrial;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Claims\Claim;
use App\Claims\ClaimAnswer;
use App\Claims\ClaimAnswers;
use App\Claims\ClaimLink;
use App\Country\Country;
use App\Prices\Money;
use App\Updates\Updates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Two systems for the same claims, until they say the same for long enough. A person types what the other one says, before seeing ours.
 *
 * @phpstan-import-type Sum from ExactMoney
 */
final readonly class SideBySide
{
    public const string UPDATE = 'claims-trial';

    public function __construct(private TrialRules $rules, private ExactMoney $money, private ClaimLink $link, private ClaimAnswers $answers, private Updates $updates) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre) && $this->link->on($centre) && $this->answers->on($centre);
    }

    /** @return array<string, mixed> */
    public function page(Centre $centre): array
    {
        $country = Country::of($centre->country);
        $claims = $this->claims()->with(['bill.lines', 'bill.payments', 'bill.creditNote'])->orderByDesc('day')->orderByDesc('id')->limit($this->rules->sideMost)->get()->toBase();
        $money = $this->money->of($claims);
        $sides = $this->sides(array_values($claims->map(fn (Claim $c): string => $c->id)->all()));
        $said = ClaimAnswer::query()->whereIn('claim_id', $claims->pluck('id')->all())->get()->toBase()->groupBy('claim_id');
        $names = StaffMember::query()->pluck('name', 'id');
        $does = array_column($this->rules->aids, 'does', 'scheme');
        $rows = $claims->map(function (Claim $c) use ($sides, $said, $names, $country): array {
            $side = $sides->get($c->id);
            $ours = self::ours($c, $said->get($c->id) ?? collect());
            $moved = $side !== null && ($side->our_kind !== $ours['kind'] || $side->our_cents !== $ours['cents']);

            return [
                'id' => $c->id, 'bill' => $c->bill->number, 'patient' => (string) $c->bill->details['patient'], 'scheme' => (string) ($c->bill->details['medicalAid']['scheme'] ?? ''), 'day' => $c->day, 'cents' => $c->bill->total_cents,
                // Ours is shown only after somebody has typed theirs, else everybody copies.
                'state' => $side === null ? 'todo' : ($moved ? 'moved' : ($side->reason === null ? 'same' : 'differs')), 'ours' => $side === null ? null : $ours,
                'theirs' => $side === null ? null : ['kind' => $side->kind, 'cents' => $side->cents, 'reason' => $side->reason, 'words' => (string) $side->words, 'by' => (string) $names->get($side->made_by), 'at' => $side->created_at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i')],
                'order' => $side->id ?? 0,
            ];
        });
        $order = ['moved' => 0, 'differs' => 1, 'todo' => 2, 'same' => 3];
        $schemes = $rows->groupBy('scheme')->map(fn (Collection $some, string $name): array => $this->scheme($name, $some, $money['sums'], $does[$name] ?? ''))->sortByDesc('many')->values();
        $bills = $rows->pluck('bill', 'id');
        $total = $this->sum(array_values($money['sums']));

        return [
            'rows' => array_values($rows->sortBy(fn (array $r): array => [$order[$r['state']], $r['state'] === 'differs' && $this->rules->reasons[(string) ($r['theirs']['reason'] ?? 'open')]['breaks'] ? 0 : 1, -$r['bill']])->map(fn (array $r): array => array_diff_key($r, ['order' => 0]))->all()),
            'gone' => $this->gone(), 'schemes' => $schemes->all(), 'aim' => $this->rules->aim, 'days' => $this->rules->sideDays,
            'numbers' => ['many' => $rows->count(), 'done' => $rows->where('state', 'same')->count() + $rows->where('state', 'differs')->count(), 'same' => $rows->where('state', 'same')->count(), 'open' => $rows->where('state', 'moved')->count() + $rows->filter(fn (array $r): bool => $r['state'] === 'differs' && $this->rules->reasons[(string) ($r['theirs']['reason'] ?? 'open')]['breaks'])->count()],
            'money' => ['sum' => $total, 'fits' => $total['asked'] === $total['came'] + $total['own'] + $total['credited'] + $total['open'], 'looked' => $claims->count(), 'items' => array_map(fn (array $i): array => [...$i, 'bill' => $bills[$i['claimId']]], array_slice($money['items'], 0, 60)), 'more' => max(0, count($money['items']) - 60)],
        ];
    }

    /**
     * What the other system says. When ours says something else, a reason has to stand beside it.
     *
     * @return bool Is it the same?
     */
    public function say(string $id, string $kind, int $cents, ?string $reason, string $words, Centre $centre, StaffMember $me): bool
    {
        $claim = $this->claims()->with('bill.payments')->lockForUpdate()->findOrFail($id);
        $total = $claim->bill->total_cents;
        $cents = match ($kind) {
            'paid' => $total, 'less' => $cents, default => 0,
        };
        $kind === 'less' && ($cents <= 0 || $cents >= $total) && throw ValidationException::withMessages(['amount' => 'A part is more than nothing, and less than '.Money::text($total, Country::of($centre->country)->sign).'.']);
        $ours = self::ours($claim, ClaimAnswer::query()->where('claim_id', $claim->id)->get()->toBase());
        $same = $ours['kind'] === $kind && $ours['cents'] === $cents;

        if (! $same && $reason === null) {
            throw ValidationException::withMessages(['reason' => 'Ours says: '.$this->rules->kinds[$ours['kind']].($ours['kind'] === 'less' ? ', '.Money::text($ours['cents'], Country::of($centre->country)->sign) : '').'. Look at both, and choose why.']);
        }

        ! $same && $reason === 'ours' && mb_strlen($words) < 5 && throw ValidationException::withMessages(['words' => 'Write what is wrong, so that we can repair it.']);
        ClaimSide::create(['claim_id' => $claim->id, 'kind' => $kind, 'cents' => $cents, 'our_kind' => $ours['kind'], 'our_cents' => $ours['cents'], 'reason' => $same ? null : $reason, 'words' => $same || $words === '' ? null : $words, 'made_by' => $me->id]);

        return $same;
    }

    /**
     * All that this medical aid pays for the claim, so far. A second answer adds to the first.
     *
     * @param  Collection<int, ClaimAnswer>  $answers
     * @return array{kind: string, cents: int}
     */
    public static function ours(Claim $claim, Collection $answers): array
    {
        $now = $answers->firstWhere('id', $claim->answer_id);
        $undone = $claim->bill->payments->pluck('undoes_id')->filter()->all();
        $cents = (int) $answers->filter(fn (ClaimAnswer $a): bool => $a->kind !== 'needs' && ($a->id === $claim->answer_id || ($a->confirmed_at !== null && ! in_array($a->payment_id, $undone, true))))->sum('cents');

        return match (true) {
            $claim->state === 'open' => ['kind' => 'refused', 'cents' => 0],
            $now === null => ['kind' => 'wait', 'cents' => 0],
            $now->kind === 'needs' => ['kind' => 'needs', 'cents' => 0],
            $cents >= $claim->bill->total_cents => ['kind' => 'paid', 'cents' => $claim->bill->total_cents],
            default => ['kind' => $cents > 0 ? 'less' : 'none', 'cents' => $cents],
        };
    }

    /** @return list<array<string, mixed>> The bill is cancelled, and the medical aid can still pay the claim */
    private function gone(): array
    {
        return array_values(Claim::query()->with('bill')->where('state', 'gone')->where('created_at', '>=', now()->subDays($this->rules->sideDays))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('link_jobs as j')->join('link_calls as l', 'l.job_id', '=', 'j.id')->whereColumn('j.claim_id', 'claims.id')->where(['j.kind' => 'send', 'l.what' => 'send']))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('link_jobs as j')->whereColumn('j.claim_id', 'claims.id')->where(['j.kind' => 'back', 'j.state' => 'done']))
            ->orderByDesc('day')->orderByDesc('id')->limit(50)->get()->map(fn (Claim $c): array => ['id' => $c->id, 'bill' => $c->bill->number, 'patient' => (string) $c->bill->details['patient'], 'scheme' => (string) ($c->bill->details['medicalAid']['scheme'] ?? ''), 'cents' => $c->bill->total_cents])->all());
    }

    /** @return Builder<Claim> Claims that went out, also those that came back refused */
    private function claims(): Builder
    {
        return Claim::query()->where('created_at', '>=', now()->subDays($this->rules->sideDays))->where(fn (Builder $q) => $q->whereIn('state', ['given', 'going'])->orWhere(fn (Builder $q) => $q->where('state', 'open')->whereNotNull('back_until')));
    }

    /**
     * @param  list<string>  $claims
     * @return Collection<string, ClaimSide> The newest one of each claim
     */
    private function sides(array $claims): Collection
    {
        return ClaimSide::query()->whereIn('id', ClaimSide::query()->whereIn('claim_id', $claims)->groupBy('claim_id')->selectRaw('max(id)'))->get()->toBase()->keyBy('claim_id');
    }

    /**
     * @param  Collection<int, covariant array<string, mixed>>  $rows
     * @param  array<string, Sum>  $sums
     * @return array<string, mixed>
     */
    private function scheme(string $name, Collection $rows, array $sums, string $does): array
    {
        $inRow = 0;

        // The newest first, until one where our program was wrong, or where nobody knows why.
        foreach ($rows->where('order', '>', 0)->sortByDesc('order') as $r) {
            if ($r['state'] === 'moved') {
                continue;
            }

            if ($r['state'] === 'differs' && $this->rules->reasons[$r['theirs']['reason']]['breaks']) {
                break;
            }

            $inRow += $r['state'] === 'same' ? 1 : 0;
        }

        return ['name' => $name, 'does' => $does, 'many' => $rows->count(), 'inRow' => $inRow, 'enough' => $inRow >= $this->rules->aim, ...$this->sum(array_values(array_intersect_key($sums, $rows->pluck('id', 'id')->all())))];
    }

    /**
     * @param  list<Sum>  $sums
     * @return Sum
     */
    private function sum(array $sums): array
    {
        return ['asked' => (int) array_sum(array_column($sums, 'asked')), 'said' => (int) array_sum(array_column($sums, 'said')), 'came' => (int) array_sum(array_column($sums, 'came')), 'own' => (int) array_sum(array_column($sums, 'own')), 'credited' => (int) array_sum(array_column($sums, 'credited')), 'open' => (int) array_sum(array_column($sums, 'open'))];
    }
}
