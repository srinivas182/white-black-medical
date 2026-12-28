<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Country\CountryKit;
use App\Country\CountryLine;
use App\Updates\Update;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Opens the page Countries of HQ, with made-up people who have checked some points. */
#[Signature('demo:countries')]
#[Description('Open the page Countries on a test system')]
final class MakeDemoCountries extends Command
{
    /** Point, days ago, right or not. */
    private const array CHECKS = [['phone', 150, true], ['emergency', 118, true], ['languages', 117, true], ['currency', 84, true], ['days', 60, true], ['council', 31, true], ['id', 28, true], ['tax', 12, true], ['bill', 11, false]];

    public function handle(): int
    {
        if (app()->isProduction() || ! config()->boolean('platform.demo')) {
            $this->components->error('Only for test systems.');

            return self::FAILURE;
        }

        Update::query()->firstOrCreate(['key' => CountryKit::UPDATE], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        app()->forgetScopedInstances();
        DB::transaction(function (): void {
            DB::select("select pg_advisory_xact_lock(hashtext('country-ZA'))");

            if (CountryLine::query()->where('country', 'ZA')->exists()) {
                return;
            }

            $points = array_column(app(CountryKit::class)->page('ZA')['points'], null, 'key');

            foreach (self::CHECKS as [$key, $ago, $right]) {
                $line = new CountryLine(['country' => 'ZA', 'item' => $key, 'kind' => $right ? 'checked' : 'doubt', 'words' => $right ? '' : 'DEMO: The word for a credit note is missing', 'mark' => $points[$key]['mark'], 'person' => 'Made-up Person', 'source' => 'DEMO: a letter that does not exist', 'on_day' => now()->subDays($ago)->toDateString(), 'by' => 'Demo']);
                $line->created_at = now()->subDays($ago);
                $line->save();
            }
        });
        $this->components->info('The page is open.');

        return self::SUCCESS;
    }
}
