<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Access\RoleBook;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** The first HQ person cannot be invited by anyone, so this is done on the server. */
#[Signature('hq:add {phone} {name} {role=hq-super-admin}')]
#[Description('Give a person access to HQ')]
final class AddHqMember extends Command
{
    public function handle(RoleBook $roles): int
    {
        $role = (string) $this->argument('role');

        if (! str_starts_with($role, 'hq-') || $roles->title($role) === $role) {
            $this->components->error("'{$role}' is not an HQ role.");

            return self::FAILURE;
        }

        $account = Account::forPhone(Phone::from((string) $this->argument('phone'), config()->string('platform.country')));
        HqMember::query()->withoutGlobalScope('working')->updateOrCreate(['account_id' => $account->id], ['name' => (string) $this->argument('name'), 'role' => $role, 'ended_at' => null]);
        $this->components->info("{$this->argument('name')} is now {$roles->title($role)}.");

        return self::SUCCESS;
    }
}
