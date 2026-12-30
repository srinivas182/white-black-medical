<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Centres\Centre;
use App\HospitalReports\HospitalMonths;
use App\Reports\HqCount;
use App\Reports\ReportBook;
use App\Tenancy\CentreContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('reports:watch')]
#[Description('Tell who waits for a saved report, and add up the months for HQ')]
final class WatchReports extends Command
{
    public function handle(CentreContext $context, ReportBook $book, HqCount $count, HospitalMonths $hospitals): int
    {
        [$sent, $lines] = [0, 0];

        foreach (Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->lazyById(200) as $centre) {
            // Two steps: a message that cannot go out does not stop the counting.
            foreach (['sent' => fn (): int => $book->tell($centre), 'lines' => fn (): int => $count->centre($centre), 'hospitals' => fn (): int => $hospitals->centre($centre)] as $what => $work) {
                try {
                    $done = $context->run($centre->id, $work);
                    $what === 'sent' ? $sent += $done : $lines += $done;
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }

        $months = $count->close() + $hospitals->close();
        $this->components->info("{$sent} messages, {$lines} lines counted, {$months} months closed.");

        return self::SUCCESS;
    }
}
