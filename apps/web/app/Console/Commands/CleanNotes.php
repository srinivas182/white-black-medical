<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Centres\Centre;
use App\NoteHelp\NoteHelper;
use App\Tenancy\CentreContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('notes:clean')]
#[Description('Delete drafts of the computer that nobody signed, and sounds that were left behind')]
final class CleanNotes extends Command
{
    public function handle(CentreContext $context, NoteHelper $helper): int
    {
        $gone = 0;

        // Also closed centres: words of patients do not wait there.
        foreach (Centre::query()->where('cell', config()->string('platform.cell'))->lazyById(200) as $centre) {
            try {
                $gone += $context->run($centre->id, $helper->clean(...));
            } catch (Throwable $e) {
                report($e);
            }
        }

        $this->components->info("{$gone} drafts deleted.");

        return self::SUCCESS;
    }
}
