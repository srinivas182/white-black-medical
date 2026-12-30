<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\SecondSite\SiteCheck;
use App\SecondSite\SiteRules;
use App\SecondSite\SiteTalk;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** On the second site. It changes nothing. */
#[Signature('site:ready')]
#[Description('Could this site take over now?')]
final class CheckSecondSite extends Command
{
    public function handle(SiteTalk $talk, SiteCheck $check, SiteRules $rules): int
    {
        $talk->ask();
        $looks = $check->look()['looks'];

        foreach ($looks as $look) {
            $this->components->twoColumnDetail("{$rules->checks[$look['key']]['title']} ({$look['words']})", $look['ok'] ? '<fg=green>yes</>' : ($look['hard'] ? '<fg=red>NO</>' : '<fg=yellow>LOOK</>'));
            $look['ok'] || $this->components->warn($rules->checks[$look['key']]['todo']);
        }

        $stops = array_filter($looks, fn (array $l): bool => $l['hard'] && ! $l['ok']);
        $this->components->info($stops === [] ? 'It can take over.' : 'It cannot take over.');

        return $stops === [] ? self::SUCCESS : self::FAILURE;
    }
}
