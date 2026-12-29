<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Refusal;
use App\SecondSite\SiteSwitch;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** On a site that was away or was told to stop, when the other one has not taken over. See docs/second-site.md */
#[Signature('site:go {--first= : Phone of the first person} {--second= : Phone of the second person} {--why= : Who looked at the other site, and what was seen}')]
#[Description('This site goes on, although the other one does not answer')]
final class GoOnSite extends Command
{
    public function handle(SiteSwitch $switch): int
    {
        try {
            $switch->go([(string) $this->option('first'), (string) $this->option('second')], fn (): array => [(string) (getenv('SITE_CODE_1') ?: $this->secret('Code of the first person')), (string) (getenv('SITE_CODE_2') ?: $this->secret('Code of the second person'))], (string) $this->option('why'));
        } catch (Refusal $no) {
            $this->components->error($no->getMessage());

            return self::FAILURE;
        }

        $this->components->info('This site works again.');

        return self::SUCCESS;
    }
}
