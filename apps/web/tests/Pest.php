<?php

declare(strict_types=1);

use App\Access\RoleBook;
use App\Centres\Centre;
use App\Centres\OpenCentre;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

require_once __DIR__.'/Addresses.php';

pest()->extend(TestCase::class)->in('Feature', 'Separation', 'Unit');

// The tables are made once by the owner user. Each test runs as the app user and is undone afterwards.
pest()->use(DatabaseTransactions::class)->beforeEach(function (): void {
    $this->withoutVite();
    Cache::flush();
})->in('Feature');

function hqMember(string $role = 'hq-super-admin', string $phone = '0820000001'): HqMember
{
    return HqMember::create(['account_id' => Account::forPhone(Phone::from($phone))->id, 'name' => 'Lindiwe Maseko', 'role' => $role]);
}

function openCentre(string $name, string $ownerPhone, string $package = 'centre'): Centre
{
    $by = HqMember::query()->first() ?? hqMember();

    return app(OpenCentre::class)->open($name, $package, Phone::from($ownerPhone), "Owner of {$name}", $by);
}

/** Signs in with both steps and opens the centre, when there is one. */
function at(TestCase $test, string $phone, ?Centre $centre = null): TestCase
{
    // A new request starts with a clean set of services, as in real life.
    app()->forgetScopedInstances();
    $account = Account::forPhone(Phone::from($phone));
    $test->actingAs($account)->withSession(['second_step_at' => now()->getTimestamp(), 'strong' => true, 'centre_id' => $centre?->id, 'practice_of' => null, 'door_open' => $account->id]);

    return $test;
}

function roleBook(): RoleBook
{
    return app(RoleBook::class);
}

function workplaces(string $phone): int
{
    return DB::table('workplaces')->where('account_id', Account::forPhone(Phone::from($phone))->id)->count();
}
