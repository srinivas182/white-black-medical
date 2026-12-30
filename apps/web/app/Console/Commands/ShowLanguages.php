<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Updates\Update;
use App\Words\Languages;
use App\Words\WordDesk;
use App\Words\WordRules;
use App\Words\WordText;
use App\Words\WordTrials;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Turns the languages on, on a test system. */
final class ShowLanguages extends Command
{
    protected $signature = 'demo:languages {--read=0 : So many texts are marked as read, by made-up readers} {--trials : Made-up people have tried some texts, and patients have told what is not clear}';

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

            if ($this->option('trials')) {
                $news = Update::query()->firstOrNew(['key' => WordTrials::UPDATE], ['percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
                $news->fill(['state' => 'done', 'percent' => 100])->save();
                $this->trials($rules);
            }
        });
        $this->info('The languages are on.');

        return self::SUCCESS;
    }

    private function trials(WordRules $rules): void
    {
        if (DB::table('word_tries')->where('lang', 'zu')->exists()) {
            return;
        }

        $texts = array_slice(array_filter($rules->drafts('zu'), fn (string $t): bool => mb_strlen($t) > 40), 0, 12, true);
        $ids = array_column($rules->words(), 'id', 'en');
        $people = array_map(fn (): string => (string) str()->uuid(), range(1, 5));

        foreach (array_keys($texts) as $n => $en) {
            foreach ($people as $i => $person) {
                $result = $n < 3 && $i < 3 - $n ? ($i === 0 ? 'no' : 'partly') : 'yes';
                DB::table('word_tries')->insert(['id' => (string) str()->uuid(), 'lang' => 'zu', 'word_id' => $ids[$en], 'mark' => WordTrials::mark($texts[$en]), 'person' => $person, 'result' => $result, 'said' => $result === 'no' ? 'Made-up example: it says I have to pay first' : null, 'by' => 'Test system', 'created_at' => now()->subDays(3)]);
            }
        }

        foreach ([[0, 'word'], [0, 'word'], [1, 'long']] as [$n, $why]) {
            $en = array_keys($texts)[$n];
            DB::table('word_doubts')->insert(['lang' => 'zu', 'word_id' => $ids[$en], 'mark' => WordTrials::mark($texts[$en]), 'why' => $why, 'day' => now()->toDateString()]);
        }
    }
}
