<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Country\Country;
use App\Demo\DemoPartner;
use App\Identity\Phone;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('demo:partner {phone : Phone of who leads there} {name=Bright Path}')]
#[Description('Open a made-up partner with made-up centres on a test system')]
final class MakeDemoPartner extends Command
{
    public function handle(DemoPartner $demo): int
    {
        if (app()->isProduction()) {
            $this->components->error('Never on the live system.');

            return self::FAILURE;
        }

        DB::transaction(fn () => $demo->fill(Phone::from((string) $this->argument('phone')), (string) $this->argument('name'), Country::here()));
        $this->components->info('The partner is ready. Sign in with the phone number.');

        return self::SUCCESS;
    }
}
