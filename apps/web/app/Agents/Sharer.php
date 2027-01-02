<?php

declare(strict_types=1);

namespace App\Agents;

use App\Access\RoleBook;
use App\Centres\StaffMember;
use App\Identity\Account;
use App\Shop\VendorMember;
use App\Tenancy\CentreContext;
use Illuminate\Http\Request;

/** Everybody can share, from wherever they work. So the name is there already, and the posts for the own kind of work come first. */
final readonly class Sharer
{
    private const array BY_ROLE = [
        'receptionist' => 'reception', 'call-centre-agent' => 'reception', 'admissions-clerk' => 'reception', 'billing-and-claims' => 'money', 'centre-finance' => 'money', 'case-manager' => 'money', 'doctor-and-solo-gp' => 'doctors', 'clinical-associate' => 'doctors',
        'centre-owner' => 'centres', 'practice-manager' => 'centres', 'human-resources' => 'centres', 'quality-lead' => 'centres', 'stock-and-dispensary' => 'centres', 'nurse' => 'nurses', 'ward-nurse' => 'nurses', 'midwife' => 'nurses', 'theatre-nurse' => 'nurses', 'community-health-worker' => 'nurses',
        'radiographer-or-sonographer' => 'imaging', 'radiologist' => 'imaging',
    ];

    private const array BY_GROUP = ['laboratory' => 'laboratories', 'hospital' => 'hospitals', 'care-team' => 'specialists', 'centre' => 'centres'];

    public function __construct(private RoleBook $roles, private CentreContext $context, private Agents $agents) {}

    /** HQ decides about the percentages, so people of HQ earn nothing here. */
    public function may(Account $account): bool
    {
        return $this->agents->isThere() && $account->hqMember === null;
    }

    /** @return array{name: string, kind: string} */
    public function who(Request $request, Account $account): array
    {
        $centre = $request->session()->get('centre_id');
        $vendor = $request->session()->get('vendor_id');

        if (is_string($centre)) {
            // The names of the team can be read only inside their centre.
            $found = $this->context->run($centre, function () use ($account): ?array {
                $me = StaffMember::query()->where('account_id', $account->id)->whereIn('status', ['active', 'invited'])->first();

                return $me === null ? null : ['name' => $me->name, 'kind' => $this->kind($me->roles)];
            });

            if ($found !== null) {
                return $found;
            }
        }

        if (is_string($vendor) && ($me = VendorMember::query()->where(['vendor_id' => $vendor, 'account_id' => $account->id])->first()) !== null) {
            return ['name' => $me->name, 'kind' => 'shops'];
        }

        $person = $account->people()->oldest()->first();

        return ['name' => $person === null ? '' : trim("{$person->first_name} {$person->last_name}"), 'kind' => 'everybody'];
    }

    /** @param  list<string>  $roles */
    private function kind(array $roles): string
    {
        foreach ($roles as $role) {
            if (isset(self::BY_ROLE[$role])) {
                return self::BY_ROLE[$role];
            }
        }

        foreach (self::BY_GROUP as $group => $kind) {
            if (array_intersect($roles, $this->roles->roleKeysIn($group)) !== []) {
                return $kind;
            }
        }

        return 'everybody';
    }
}
