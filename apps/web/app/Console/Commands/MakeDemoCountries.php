<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Country\CountryKit;
use App\Country\CountryLine;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Updates\Update;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Opens the page Countries of HQ, with made-up people who have checked some points. */
#[Signature('demo:countries {--cell : Made-up places of data, and something from another cell that waits for a second person}')]
#[Description('Open the page Countries on a test system')]
final class MakeDemoCountries extends Command
{
    /** Point, days ago, right or not. */
    private const array CHECKS = [['phone', 150, true], ['emergency', 118, true], ['languages', 117, true], ['currency', 84, true], ['days', 60, true], ['council', 31, true], ['id', 28, true], ['tax', 12, true], ['bill', 11, false]];

    public function handle(): int
    {
        if (app()->isProduction() || ! config()->boolean('platform.demo')) {
            $this->components->error('Only for test systems.');

            return self::FAILURE;
        }

        Update::query()->firstOrCreate(['key' => CountryKit::UPDATE], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        app()->forgetScopedInstances();
        DB::transaction(function (): void {
            DB::select("select pg_advisory_xact_lock(hashtext('country-ZA'))");

            if (CountryLine::query()->where('country', 'ZA')->exists()) {
                return;
            }

            $points = array_column(app(CountryKit::class)->page('ZA')['points'], null, 'key');

            foreach (self::CHECKS as [$key, $ago, $right]) {
                $line = new CountryLine(['country' => 'ZA', 'item' => $key, 'kind' => $right ? 'checked' : 'doubt', 'words' => $right ? '' : 'DEMO: The word for a credit note is missing', 'mark' => $points[$key]['mark'], 'person' => 'Made-up Person', 'source' => 'DEMO: a letter that does not exist', 'on_day' => now()->subDays($ago)->toDateString(), 'by' => 'Demo']);
                $line->created_at = now()->subDays($ago);
                $line->save();
            }
        });
        $this->option('cell') && DB::transaction($this->cell(...));
        $this->components->info('The page is open.');

        return self::SUCCESS;
    }

    /** Nobody of these people exists, and no lawyer has said this. */
    private function cell(): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('country-pack-ZA'))");
        [$writer, $reader] = array_map(fn (string $n): HqMember => HqMember::query()->firstOrCreate(['account_id' => Account::forPhone(Phone::from("080000{$n}"))->id], ['name' => $n === '9998' ? 'Made-up Writer' : 'Made-up Reader', 'role' => 'hq-country-manager']), ['9998', '9997']);
        $new = ['country' => 'ZA', 'made_by' => $writer->id, 'by' => $writer->name, 'created_at' => now()];

        foreach (['rule' => ['ask', 'DEMO: It may leave when the centre has signed for it'], 'server' => ['ZA', 'DEMO: Made-up company, Cape Town'], 'backup' => ['ZA', 'DEMO: Made-up company, Johannesburg'], 'support' => ['ZA', 'DEMO: Our own people, Pretoria'], 'sms' => ['ZA', 'DEMO: Made-up SMS company'], 'whatsapp' => ['many', 'DEMO: Made-up company with servers everywhere'], 'call' => ['IE', 'DEMO: Made-up company, Dublin'], 'notes' => ['none', 'DEMO: We do not use it']] as $flow => [$answer, $words]) {
            DB::table('data_places')->where(['country' => 'ZA', 'flow' => $flow])->whereNull('off_at')->exists() || DB::table('data_places')->insert([...$new, 'id' => (string) str()->uuid(), 'flow' => $flow, 'answer' => $answer, 'words' => $words, 'source' => 'DEMO: a contract that does not exist', 'checked_id' => $reader->id, 'checked_by' => $reader->name, 'checked_at' => now()]);
        }

        $day = now()->addDays(random_int(100, 900))->toDateString();
        DB::table('country_packs')->where('country', 'ZA')->whereNull('checked_at')->whereNull('off_at')->exists() || DB::table('country_packs')->insert([...$new, 'id' => (string) str()->uuid(), 'cell' => 'za-2', 'body' => json_encode([
            'lines' => [], 'days' => [['day' => $day, 'title' => 'DEMO: made-up election', 'source' => 'DEMO: a paper that does not exist']], 'taxes' => [], 'papers' => [['title' => "Made-up example {$day}", 'who' => 'care', 'source' => 'DEMO: nobody asks for it', 'fields' => [['key' => 'f0', 'label' => 'Day of the visit', 'kind' => 'date', 'must' => true, 'options' => []]], 'is' => 'nurse who does not exist', 'on' => now()->toDateString()]],
            'ways' => [], 'rule' => [['flow' => 'rule', 'answer' => 'stay', 'words' => 'DEMO: Another made-up answer', 'source' => 'DEMO: a letter that does not exist']],
        ], JSON_THROW_ON_ERROR)]);
    }
}
