<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Identity\Account;
use App\Identity\Phone;
use App\Teaching\Champion;
use App\Teaching\LessonStep;
use App\Teaching\TeachDesk;
use App\Teaching\TeachRules;
use App\Tenancy\CentreContext;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Made-up lessons of one demo centre, and what HQ sees of many. */
#[Signature('demo:teach {owner : Phone of the owner of a demo centre} {--ask : The owner is asked to be the champion}')]
#[Description('Fill the short lessons on a test system')]
final class MakeDemoTeaching extends Command
{
    public function handle(CentreContext $context, TeachRules $rules, Updates $updates): int
    {
        if (app()->isProduction() || ! config()->boolean('platform.demo')) {
            $this->components->error('Only for test systems.');

            return self::FAILURE;
        }

        $account = Account::forPhone(Phone::from((string) $this->argument('owner')));
        $centre = Centre::query()->whereKey(DB::table('workplaces')->where('account_id', $account->id)->value('centre_id'))->first();

        if ($centre === null) {
            $this->components->error('This phone needs a centre.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($centre, $account, $context, $rules, $updates): void {
            // The same lock as all demos that change who has what, else one takes a function away from the other.
            DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");

            foreach ([TeachDesk::UPDATE, 'laboratory', 'lab-results', 'plain-results', 'order-sets', 'result-inbox'] as $key) {
                $row = Update::query()->firstOrNew(['key' => $key], ['state' => 'running', 'percent' => 0, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
                $row->fill(['first' => array_values(array_unique([...$row->first, $centre->id]))])->save();
            }

            $updates->forget();
            $context->run($centre->id, function () use ($centre, $account, $rules): void {
                $people = StaffMember::query()->where('status', '<>', 'stopped')->orderBy('created_at')->orderBy('id')->get();
                $owner = $people->firstWhere('account_id', $account->id) ?? $people->firstOrFail();

                foreach ($people as $i => $p) {
                    foreach ($rules->courses as $n => $c) {
                        foreach ($c['steps'] as $j => $s) {
                            // The owner has done two steps. Of the others some have done all, some have begun.
                            ($p->id === $owner->id ? $n === 0 && $j < 2 : ($i + $n) % 3 !== 0 || $j === 0)
                                && LessonStep::query()->insertOrIgnore(['id' => (string) Str::uuid7(), 'centre_id' => $centre->id, 'staff_member_id' => $p->id, 'step' => "{$c['key']}.{$s['key']}", 'version' => $s['version'], 'created_at' => now()->subDays(3 + $j)]);
                        }
                    }
                }

                $by = $people->last() ?? $owner;
                $this->option('ask') && Champion::query()->doesntExist() && Champion::create(['staff_member_id' => $owner->id, 'asked_by' => $by->id]);
                app(TeachDesk::class)->count($centre);
            });
            $this->hq($rules, $centre->id);
        });
        $this->components->info('Filled.');

        return self::SUCCESS;
    }

    private function hq(TeachRules $rules, string $own): void
    {
        $said = ['all', 'some', 'none', 'all', 'some'];
        $names = ['Thandi Mokoena', 'Sipho Dlamini', 'Naledi Khoza', 'Pieter Botha'];

        foreach (DB::table('centres')->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->whereNull('practice_of')->where('id', '<>', $own)->orderByDesc('created_at')->orderByDesc('id')->limit(12)->pluck('id') as $i => $id) {
            $courses = array_combine(array_column($rules->courses, 'key'), array_map(fn (int $n): string => $said[($i + $n) % 5], range(0, count($rules->courses) - 1)));
            DB::table('teach_counts')->insertOrIgnore(['for_centre_id' => $id, 'reach' => count(array_unique($courses)) === 1 ? $courses['order'] : ($i % 4 === 0 ? 'all' : ($i % 4 === 1 ? 'none' : 'some')), 'courses' => json_encode($courses, JSON_THROW_ON_ERROR), 'counted_at' => now()]);
            $i % 3 === 0 && DB::table('champion_names')->insertOrIgnore(['for_centre_id' => $id, 'name' => $names[intdiv($i, 3) % 4], 'since' => now()->subDays(10 + $i)]);
        }

        if (DB::table('answer_votes')->count() < 100) {
            foreach ($rules->articles as $i => $a) {
                foreach (range(1, 9 + ($i * 7) % 20) as $n) {
                    DB::table('answer_votes')->insert(['article' => $a['key'], 'mark' => hash('sha256', (string) Str::uuid()), 'helped' => $n % (2 + $i % 5) !== 0, 'created_at' => now()]);
                }
            }
        }

        foreach (['print results' => 11, 'urine cup' => 8, 'change doctor' => 6] as $words => $people) {
            DB::table('answer_wishes')->insertOrIgnore(['words' => $words, 'people' => $people, 'created_at' => now()]);
        }

        DB::table('champion_news')->insertOrIgnore(['title' => 'Sets are easier to change', 'words' => 'Open a set, and tap a test to put it in or take it out. Show it to a colleague who orders often.', 'by' => 'Lindiwe Maseko', 'key' => '7d1f0f52-1b0f-4b0e-9a55-5a7a3f3b1901', 'created_at' => now()->subDays(2)]);
    }
}
