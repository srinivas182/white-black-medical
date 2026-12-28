<?php

declare(strict_types=1);

namespace App\ClaimStart;

use App\Centres\Centre;
use App\Claims\Claim;
use App\Claims\ClaimDesk;
use App\Claims\ClaimRules;
use App\Claims\LinkJob;
use App\Claims\SwitchGate;
use App\ClaimTrial\SwitchAid;
use App\ClaimTrial\TrialRules;
use App\Country\Country;
use App\Tenancy\CentreContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Once a night, centre by centre: how claims do, and what a centre still needs. Only sums leave a centre. */
final readonly class ClaimMeasure
{
    /** A name that a centre typed by itself is never shown to HQ. */
    public const string OTHER = 'Other medical aids';

    public function __construct(private ClaimStartRules $rules, private ClaimRules $claims, private TrialRules $trial, private ClaimDesk $desk, private ClaimNeeds $needs, private Tries $tries, private CentreContext $context) {}

    public function run(): int
    {
        $known = $this->known();
        [$numbers, $schemes, $weeks, $rows] = [[], [], [], []];

        foreach (Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->whereNull('practice_of')->lazyById(200) as $centre) {
            if (! $this->desk->on($centre)) {
                continue;
            }

            try {
                [$need, $found] = $this->context->run($centre->id, fn (): array => [$this->needs->of($centre), $this->centre($known)]);
            } catch (Throwable $e) {
                // One centre with a problem must not stop the others.
                report($e);

                continue;
            }

            $rows[] = ['for_centre_id' => $centre->id, 'service' => $need['service'], 'needs' => json_encode($need['needs'], JSON_THROW_ON_ERROR), 'numbers' => json_encode($found['own'], JSON_THROW_ON_ERROR), 'counted_at' => now()];
            $numbers = $this->add($numbers, $found['numbers']);
            $schemes = $this->add($schemes, $found['schemes']);
            $weeks = $this->add($weeks, $found['weeks']);
        }

        DB::transaction(function () use ($numbers, $schemes, $weeks, $rows): void {
            DB::table('claim_needs')->delete();
            array_map(fn (array $some) => DB::table('claim_needs')->insert($some), array_chunk($rows, 500));
            $json = fn (array $what): string => json_encode((object) $what, JSON_THROW_ON_ERROR);
            DB::table('claim_nights')->upsert([['day' => Country::here()->today()->toDateString(), 'numbers' => $json($numbers), 'schemes' => $json($schemes), 'weeks' => $json($weeks), 'counted_at' => now()]], ['day'], ['numbers', 'schemes', 'weeks', 'counted_at']);
            DB::table('claim_nights')->where('day', '<', Country::here()->today()->subDays(400)->toDateString())->delete();
        });

        return count($rows);
    }

    /**
     * @param  array<string, string>  $known
     * @return array{own: array<string, int>, numbers: array<string, array<string, int>>, schemes: array<string, array<string, int>>, weeks: array<string, array<string, int>>}
     */
    private function centre(array $known): array
    {
        $since = now()->subDays($this->rules->number('days'));
        $from = Carbon::now(Country::zone())->startOfWeek()->subWeeks($this->rules->number('weeks') - 1);
        $left = ClaimTry::query()->where('left_at', '>=', $since)->where(fn ($q) => $q->whereNull('result')->orWhere('result', '<>', 'stopped'))->get(['id', 'centre_id', 'claim_id', 'way', 'result'])->toBase();
        $link = $left->where('way', 'link');
        $lost = LinkJob::query()->where(['kind' => 'send', 'state' => 'lost'])->whereIn('claim_id', $link->whereNull('result')->pluck('claim_id')->all())->count();
        $first = $this->tries->first($since->min($from), $this->rules->number('backMost'));
        $known30 = $first->filter(fn (ClaimTry $t): bool => $t->ended_at?->gte($since) ?? false);
        $paid = $known30->where('result', 'paid')->count();
        $wait = $this->claims->answers['waitDays'];
        // Old enough that an answer has to be there.
        $old = ClaimTry::query()->whereBetween('left_at', [now()->subDays($wait)->subDays($this->rules->number('days')), now()->subDays($wait)])->where(fn ($q) => $q->whereNull('result')->orWhere('result', '<>', 'stopped'))->get(['id', 'centre_id', 'result'])->toBase();
        $open = Claim::query()->with('bill')->where('state', 'given')->whereNull('answer_id')->limit(5000)->get()->toBase();
        $schemes = $weeks = [];
        $name = fn (string $scheme): string => $known[SwitchGate::plain($scheme)] ?? self::OTHER;

        foreach ($known30 as $t) {
            $schemes = $this->plus($schemes, $name($t->facts['scheme']), ['of' => 1, 'paid' => $t->result === 'paid' ? 1 : 0, 'waits' => 0]);
        }

        foreach ($open as $c) {
            $schemes = $this->plus($schemes, $name((string) ($c->bill->details['medicalAid']['scheme'] ?? '')), ['of' => 0, 'paid' => 0, 'waits' => $c->bill->total_cents]);
        }

        foreach ($first as $t) {
            $weeks = $this->plus($weeks, (string) $t->ended_at?->copy()->setTimezone(Country::zone())->startOfWeek()->toDateString(), ['known' => 1, 'paid' => $t->result === 'paid' ? 1 : 0]);
        }

        $one = fn (int $of, int $bad): array => ['centres' => $of > 0 ? 1 : 0, 'of' => $of, 'bad' => $bad];

        return [
            'own' => ['sent' => $left->count(), 'refused' => $link->where('result', 'refused')->count(), 'known' => $known30->count(), 'paid' => $paid, 'lost' => $lost, 'waits' => $open->count()],
            'numbers' => ['refused' => $one($link->whereNotNull('result')->count(), $link->where('result', 'refused')->count()), 'silent' => $one($link->count(), $lost + $link->where('result', 'silent')->count()), 'first' => $one($known30->count(), $known30->count() - $paid), 'late' => $one($old->count(), $old->whereNull('result')->count())],
            'schemes' => array_map(fn (array $s): array => ['centres' => 1, ...$s], $schemes), 'weeks' => array_map(fn (array $w): array => ['centres' => 1, ...$w], $weeks),
        ];
    }

    /** @return array<string, string> Names that HQ has written itself */
    private function known(): array
    {
        return SwitchAid::query()->orderBy('created_at')->pluck('scheme')->concat(array_column($this->trial->aids, 'scheme'))->mapWithKeys(fn (mixed $s): array => [SwitchGate::plain((string) $s) => (string) $s])->all();
    }

    /**
     * @param  array<string, array<string, int>>  $all
     * @param  array<string, array<string, int>>  $more
     * @return array<string, array<string, int>>
     */
    private function add(array $all, array $more): array
    {
        foreach ($more as $key => $row) {
            $all = $this->plus($all, $key, $row);
        }

        return $all;
    }

    /**
     * @param  array<string, array<string, int>>  $all
     * @param  array<string, int>  $row
     * @return array<string, array<string, int>>
     */
    private function plus(array $all, string $key, array $row): array
    {
        foreach ($row as $what => $n) {
            $all[$key][$what] = ($all[$key][$what] ?? 0) + $n;
        }

        return $all;
    }
}
