<?php

declare(strict_types=1);

namespace App\Centres;

use App\Access\RoleBook;
use App\Identity\Account;
use Illuminate\Support\Facades\DB;

/** Where a person works. Used to choose a centre after sign-in. */
final readonly class Workplaces
{
    public function __construct(private RoleBook $roles) {}

    /** @return list<array{id: string, name: string, package: string}> */
    public function of(Account $account): array
    {
        return array_values(Centre::query()
            ->whereIn('id', DB::table('workplaces')->where('account_id', $account->id)->select('centre_id'))
            ->where('status', 'active')->orderBy('name')->get()
            ->map(fn (Centre $c): array => ['id' => $c->id, 'name' => $c->name, 'package' => $this->roles->packageTitle($c->package)])->all());
    }
}
