<?php

declare(strict_types=1);

namespace App\Watch;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/** How many pages, errors, slow pages and messages each minute. Never who, and never which page. In memory first, then in the database. */
final readonly class MinuteBook
{
    private const array WHAT = ['pages', 'errors', 'slow', 'sent', 'unsent'];

    public function __construct(private WatchRules $rules) {}

    public function page(bool $error, int $ms): void
    {
        $this->add('pages');
        $error && $this->add('errors');
        $ms >= $this->rules->slowMs && $this->add('slow');
    }

    public function message(bool $out): void
    {
        $this->add($out ? 'sent' : 'unsent');
    }

    /** Each minute gets a row, also a quiet one: a minute without a row means that nobody looked. */
    public function keep(): void
    {
        $now = now()->startOfMinute();

        foreach (range(5, 0) as $back) {
            $minute = $now->copy()->subMinutes($back);
            $new = [];

            foreach (self::WHAT as $what) {
                $name = self::name($what, $minute);
                $new[$what] = (int) Cache::get($name, 0);
                $new[$what] > 0 && Cache::decrement($name, $new[$what]);
            }

            ($back === 1 || array_sum($new) > 0) && DB::statement('insert into watch_minutes (minute, pages, errors, slow, sent, unsent) values (?, ?, ?, ?, ?, ?) on conflict (minute)
                do update set pages = watch_minutes.pages + excluded.pages, errors = watch_minutes.errors + excluded.errors, slow = watch_minutes.slow + excluded.slow, sent = watch_minutes.sent + excluded.sent, unsent = watch_minutes.unsent + excluded.unsent',
                [$minute, ...array_values($new)]);
        }

        DB::table('watch_minutes')->where('minute', '<', now()->subDays($this->rules->keepDays))->delete();
    }

    /** @return array{pages: int, errors: int, slow: int, sent: int, unsent: int} */
    public function sum(int $minutes): array
    {
        /** @var array{pages: int, errors: int, slow: int, sent: int, unsent: int} */
        return (array) DB::table('watch_minutes')->where('minute', '>=', now()->startOfMinute()->subMinutes($minutes))
            ->selectRaw('coalesce(sum(pages), 0)::int as pages, coalesce(sum(errors), 0)::int as errors, coalesce(sum(slow), 0)::int as slow, coalesce(sum(sent), 0)::int as sent, coalesce(sum(unsent), 0)::int as unsent')->first();
    }

    /** Counting may never break a page. When the memory is down, the page has its own trouble. */
    private function add(string $what): void
    {
        try {
            $name = self::name($what, now());
            Cache::add($name, 0, 900);
            Cache::increment($name);
        } catch (Throwable) {
            return;
        }
    }

    private static function name(string $what, Carbon $at): string
    {
        return "watch:{$what}:".$at->copy()->utc()->format('YmdHi');
    }
}
