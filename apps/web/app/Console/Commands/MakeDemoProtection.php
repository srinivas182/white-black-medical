<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Protection\Drill;
use App\Protection\Protection;
use App\Updates\Update;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Ramsey\Uuid\Uuid;

/** Opens the page Protection of HQ and writes down two made-up practices. */
#[Signature('demo:protection')]
#[Description('Open the page Protection on a test system')]
final class MakeDemoProtection extends Command
{
    public function handle(): int
    {
        if (app()->isProduction() || ! config()->boolean('platform.demo')) {
            $this->components->error('Only for test systems.');

            return self::FAILURE;
        }

        Update::query()->firstOrCreate(['key' => Protection::UPDATE], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);

        foreach (['access' => [12, true, 15, 'Everybody here still works at HQ.'], 'breach' => [40, true, 60, 'We did not have the number of the lawyer at hand. It stands on the list now.']] as $kind => [$ago, $ok, $minutes, $words]) {
            // Always the same key, so it stands there once.
            Drill::query()->createOrFirst(['key' => Uuid::uuid5(Uuid::NAMESPACE_URL, "demo-{$kind}")->toString()], ['kind' => $kind, 'day' => now()->subDays($ago)->toDateString(), 'ok' => $ok, 'minutes' => $minutes, 'words' => $words, 'by' => 'Naledi Dube']);
        }

        $this->components->info('The page is open.');

        return self::SUCCESS;
    }
}
