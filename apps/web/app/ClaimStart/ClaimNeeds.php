<?php

declare(strict_types=1);

namespace App\ClaimStart;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Claims\ClaimNumbers;
use App\Claims\ClaimService;
use App\Claims\CodeList;
use App\Claims\SwitchGate;
use App\ClaimTrial\SideBySide;
use App\ClaimTrial\SwitchAid;
use App\Connections\Connections;

/** Called inside a centre: what is missing before its first real claim. */
final readonly class ClaimNeeds
{
    public function __construct(private Connections $connections, private SwitchGate $gate, private ClaimNumbers $numbers, private SideBySide $side) {}

    /** @return array{service: string, needs: list<string>} Keys of needs in claim-start.json */
    public function of(Centre $centre): array
    {
        $service = $this->connections->proven('claims')->service ?? '';
        $real = $service !== '' && $service !== SwitchGate::TEST;

        return ['service' => $service, 'needs' => array_values(array_filter([
            $service === '' ? 'no_link' : null,
            $service === SwitchGate::TEST ? 'test_only' : null,
            $real && ! $this->gate->isApproved($service) ? 'no_certificate' : null,
            $real && SwitchAid::query()->where('service', $service)->whereNull('stopped_at')->doesntExist() ? 'no_aid' : null,
            trim($this->numbers->typed()['centre']) === '' ? 'no_number' : null,
            ClaimService::query()->where('code', '<>', '')->doesntExist() ? 'no_service' : null,
            StaffMember::query()->where('status', 'active')->get()->filter(fn (StaffMember $m): bool => $m->may(Ability::ConfirmCodes))->isEmpty() ? 'no_doctor' : null,
            CodeList::query()->where('state', 'on')->doesntExist() ? 'no_list' : null,
            $this->compared($centre) ? null : 'no_side',
        ]))];
    }

    /** For one medical aid it was the same long enough, and all the money fits. */
    private function compared(Centre $centre): bool
    {
        if (! $this->side->on($centre)) {
            return false;
        }

        /** @var array{schemes: list<array{enough: bool}>, money: array{fits: bool}} $page */
        $page = $this->side->page($centre);

        return $page['money']['fits'] && in_array(true, array_column($page['schemes'], 'enough'), true);
    }
}
