<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Joining\JoinRequest;
use App\OwnStart\OwnStart;
use App\OwnStart\OwnStartRules;
use App\OwnStart\TryingGate;
use App\Security\CentreKeys;
use App\Start\Practice;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** Doctors who began alone, all made up. Only for test systems. */
final readonly class DemoOwnStart
{
    public function __construct(private Updates $updates, private CentreKeys $keys) {}

    public function open(Country $country): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");

        foreach ([OwnStartRules::UPDATE, Practice::UPDATE] as $key) {
            $row = Update::query()->firstOrNew(['key' => $key], ['started_at' => now(), 'step_at' => now(), 'first' => []]);
            $row->state === 'done' || $row->fill(['state' => 'done', 'percent' => 100])->save();
        }

        $this->updates->forget();
        $me = HqMember::query()->firstOrCreate(['account_id' => Account::forPhone(Phone::from($country->test ? Phone::demo('9998') : '0800009998'))->id], ['name' => 'Made-up Writer', 'role' => 'hq-country-manager']);
        DB::table('own_start_rules')->exists() || DB::table('own_start_rules')->insert(['open' => true, 'free_days' => 30, 'keep_days' => 30, 'per_day' => 1000, 'hq_member_id' => $me->id, 'by' => $me->name, 'created_at' => now()]);
    }

    /** This centre was begun by its owner, and has free days now. */
    public function free(Centre $centre, StaffMember $owner, Country $country): void
    {
        $this->open($country);
        OwnStart::create(['for_centre_id' => $centre->id, 'begun_at' => now()->subHours(30), 'steps' => 5, 'moved_at' => now()->subHours(2), 'kept_until' => $country->today()->addDays(30)->toDateString(), 'sent_at' => now()->subHours(29), 'opened_at' => now()->subHours(2), 'free_days' => 30, 'free_until' => $country->today()->addDays(30)->toDateString()]);
    }

    /** For the page of HQ: how far others are. */
    public function others(Country $country): void
    {
        $this->open($country);

        if (Centre::query()->where('name', 'like', 'Made-up practice%')->exists()) {
            return;
        }

        $today = $country->today();
        // Days ago begun, steps, hours until sent, hours until opened, answer
        $rows = [[1, 3, null, null, null], [1, 5, 1, null, null], [6, 2, null, null, null], [9, 5, 2, 20, null], [13, 5, 1, 7, null], [16, 5, 3, 26, 'yes'], [20, 5, 1, 5, null], [27, 5, 2, 22, 'yes'], [34, 5, 1, 9, 'no'], [38, 5, 4, 30, null], [45, 5, 1, 6, 'yes'], [52, 5, 2, 25, 'yes']];

        foreach ($rows as $i => [$ago, $steps, $sent, $opened, $answer]) {
            $at = now()->subDays($ago)->subHours(3);
            $open = $opened === null || $sent === null ? null : $at->copy()->addHours($sent + $opened);
            $centre = Centre::create(['name' => 'Made-up practice '.($i + 1), 'package' => OwnStartRules::PACKAGE, 'cell' => config()->string('platform.cell'), 'country' => $country->code, 'status' => $open === null ? TryingGate::STATUS : 'active', 'locked_key' => $this->keys->newLockedKey()]);
            $centre->forceFill(['created_at' => $open ?? $at])->save();
            $free = $open === null ? null : $open->copy()->setTimezone($country->timezone)->startOfDay()->addDays(30);
            $free !== null && $ago === 38 && $free = $today->copy()->subDays(6);
            OwnStart::create(['for_centre_id' => $centre->id, 'begun_at' => $at, 'steps' => $steps, 'moved_at' => $open ?? $at->copy()->addHours($sent ?? 1), 'kept_until' => $today->copy()->addDays(30 - min(29, $ago))->toDateString(), 'sent_at' => $sent === null ? null : $at->copy()->addHours($sent), 'opened_at' => $open, 'free_days' => $open === null ? null : 30, 'free_until' => $free?->toDateString(),
                ...($answer === null ? [] : ['answer' => $answer, 'answered_by' => 'Made-up Doctor', 'answered_at' => $open->copy()->addDays(3), 'words' => $answer === 'no' ? 'I join a bigger practice' : null, ...($answer === 'yes' && $free !== null ? ['price_cents' => 49_900, 'pays_from' => $free->copy()->startOfMonth()->addMonth()->toDateString()] : [])])]);
            $phone = $country->test ? Phone::demo('88'.str_pad((string) $i, 2, '0', STR_PAD_LEFT)) : '08000088'.str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            $join = JoinRequest::create(['centre_name' => $centre->name, 'town' => 'Made up', 'package' => OwnStartRules::PACKAGE, 'contact_name' => 'Made-up Doctor', 'phone' => $phone, 'phone_index' => Phone::from($phone)->index(), 'trying_centre_id' => $centre->id, 'council_number' => $sent === null ? null : 'DEMO '.(1000 + $i), 'practice_number' => null, 'stage' => $open === null ? 'new' : 'approved', 'opened_centre_id' => $open === null ? null : $centre->id, 'decided_at' => $open]);
            $join->forceFill(['created_at' => $at])->save();
        }
    }
}
