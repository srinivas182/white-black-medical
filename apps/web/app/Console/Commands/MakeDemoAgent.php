<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Country\Country;
use App\Demo\DemoAgent;
use App\Identity\Phone;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('demo:agent {phone : Phone of the agent} {mark=Demo}')]
#[Description('Open a made-up agent with a made-up team on a test system')]
final class MakeDemoAgent extends Command
{
    public function handle(DemoAgent $demo): int
    {
        if (app()->isProduction()) {
            $this->components->error('Never on the live system.');

            return self::FAILURE;
        }

        DB::transaction(fn () => $demo->fill(Phone::from((string) $this->argument('phone')), (string) $this->argument('mark'), Country::here()));
        $this->components->info('The agent is ready. Sign in with the phone number.');

        return self::SUCCESS;
    }
}
