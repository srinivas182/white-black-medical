<?php

declare(strict_types=1);

namespace App\ClaimStart;

use App\Activity\ActivityLog;
use App\Identity\HqMember;
use App\Refusal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** The claims of last night against what HQ wrote down as too much. A bad number keeps the next centre waiting. It stops no claim. */
final readonly class ClaimWatch
{
    /** Not of 100: how many centres may be open at the same time. */
    public const string MOST = 'most';

    public function __construct(private ClaimStartRules $rules, private ActivityLog $log) {}

    /** Why the next centre has to wait. Null: it can begin. */
    public function stops(): ?string
    {
        $at = $this->countedAt();

        if ($at === null || $at->lt(now()->subHours($this->rules->number('staleHours')))) {
            return 'The claims were not counted in the last two days. The next centre waits for new numbers.';
        }

        $looks = array_column($this->looks(), null, 'verdict');

        if (isset($looks['bad'])) {
            return "{$looks['bad']['title']}: more than {$looks['bad']['limit']} of 100. Look at that first.";
        }

        if (isset($looks['none'])) {
            return "Write down first what is too much: \"{$looks['none']['title']}\".";
        }

        $most = $this->most()['value'];

        return $this->openNow() < $most ? null : ($most === 1 ? 'One centre is' : "{$most} centres are").' open, and no more may be now. Look how they do, and write down how many there may be.';
    }

    /** @return list<array{key: string, title: string, about: string, verdict: string, value: ?float, of: ?int, limit: ?int, source: string, by: string, on: ?string}> */
    public function looks(): array
    {
        $row = DB::table('claim_nights')->orderByDesc('day')->first();
        /** @var array<string, array{centres: int, of: int, bad: int}> $numbers */
        $numbers = $row === null ? [] : json_decode((string) $row->numbers, true, flags: JSON_THROW_ON_ERROR);
        $limits = $this->limits();
        $out = [];

        foreach ($this->rules->numbers as $key => $words) {
            $n = $numbers[$key] ?? ['centres' => 0, 'of' => 0, 'bad' => 0];
            $limit = $limits[$key] ?? null;
            $part = $n['of'] === 0 ? null : 100 * $n['bad'] / $n['of'];
            $shown = $n['centres'] >= $this->rules->number('leastCentres') && $n['of'] >= $this->rules->number('leastCases');
            $out[] = [
                'key' => $key, 'title' => $words['title'], 'about' => $words['about'],
                'verdict' => match (true) {
                    $limit === null => 'none', $part === null || $n['of'] < $this->rules->number('enough') => 'few', $part > (int) $limit->value => 'bad', default => 'good'
                },
                'value' => $shown && $part !== null ? round($part, 1) : null, 'of' => $shown ? $n['of'] : null, 'limit' => $limit === null ? null : (int) $limit->value, 'source' => $limit->source ?? '', 'by' => $limit->by ?? '', 'on' => $limit === null ? null : (string) $limit->created_at,
            ];
        }

        return $out;
    }

    /** @return array{value: int, source: string, by: string} The plan says ten, until a person writes another number */
    public function most(): array
    {
        $limit = $this->limits()[self::MOST] ?? null;

        return ['value' => $limit === null ? $this->rules->number('first') : (int) $limit->value, 'source' => $limit->source ?? '', 'by' => $limit->by ?? ''];
    }

    public function set(string $key, ?int $value, string $source, HqMember $by): void
    {
        $key === self::MOST || isset($this->rules->numbers[$key]) || throw new Refusal('There is no such number.');
        $value === null && ! isset($this->limits()[$key]) && throw new Refusal('It is empty already.');
        DB::table('claim_limits')->insert(['key' => $key, 'value' => $value, 'source' => $source, 'by' => $by->name, 'created_at' => now()]);
        $this->log->hq($by, 'claims.limit', ['item' => $this->rules->numbers[$key]['title'] ?? 'Centres with real claims', 'value' => $value === null ? 'empty' : (string) $value]);
    }

    public function openNow(): int
    {
        return ClaimOpen::query()->whereIn('id', ClaimOpen::query()->groupBy('for_centre_id')->selectRaw('max(id)'))->where('open', true)->count();
    }

    public function countedAt(): ?Carbon
    {
        $at = DB::table('claim_nights')->max('counted_at');

        return $at === null ? null : Carbon::parse((string) $at);
    }

    /** @return array<string, object{key: string, value: int, source: string, by: string, created_at: string}> */
    private function limits(): array
    {
        /** @var array<string, object{key: string, value: int, source: string, by: string, created_at: string}> */
        return DB::table('claim_limits')->whereIn('id', DB::table('claim_limits')->groupBy('key')->selectRaw('max(id)'))->whereNotNull('value')->get()->keyBy('key')->all();
    }
}
