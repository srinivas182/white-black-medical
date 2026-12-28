<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Country\Country;
use App\FirstWeeks\FirstWeeks;
use App\FirstWeeks\Training;
use App\Fixes\Fix;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Support\HelpMessage;
use App\Support\HelpRequest;
use App\Updates\Update;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Made-up first weeks of one demo centre: trainings, answers, days and fixes. */
#[Signature('demo:first-weeks {owner : Phone of the owner of a demo centre} {trainer : Phone of somebody of HQ} {--bad : With bad days and nobody trained} {--over : With a training that has begun and is not written down}')]
#[Description('Fill the pages Training and Fixes on a test system')]
final class MakeDemoFirstWeeks extends Command
{
    public function handle(): int
    {
        if (app()->isProduction() || ! config()->boolean('platform.demo')) {
            $this->components->error('Only for test systems.');

            return self::FAILURE;
        }

        $account = Account::forPhone(Phone::from((string) $this->argument('owner')));
        $centre = DB::table('workplaces')->where('account_id', $account->id)->value('centre_id');
        $trainer = HqMember::query()->firstWhere('account_id', Account::forPhone(Phone::from((string) $this->argument('trainer')))->id);

        if (! is_string($centre) || $trainer === null) {
            $this->components->error('The first phone needs a centre, the second one a place at HQ.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($account, $centre, $trainer): void {
            DB::select("select pg_advisory_xact_lock(hashtext('demo:centre'))");
            // Only this centre gets it, so nothing changes for the others on the same system.
            $row = Update::query()->firstOrNew(['key' => FirstWeeks::UPDATE], ['state' => 'running', 'percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
            $row->fill(['first' => array_values(array_unique([...$row->first, $centre]))])->save();
            $bad = (bool) $this->option('bad');
            DB::table('centre_starts')->updateOrInsert(['for_centre_id' => $centre], ['done' => json_encode(['team', 'prices', 'hours']), 'skipped' => '[]', 'moved_at' => now(), 'team' => 7, 'practised' => $bad ? 1 : 6, 'created_at' => now(), 'updated_at' => now()]);

            foreach (range(0, 11) as $ago) {
                foreach ($bad ? ['good' => $ago % 2, 'ok' => 1, 'bad' => 2] : ['good' => 4 + $ago % 3, 'ok' => 1 + $ago % 2, 'bad' => $ago % 5 === 4 ? 1 : 0] as $mood => $n) {
                    $n > 0 && DB::table('day_moods')->upsert(['for_centre_id' => $centre, 'day' => now(Country::zone())->subDays($ago)->toDateString(), 'mood' => $mood, 'n' => $n], ['for_centre_id', 'day', 'mood'], ['n']);
                }
            }

            $train = fn (array $more): Training => Training::create(['for_centre_id' => $centre, 'hq_member_id' => $trainer->id, 'trainer' => $trainer->name, 'kind' => 'site', 'minutes' => 180, 'key' => (string) Str::uuid(), ...$more]);

            if (! $bad) {
                $done = $train(['starts_at' => now(Country::zone())->subDays(3)->setTime(9, 0)->utc(), 'topics' => ['safe', 'desk', 'money'], 'state' => 'done', 'people' => 6, 'results' => ['safe' => 'alone', 'desk' => 'alone', 'money' => 'again'], 'note' => 'The drawer needs a second look.']);

                foreach (['alone', 'alone', 'alone', 'partly'] as $answer) {
                    DB::table('training_answers')->insert(['training_id' => $done->id, 'mark' => hash('sha256', (string) Str::uuid()), 'answer' => $answer]);
                }

                $train(['starts_at' => now(Country::zone())->addDays(2)->setTime(12, 30)->utc(), 'kind' => 'video', 'minutes' => 45, 'topics' => ['money']]);
            }

            $this->option('over') && $train(['starts_at' => now()->subHours(4), 'topics' => ['nurse', 'doctor']]);

            foreach ([['The receipt has no logo on small printers', 'fault', 'slows', 30, null], ['Search finds no name with an apostrophe', 'fault', 'stops', 11, null], ['Bigger letters in the queue', 'idea', 'small', 90, null], ['The diary jumps back to today', 'slow', 'slows', 60, 'The diary stays on the day that you opened, also after you have booked somebody.']] as [$title, $kind, $harm, $hours, $words]) {
                $fix = Fix::query()->firstWhere('title', $title) ?? tap(new Fix)->forceFill(['title' => $title, 'kind' => $kind, 'harm' => $harm, 'by' => $trainer->name, 'key' => (string) Str::uuid(), 'state' => $words === null ? 'new' : 'done', 'words' => $words, 'ended_at' => $words === null ? null : now()->subHours(8), 'created_at' => now()->subHours($hours)]);
                $fix->save();
                $request = HelpRequest::create(['kind' => 'centre', 'for_centre_id' => $centre, 'account_id' => $account->id, 'name' => 'Nomsa Khumalo', 'phone' => $account->phone, 'topic' => 'broken', 'stage' => $words === null ? 'answered' : 'done']);
                $request->forceFill(['fix_id' => $fix->id])->save();
                HelpMessage::create(['request_id' => $request->id, 'from_hq' => false, 'author' => 'Nomsa Khumalo', 'words' => "{$title}. Can you help?"]);
            }
        });
        $this->components->info('The first weeks are filled.');

        return self::SUCCESS;
    }
}
