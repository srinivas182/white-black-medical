<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Updates\ReleaseDesk;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** The tool that brings a new version asks here. Exit 0: go on. Exit 1: stop, or put the old version back. */
#[Signature('release:check {step : before, after or back} {version? : Version that comes, or that comes back}')]
#[Description('Check a new version before it comes, and after')]
final class CheckRelease extends Command
{
    public function handle(ReleaseDesk $desk): int
    {
        $step = (string) $this->argument('step');

        if (! in_array($step, ['before', 'after', 'back'], true)) {
            $this->components->error('Say before, after or back.');

            return self::INVALID;
        }

        $checks = $step === 'before' ? $desk->before() : $desk->health(true);

        foreach ($checks as $check) {
            $this->components->twoColumnDetail($check['title'], ($check['ok'] ? '<fg=green>ok</> ' : '<fg=red>NO</> ').$check['note']);
        }

        return $desk->write((string) ($this->argument('version') ?? config()->string('platform.version')), $step, $checks) ? self::SUCCESS : self::FAILURE;
    }
}
