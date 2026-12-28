<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\ClaimStart\ClaimOpen;
use App\ClaimStart\ClaimWatch;
use App\Country\Country;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** What HQ would see with the first centres. Every number is made up, and nothing of it goes anywhere. */
#[Signature('demo:claims-live')]
#[Description('Fill the page Claims live on a test system')]
final class MakeDemoClaimsLive extends Command
{
    public function handle(): int
    {
        if (app()->isProduction() || ! config()->boolean('platform.demo')) {
            $this->components->error('Only for test systems.');

            return self::FAILURE;
        }

        DB::transaction(function (): void {
            DB::select("select pg_advisory_xact_lock(hashtext('demo:claims-live'))");
            // Centres with a link of their own show the truth. Another test may look at one of them now.
            $needs = [[], ['no_side'], [], [], ['no_list'], [], [], ['no_certificate', 'no_aid', 'no_side'], ['no_number', 'no_doctor'], ['no_link', 'no_number', 'no_side']];

            foreach (DB::table('centres')->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->whereNull('practice_of')->whereNotIn('id', DB::table('claim_links')->select('for_centre_id'))->orderByDesc('created_at')->orderByDesc('id')->limit(10)->pluck('id') as $i => $id) {
                $known = 24 + 7 * $i;
                DB::table('claim_needs')->upsert([['for_centre_id' => $id, 'service' => $i < 9 ? 'demo' : '', 'needs' => json_encode($needs[$i], JSON_THROW_ON_ERROR), 'numbers' => json_encode(['sent' => $known + 6, 'refused' => $i % 3, 'known' => $known, 'paid' => $known - 2 - $i, 'lost' => $i === 3 ? 1 : 0, 'waits' => 4 + $i], JSON_THROW_ON_ERROR), 'counted_at' => now()]], ['for_centre_id'], ['service', 'needs', 'numbers', 'counted_at']);
                app(ClaimWatch::class)->openNow() < 6 && ClaimOpen::now((string) $id) === null && ClaimOpen::create(['for_centre_id' => $id, 'open' => true, 'agreed' => 'Dr Naledi Mokoena', 'words' => $needs[$i] === [] ? '' : 'DEMO: A new practice, there is no old system', 'by' => 'Lindiwe Maseko']);
            }

            $from = Carbon::now(Country::zone())->startOfWeek()->subWeeks(7);
            $weeks = [];

            foreach ([18, 24, 31, 29, 38, 42, 47, 21] as $i => $n) {
                $weeks[$from->copy()->addWeeks($i)->toDateString()] = ['centres' => $i === 0 ? 3 : 6, 'known' => $n, 'paid' => intdiv($n * (74 + 2 * $i), 100)];
            }

            $json = fn (array $what): string => json_encode($what, JSON_THROW_ON_ERROR);
            DB::table('claim_nights')->upsert([[
                'day' => Country::here()->today()->toDateString(), 'counted_at' => now(), 'weeks' => $json($weeks),
                'numbers' => $json(['refused' => ['centres' => 6, 'of' => 231, 'bad' => 9], 'silent' => ['centres' => 6, 'of' => 240, 'bad' => 1], 'first' => ['centres' => 6, 'of' => 148, 'bad' => 19], 'late' => ['centres' => 5, 'of' => 61, 'bad' => 2]]),
                'schemes' => $json(['Test Aid Fast' => ['centres' => 6, 'of' => 71, 'paid' => 67, 'waits' => 1_840_000], 'Test Aid Careful' => ['centres' => 6, 'of' => 48, 'paid' => 36, 'waits' => 2_215_000], 'Other medical aids' => ['centres' => 5, 'of' => 24, 'paid' => 21, 'waits' => 610_000], 'Test Aid Slow' => ['centres' => 2, 'of' => 5, 'paid' => 2, 'waits' => 330_000]]),
            ]], ['day'], ['numbers', 'schemes', 'weeks', 'counted_at']);
        });
        $this->components->info('Filled.');

        return self::SUCCESS;
    }
}
