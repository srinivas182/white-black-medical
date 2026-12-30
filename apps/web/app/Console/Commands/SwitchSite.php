<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Refusal;
use App\SecondSite\SiteSwitch;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** On the second site, by two people. See docs/second-site.md */
#[Signature('site:switch {--first= : Phone of the first person} {--second= : Phone of the second person} {--off= : Who turned the first site off, and how. Only when it does not answer} {--promoted : The hosting has turned the copy of the database already}')]
#[Description('The second site takes over')]
final class SwitchSite extends Command
{
    public function handle(SiteSwitch $switch): int
    {
        try {
            $done = $switch->run([(string) $this->option('first'), (string) $this->option('second')], $this->codes(...), (string) $this->option('off'), (bool) $this->option('promoted'), fn (string $words) => $this->components->info("{$words}."));
        } catch (Refusal $no) {
            $this->components->error($no->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Done in {$done['seconds']} seconds. Now: send everybody here, look at one emergency board, tell the hospitals. Then build the old site new, as docs/second-site.md says.");

        return self::SUCCESS;
    }

    /** @return array{string, string} From the surroundings for a practice. Else typed, and not shown */
    private function codes(): array
    {
        return [(string) (getenv('SITE_CODE_1') ?: $this->secret('Code of the first person')), (string) (getenv('SITE_CODE_2') ?: $this->secret('Code of the second person'))];
    }
}
