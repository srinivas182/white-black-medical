<?php

declare(strict_types=1);

namespace App\ResultWatch;

use App\Activity\ActivityLog;
use App\Identity\HqMember;
use App\Refusal;
use App\Updates\Update;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * May the next centres get this function of results? The numbers of last night against what HQ wrote down as too much.
 *
 * @phpstan-type Look array{key: string, title: string, about: string, verdict: string, value: ?float, of: ?int, limit: ?int, source: string, by: string, on: ?string}
 */
final readonly class ResultWatch
{
    public function __construct(private ResultWatchRules $rules, private ActivityLog $log) {}

    /** Why the next wave has to wait, or null. Null also for every function that has nothing to do with results. */
    public function stops(string $update): ?string
    {
        if (! in_array($update, $this->rules->keys, true) || $this->rules->of($update) === []) {
            return null;
        }

        $at = $this->countedAt();

        if ($at === null || $at->lt(now()->subHours($this->rules->number('staleHours')))) {
            return 'The results were not counted in the last two days. The next step waits for new numbers.';
        }

        foreach ($this->looks($update) as $l) {
            if ($l['verdict'] === 'none') {
                return "Write down first what is too much: \"{$l['title']}\". It stands under Results.";
            }
        }

        return $this->bad($update);
    }

    /** Too much of something, in the words for a person. Null: no, or nobody can say. */
    public function bad(string $update, ?Update $row = null): ?string
    {
        // A person has looked after this count, and let it go on.
        if ($row !== null && $this->countedAt()?->lt($row->step_at) !== false) {
            return null;
        }

        foreach ($this->looks($update) as $l) {
            if ($l['verdict'] === 'bad') {
                return "{$l['title']}: more than {$l['limit']} of 100. Look under Results.";
            }
        }

        return null;
    }

    /** @return list<Look> */
    public function looks(?string $update = null): array
    {
        $row = DB::table('result_looks')->orderByDesc('day')->first();
        /** @var array<string, array{centres: int, of: int, bad: int}> $numbers */
        $numbers = $row === null ? [] : json_decode((string) $row->numbers, true, flags: JSON_THROW_ON_ERROR);
        $limits = $this->limits();
        $out = [];

        foreach ($update === null ? array_keys($this->rules->numbers) : $this->rules->of($update) as $key) {
            $n = $numbers[$key] ?? ['centres' => 0, 'of' => 0, 'bad' => 0];
            $limit = $limits[$key] ?? null;
            $part = $n['of'] === 0 ? null : 100 * $n['bad'] / $n['of'];
            // With few centres somebody could guess which one it is. The answer is still there, without the number.
            $shown = $n['centres'] >= $this->rules->number('leastCentres') && $n['of'] >= $this->rules->number('leastCases');
            $out[] = [
                'key' => $key, 'title' => $this->rules->numbers[$key]['title'], 'about' => $this->rules->numbers[$key]['about'],
                'verdict' => match (true) {
                    $limit === null => 'none', $n['of'] < $this->rules->number('enough') || $part === null => 'few', $part > (int) $limit->value => 'bad', default => 'good'
                },
                'value' => $shown && $part !== null ? round($part, 1) : null, 'of' => $shown ? $n['of'] : null, 'limit' => $limit === null ? null : (int) $limit->value, 'source' => $limit->source ?? '', 'by' => $limit->by ?? '', 'on' => $limit === null ? null : (string) $limit->created_at,
            ];
        }

        return $out;
    }

    public function set(string $key, ?int $value, string $source, HqMember $by): void
    {
        isset($this->rules->numbers[$key]) || throw new Refusal('There is no such number.');
        $value === null && ! isset($this->limits()[$key]) && throw new Refusal('It is empty already.');
        DB::table('result_limits')->insert(['key' => $key, 'value' => $value, 'source' => $source, 'by' => $by->name, 'created_at' => now()]);
        $this->log->hq($by, 'results.limit', ['item' => $this->rules->numbers[$key]['title'], 'value' => $value === null ? 'empty' : "{$value} of 100"]);
    }

    public function countedAt(): ?Carbon
    {
        $at = DB::table('result_looks')->max('counted_at');

        return $at === null ? null : Carbon::parse((string) $at);
    }

    /** @return array<string, object{key: string, value: int, source: string, by: string, created_at: string}> */
    private function limits(): array
    {
        /** @var array<string, object{key: string, value: int, source: string, by: string, created_at: string}> */
        return DB::table('result_limits')->whereIn('id', DB::table('result_limits')->groupBy('key')->selectRaw('max(id)'))->whereNotNull('value')->get()->keyBy('key')->all();
    }
}
