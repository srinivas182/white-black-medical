<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Country\Country;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Launch\LaunchGate;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Made-up numbers of the first days, and if asked an open first door, for the page Launch of HQ. */
#[Signature('demo:launch {phone : Phone of the owner of a demo centre} {--trouble : Bookings fail there and people find no time} {--open : Two people have said yes to the first centre}')]
#[Description('Fill the page Launch on a test system')]
final class MakeDemoLaunch extends Command
{
    public function handle(LaunchGate $gate): int
    {
        if (app()->isProduction() || ! config()->boolean('platform.demo')) {
            $this->components->error('Only for test systems.');

            return self::FAILURE;
        }

        $centre = DB::table('workplaces')->where('account_id', Account::forPhone(Phone::from((string) $this->argument('phone')))->id)->value('centre_id');

        if (! is_string($centre)) {
            $this->components->error('This phone has no centre.');

            return self::FAILURE;
        }

        foreach (range(0, 13) as $ago) {
            $looked = 22 - $ago + ($ago * 7) % 5;
            $trouble = (bool) $this->option('trouble');
            $numbers = $trouble ? ['opened' => $looked, 'times' => intdiv($looked, 3), 'none' => $looked - intdiv($looked, 3), 'booked' => intdiv($looked, 9), 'refused' => 1, 'failed' => $ago < 2 ? 2 : 0] : ['opened' => $looked, 'times' => $looked - 2, 'none' => 1, 'booked' => intdiv($looked * 3, 5), 'came' => intdiv($looked, 2), 'missed' => $ago % 3 === 0 ? 1 : 0];

            foreach (array_filter($numbers) as $step => $n) {
                DB::table('booking_counts')->upsert(['for_centre_id' => $centre, 'day' => now(Country::zone())->subDays($ago)->toDateString(), 'step' => $step, 'n' => $n], ['for_centre_id', 'day', 'step'], ['n']);
            }
        }

        if ($this->option('open') && ! $gate->isOpen('pilot')) {
            foreach ([['0800000000', 'Lindiwe Maseko'], ['0800000001', 'Naledi Dube']] as [$phone, $name]) {
                $account = Account::forPhone(Phone::from($phone))->id;
                $by = HqMember::query()->firstWhere('account_id', $account) ?? HqMember::create(['account_id' => $account, 'name' => $name, 'role' => 'hq-super-admin']);
                DB::table('launch_signs')->insert(['door' => 'pilot', 'kind' => 'yes', 'hq_member_id' => $by->id, 'by' => $name, 'created_at' => now()]);
            }
        }

        $this->components->info('The page Launch has numbers.');

        return self::SUCCESS;
    }
}
