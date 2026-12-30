<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Centres\Centre;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Made-up first weeks of hospitals, for the page Hospitals of HQ. */
#[Signature('demo:hospitals {phone : Phone of somebody of HQ}')]
#[Description('Fill the page Hospitals on a test system')]
final class MakeDemoHospitals extends Command
{
    public function handle(): int
    {
        if (app()->isProduction() || ! config()->boolean('platform.demo')) {
            $this->components->error('Only for test systems.');

            return self::FAILURE;
        }

        $me = HqMember::query()->firstWhere('account_id', Account::forPhone(Phone::from((string) $this->argument('phone')))->id);

        if ($me === null) {
            $this->components->error('This phone needs a place at HQ.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($me): void {
            DB::select("select pg_advisory_xact_lock(hashtext('demo:hospitals'))");
            $today = Country::here()->today();
            $new = Centre::query()->where(['status' => 'active', 'package' => 'hospital'])->whereNull('practice_of')->whereNotIn('id', DB::table('hospital_talks')->select('for_centre_id'))->latest()->limit(6)->get();

            foreach ($new as $i => $centre) {
                DB::table('hospital_cares')->insert(['for_centre_id' => $centre->id, 'hq_member_id' => $me->id, 'by' => 'Demo', 'created_at' => now()->subDays(16)]);

                foreach ([[15, 'Made-up example: the first ward began. The night asked how to give a bed back.', 7], [7, 'Made-up example: the ward is calmer. They want a short lesson for new people.', $i % 2 === 0 ? 7 : 10]] as $n => [$ago, $words, $next]) {
                    $talk = (string) str()->uuid();
                    DB::table('hospital_talks')->insert(['id' => $talk, 'for_centre_id' => $centre->id, 'words' => $words, 'next_on' => $today->copy()->subDays($ago - $next)->toDateString(), 'by' => $me->name, 'made_by' => $me->id, 'created_at' => now()->subDays($ago)]);
                    $agreed = $n === 0 ? [['Made-up example: send the short film about beds', 'we', 10, true], ['Made-up example: name a champion for the night', 'hospital', 9, true]] : [['Made-up example: a lesson of 20 minutes for new people', 'we', $i % 3 === 0 ? 2 : -4, false], ['Made-up example: try the button for help once at night', 'hospital', -6, false]];

                    foreach ($agreed as [$what, $who, $back, $done]) {
                        DB::table('hospital_promises')->insert(['id' => (string) str()->uuid(), 'talk_id' => $talk, 'for_centre_id' => $centre->id, 'words' => $what, 'who' => $who, 'due_on' => $today->copy()->subDays($back)->toDateString(), 'created_at' => now()->subDays($ago), 'done_at' => $done ? now()->subDays(11) : null, 'done_by' => $done ? $me->name : null]);
                    }
                }
            }

            if (DB::table('support_times')->whereNull('off_at')->doesntExist()) {
                foreach (range(1, 7) as $day) {
                    foreach ($day < 6 ? [[420, 1080], [1080, 1320]] : [[480, 960]] as [$from, $until]) {
                        DB::table('support_times')->insert(['id' => (string) str()->uuid(), 'weekday' => $day, 'from_minute' => $from, 'until_minute' => $until, 'hq_member_id' => $me->id, 'by' => 'Demo', 'created_at' => now()]);
                    }
                }
            }
        });
        $this->components->info('The hospitals have their first weeks to look at.');

        return self::SUCCESS;
    }
}
