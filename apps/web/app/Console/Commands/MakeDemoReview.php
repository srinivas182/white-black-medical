<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\SafetyReview\ReviewDesk;
use App\SafetyReview\ReviewLine;
use App\SafetyReview\ReviewPoint;
use App\SafetyReview\SafetyReview;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/** A made-up review that is not finished. A finished one is never made up: the page Launch would believe it. */
#[Signature('demo:review {phone : Phone of somebody at HQ}')]
#[Description('Fill the page Safety review on a test system')]
final class MakeDemoReview extends Command
{
    public function handle(ReviewDesk $desk): int
    {
        if (app()->isProduction() || ! config()->boolean('platform.demo')) {
            $this->components->error('Only for test systems.');

            return self::FAILURE;
        }

        $me = HqMember::query()->firstWhere('account_id', Account::forPhone(Phone::from((string) $this->argument('phone')))->id);

        if ($me === null) {
            $this->components->error('This phone does not work at HQ.');

            return self::FAILURE;
        }

        $desk->invite(['kind' => 'care', 'name' => 'Made-up Reviewer', 'company' => 'Made-up Company', 'work' => 'Made up, to show the page', 'scope' => 'Medicine and wards on the test system, with made-up patients', 'days' => 30], $me);
        $r = SafetyReview::query()->orderByDesc('number')->firstOrFail();
        $desk->free($r);
        $from = ['review_id' => $r->id, 'made_by' => null, 'made_name' => $r->name];
        $ours = ['review_id' => null, 'made_by' => $me->id, 'made_name' => $me->name];
        /** @var list<array{string, string, string, string, int, bool, list<string>}> $all title, words, weight, area, weeks ago, from outside, what happened to it */
        $all = [
            ['The list of the ward shows two people with the same name', 'Made up: both stand in the list with the same words. Somebody in a hurry can open the wrong one.', 'serious', 'people', 5, true, ['fixed', 'good']],
            ['An allergy stands below the fold on a small phone', 'Made up: on a small phone I had to push the page up before I saw it.', 'serious', 'medicine', 3, true, ['fixed']],
            ['The time of a sample is not clear after midnight', 'Made up: the list says 00:10 without a day.', 'middle', 'tests', 2, true, []],
            ['Pasted words can bring an error page', 'Made up: words from another program with a hidden sign were not taken.', 'small', 'data', 1, false, ['fixed', 'good']],
            ['The colour of a late task is hard to see in the sun', 'Made up: outside, the light yellow and the white look the same.', 'small', 'wards', 0, false, []],
        ];

        foreach ($all as [$title, $words, $weight, $area, $weeks, $outside, $steps]) {
            $at = now()->subWeeks($weeks)->subHours(3);
            $p = ReviewPoint::query()->forceCreate([...($outside ? $from : $ours), 'key' => (string) Str::uuid(), 'kind' => 'care', 'area' => $area, 'weight' => $weight, 'title' => $title, 'words' => $words, 'threat' => null, 'created_at' => $at]);

            foreach ($steps as $i => $step) {
                $who = $step === 'fixed' ? $ours : ($outside ? $from : [...$ours, 'made_by' => (string) Str::uuid(), 'made_name' => 'Made-up Colleague']);
                ReviewLine::query()->forceCreate([...$who, 'point_id' => $p->id, 'key' => (string) Str::uuid(), 'kind' => $step, 'words' => $step === 'fixed' ? 'Made up: we have changed it.' : 'Made up: I have tried it again, and it is good.', 'proof' => $step === 'fixed' ? 'Made-up test' : null, 'created_at' => $at->copy()->addHours($i + 1)]);
            }
        }

        $this->components->info('The page Safety review has made-up points.');

        return self::SUCCESS;
    }
}
