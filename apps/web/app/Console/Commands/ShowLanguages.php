<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Updates\Update;
use App\Words\Languages;
use App\Words\WordDesk;
use App\Words\WordRules;
use App\Words\WordText;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Turns the languages on, on a test system. */
final class ShowLanguages extends Command
{
    protected $signature = 'demo:languages {--read=0 : So many texts are marked as read, by made-up readers}';

    protected $description = 'Turn on the languages for patients on a test system, with our own first try';

    public function handle(WordDesk $desk, WordRules $rules): int
    {
        if (! Languages::isTest()) {
            $this->error('Only on a test system.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($desk, $rules): void {
            DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");
            $row = Update::query()->firstOrNew(['key' => Languages::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
            $row->state === 'done' || $row->fill(['state' => 'running'])->save();
            $left = (int) $this->option('read') - WordText::query()->where('state', 'checked')->count();

            foreach ($rules->words() as $id => $word) {
                if ($left <= 0) {
                    break;
                }

                if (isset($rules->drafts('zu')[$word['en']]) && ! WordText::query()->where(['lang' => 'zu', 'word_id' => $id])->exists()) {
                    $desk->check('zu', $id, $left % 3 === 0 ? 'Test Reader Two' : 'Test Reader One', 0, 'Test system');
                    $left--;
                }
            }
        });
        $this->info('The languages are on.');

        return self::SUCCESS;
    }
}
