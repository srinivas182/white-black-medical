<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\SecondSite\SiteBook;
use App\SecondSite\SiteCaller;
use App\SecondSite\SiteCheck;
use App\SecondSite\SiteGate;
use App\SecondSite\SiteTalk;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** The only regular work that runs on both sites. */
#[Signature('site:look')]
#[Description('Each minute: talk to the other site. The first one leaves a sign, the second one looks if it could take over')]
final class LookAtSites extends Command
{
    public function handle(SiteBook $book, SiteTalk $talk, SiteGate $gate, SiteCheck $check, SiteCaller $caller): int
    {
        if (! SiteTalk::paired()) {
            return self::SUCCESS;
        }

        $state = $gate->look();
        $state === 'writes' && $book->beat();
        $this->components->info(SiteGate::WORDS[$state].'.');

        if ($state === 'waits') {
            $said = $talk->ask();
            $check->keep();
            $called = $caller->run($said !== null && $said['role'] === 'writes');
            $called === [] || $this->components->warn('Called '.implode(', ', $called).'.');
        }

        return self::SUCCESS;
    }
}
