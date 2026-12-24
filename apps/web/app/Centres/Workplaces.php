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
            ->whereIn('id', DB::table('workplaces')->where('account_id', $account->id)->where(fn ($q) => $q->whereNull('invitation_ends_at')->orWhere('invitation_ends_at', '>', now()))->select('centre_id'))
            ->where('status', 'active')->orderBy('name')->get()
            ->map(fn (Centre $c): array => ['id' => $c->id, 'name' => $c->name, 'package' => $this->roles->packageTitle($c->package)])->all());
    }

    /**
     * Centres where the person came too late. They have to ask for a new invitation.
     *
     * @return list<string>
     */
    public function ended(Account $account): array
    {
        return array_values(Centre::query()->whereIn('id', DB::table('workplaces')->where('account_id', $account->id)->where('invitation_ends_at', '<=', now())->select('centre_id'))->orderBy('name')->pluck('name')->all());
    }
}
