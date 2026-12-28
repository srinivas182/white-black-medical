<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Centres\Centre;
use App\Teaching\TeachDesk;
use App\Tenancy\CentreContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('teach:count')]
#[Description('Once a night: which centres know how orders and results work. Old searches are thrown away.')]
final class CountTeaching extends Command
{
    public function handle(CentreContext $context, TeachDesk $desk): int
    {
        $n = 0;

        foreach (Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->whereNull('practice_of')->lazyById(200) as $centre) {
            try {
                if ($desk->on($centre)) {
                    $context->run($centre->id, fn () => $desk->count($centre));
                    $n++;
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        $desk->forget();
        $this->components->info("{$n} centres counted.");

        return self::SUCCESS;
    }
}
