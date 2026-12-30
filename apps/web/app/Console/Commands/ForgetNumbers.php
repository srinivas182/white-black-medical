<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Calls\Interpreter;
use App\Centres\Centre;
use App\Talks\TalkGuest;
use App\Talks\TalkRules;
use App\Tenancy\CentreContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Who helped belongs to the record: name, registration number, language. The private phone number of that person does not. */
final class ForgetNumbers extends Command
{
    protected $signature = 'talks:forget';

    protected $description = 'Deletes phone numbers of doctors elsewhere and interpreters, and old links';

    public function handle(TalkRules $rules, CentreContext $context): int
    {
        $before = now()->subDays($rules->number('phoneDays'));
        DB::table('talk_links')->where('ends_at', '<', now())->delete();
        DB::table('next_door_links')->where('ends_at', '<', now())->delete();
        DB::table('interpreter_links')->where('ends_at', '<', now())->delete();
        // The details are locked, so the database cannot see who still has a number. A month leaves room for nights without a run.
        $days = [$before->copy()->subMonth(), $before];
        Centre::query()->select('id')->lazyById(200)->each(fn (Centre $c) => $context->run($c->id, function () use ($days): void {
            Interpreter::query()->whereBetween('created_at', $days)->eachById(function (Interpreter $i): void {
                $i->details['phone'] === '' || $i->update(['details' => [...$i->details, 'phone' => '']]);
            });
            TalkGuest::query()->whereNotNull('details')->whereBetween('open_until', $days)->eachById(function (TalkGuest $g): void {
                ($g->details['phone'] ?? '') === '' || $g->update(['details' => [...(array) $g->details, 'phone' => '']]);
            });
        }));

        return self::SUCCESS;
    }
}
