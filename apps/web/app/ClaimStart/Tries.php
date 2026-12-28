<?php

declare(strict_types=1);

namespace App\ClaimStart;

use App\Claims\Claim;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Writes down each time that a claim goes out, as it was then, and the first thing that came back.
 *
 * @phpstan-import-type Facts from ClaimTry
 */
final readonly class Tries
{
    public function leaves(Claim $claim, string $way, ?string $on = null): void
    {
        // Somebody went on by hand, and nothing was ever heard of the one before.
        $this->ends($claim, 'silent');
        $left = $on === null ? now() : Carbon::parse($on)->setTime(12, 0);
        ClaimTry::create(['claim_id' => $claim->id, 'number' => 1 + (int) ClaimTry::query()->where('claim_id', $claim->id)->max('number'), 'way' => $way, 'facts' => self::facts($claim, $left->toDateString()), 'left_at' => $left]);
    }

    /** Only the first thing that comes back counts. A claim from before this was built has no line, and that is fine. */
    public function ends(Claim $claim, string $result, string $reason = ''): void
    {
        ClaimTry::query()->where('claim_id', $claim->id)->whereNull('result')->orderByDesc('number')->first()?->update(['result' => $result, 'reason' => $reason === '' ? null : mb_substr($reason, 0, 300), 'ended_at' => now()]);
    }

    /** @return Facts */
    public static function facts(Claim $claim, string $on): array
    {
        $bill = $claim->bill->loadMissing('lines');
        $aid = $claim->packet['aid'] ?? $bill->details['medicalAid'] ?? [];
        $extra = $claim->extra ?? ['auth' => '', 'referral' => ''];

        return [
            'scheme' => trim((string) ($aid['scheme'] ?? '')), 'services' => array_values(array_unique($bill->lines->pluck('service_id')->map(fn (mixed $id): string => (string) $id)->all())),
            'auth' => trim($extra['auth']) !== '', 'referral' => trim($extra['referral']) !== '', 'dependant' => trim((string) ($aid['dependant'] ?? '')) !== '',
            'codes' => count($claim->codes ?? []), 'days' => max(0, (int) Carbon::parse($claim->day)->diffInDays(Carbon::parse($on), false)), 'cents' => $bill->total_cents,
        ];
    }

    /**
     * The first time of each claim that has an answer, newest first. What we stopped ourselves counts for nothing.
     *
     * @return Collection<int, ClaimTry>
     */
    public function first(Carbon $since, int $most): Collection
    {
        return ClaimTry::query()->whereNotNull('result')->where('result', '<>', 'stopped')->where('ended_at', '>=', $since)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('claim_tries as b')->whereColumn('b.claim_id', 'claim_tries.claim_id')->whereColumn('b.number', '<', 'claim_tries.number')->where(fn ($q) => $q->whereNull('b.result')->orWhere('b.result', '<>', 'stopped')))
            ->orderByDesc('ended_at')->orderByDesc('id')->limit($most)->get()->toBase();
    }
}
