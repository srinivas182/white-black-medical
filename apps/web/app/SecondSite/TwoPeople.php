<?php

declare(strict_types=1);

namespace App\SecondSite;

use App\Access\HqAbility;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Identity\SecondStep;
use App\Refusal;

/** Two different people of HQ, each with the code of the own app. The second site can only read, so used codes are written down after the switch. */
final readonly class TwoPeople
{
    public function __construct(private SecondStep $step) {}

    /**
     * @param  array{string, string}  $phones
     * @param  array{string, string}  $codes
     * @return array{names: string, used: array<string, int>}
     */
    public function check(array $phones, array $codes): array
    {
        $members = array_map(function (string $phone): HqMember {
            $account = Account::query()->where('phone_index', Phone::from($phone)->index())->first();
            $member = $account === null ? null : HqMember::query()->firstWhere('account_id', $account->id);

            return $member !== null && $member->may(HqAbility::KeepRunning) ? $member : throw new Refusal('Both have to be people of HQ who take alarms.');
        }, $phones);

        $members[0]->id === $members[1]->id && throw new Refusal('It needs two different people.');
        $members[0]->may(HqAbility::HandleUpdates) || $members[1]->may(HqAbility::HandleUpdates) || throw new Refusal('One of the two has to be a super admin.');
        $used = [];

        foreach ($members as $n => $member) {
            $step = $this->step->read(Account::query()->findOrFail($member->account_id), $codes[$n]);
            $used[$member->account_id] = $step ?? throw new Refusal("The code of {$member->name} is not right. Wait for the next one, and start again.");
        }

        return ['names' => "{$members[0]->name} and {$members[1]->name}", 'used' => $used];
    }

    /** @param  array<string, int>  $used */
    public function remember(array $used): void
    {
        foreach ($used as $account => $step) {
            Account::query()->whereKey($account)->update(['authenticator_last_step' => $step]);
        }
    }
}
