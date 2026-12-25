<?php

declare(strict_types=1);

namespace App\Updates;

use App\Centres\Centre;
use App\Shop\Vendor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Counts pages, errors and slow pages of centres with and without an update. In memory first, each minute into the database. */
final readonly class UpdateCounter
{
    private const array WHAT = ['pages', 'errors', 'slow'];

    public function __construct(private Updates $updates, private UpdateRules $rules) {}

    public function count(Centre|Vendor $centre, string $page, bool $error, int $ms): void
    {
        foreach ($this->updates->out() as $update) {
            if (! $this->rules->isFor($update->key, $centre)) {
                continue;
            }

            $with = Updates::inside($update, $centre);
            $this->add($update, $with, 'pages');
            $error && $this->add($update, $with, 'errors');
            $ms >= $this->rules->number('slowMs') && $this->add($update, $with, 'slow');
            $error && $with && DB::table('update_errors')->insert(['update_key' => $update->key, ($centre instanceof Vendor ? 'for_vendor_id' : 'for_centre_id') => $centre->id, 'page' => mb_substr($page, 0, 160), 'created_at' => now()]);
        }
    }

    /** Moves what was counted into the database. What is counted in the same moment stays for the next time. */
    public function keep(): void
    {
        foreach (Update::query()->whereIn('state', ['running', 'paused', 'back'])->get() as $update) {
            // The step before, and the hour before: a page may have begun there.
            foreach ([[$update->step - 1, now()->subHour()], [$update->step - 1, now()], [$update->step, now()->subHour()], [$update->step, now()]] as [$step, $moment]) {
                foreach ([true, false] as $with) {
                    $new = [];

                    foreach (self::WHAT as $what) {
                        $name = self::name($update->key, $step, $with, $what, $moment);
                        $new[$what] = (int) Cache::get($name, 0);
                        $new[$what] > 0 && Cache::decrement($name, $new[$what]);
                    }

                    array_sum($new) > 0 && DB::statement('insert into update_counts (update_key, step, hour, with_it, pages, errors, slow) values (?, ?, ?, ?, ?, ?, ?) on conflict (update_key, step, hour, with_it)
                        do update set pages = update_counts.pages + excluded.pages, errors = update_counts.errors + excluded.errors, slow = update_counts.slow + excluded.slow',
                        [$update->key, $step, $moment->copy()->startOfHour(), $with, $new['pages'], $new['errors'], $new['slow']]);
                }
            }
        }
    }

    private function add(Update $update, bool $with, string $what): void
    {
        $name = self::name($update->key, $update->step, $with, $what, now());
        Cache::add($name, 0, now()->addHours(3));
        Cache::increment($name);
    }

    private static function name(string $key, int $step, bool $with, string $what, Carbon $at): string
    {
        return "update:{$key}:{$step}:".($with ? 'with' : 'without').":{$what}:".$at->copy()->utc()->format('YmdH');
    }
}
