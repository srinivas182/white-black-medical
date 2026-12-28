<?php

declare(strict_types=1);

namespace App\Switching;

use App\Centres\Centre;
use App\ClaimTrial\SideBySide;
use App\LabTrial\LabTrialDesk;
use App\LabTrial\LabTrialReport;

/** One page for the owner: how far are the laboratory and the claims, and may an old system be switched off? Numbers, no patient. */
final readonly class SwitchingReport
{
    public function __construct(private LabTrialDesk $lab, private LabTrialReport $labs, private SideBySide $claims) {}

    public function on(Centre $centre): bool
    {
        return $this->lab->on($centre) || $this->claims->on($centre);
    }

    /** @return array<string, mixed> */
    public function page(Centre $centre): array
    {
        $claims = $this->claims->on($centre) ? $this->claims->page($centre) : null;

        return [
            'lab' => $this->lab->on($centre) ? $this->labs->short($centre) : null, 'labOn' => $this->lab->on($centre),
            'claims' => $claims === null ? null : ['numbers' => $claims['numbers'], 'schemes' => $claims['schemes'], 'aim' => $claims['aim'], 'days' => $claims['days'], 'money' => ['fits' => $claims['money']['fits'], 'items' => count($claims['money']['items']) + $claims['money']['more']], 'gone' => count($claims['gone'])],
        ];
    }
}
