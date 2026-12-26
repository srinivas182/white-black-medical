<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Country\Country;
use App\HomeCare\HomeCare;
use App\Identity\Account;
use App\Identity\Phone;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** A list for somebody who helps at home. The patient comes from demo:centre --family. */
#[Signature('demo:home {patient : Phone of the patient} {helper : Phone of who helps}')]
#[Description('Give a made-up list to somebody who helps at home, on a test system')]
final class MakeDemoHome extends Command
{
    public function handle(HomeCare $home): int
    {
        if (app()->isProduction() || ! config()->boolean('platform.demo')) {
            $this->components->error('Only for test systems.');

            return self::FAILURE;
        }

        $account = Account::forPhone(Phone::from((string) $this->argument('patient')));
        $person = $account->people()->where('relation', 'self')->firstOrFail();
        $home->give($account, $person->id, ['name' => 'Nomsa', 'phone' => (string) $this->argument('helper')], ['name' => 'Sister Thandi', 'phone' => '+27825550111'], Country::of(config()->string('platform.country'))->today()->addDays(30)->toDateString(), [
            ['what' => 'White tablet, one, with food', 'medicine' => true, 'times' => ['morning', 'evening'], 'days' => []], ['what' => 'Walk to the gate and back', 'medicine' => false, 'times' => ['morning'], 'days' => []],
        ], true);
        $this->components->info('The list is ready.');

        return self::SUCCESS;
    }
}
