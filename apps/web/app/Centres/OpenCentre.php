<?php

declare(strict_types=1);

namespace App\Centres;

use App\Activity\ActivityLog;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Launch\LaunchGate;
use App\Messages\Messenger;
use App\Security\CentreKeys;
use App\Tenancy\CentreContext;
use Illuminate\Support\Facades\DB;

/** Opens a new centre in this cell, with its own key and its first owner. */
final readonly class OpenCentre
{
    public function __construct(private CentreKeys $keys, private CentreContext $context, private Team $team, private ActivityLog $log, private Messenger $messenger, private LaunchGate $gate) {}

    public function open(string $name, string $package, Phone $ownerPhone, string $ownerName, HqMember $by): Centre
    {
        return DB::transaction(function () use ($name, $package, $ownerPhone, $ownerName, $by): Centre {
            $this->gate->letCentreIn();
            $centre = Centre::create([
                'name' => $name,
                'package' => $package,
                'cell' => config()->string('platform.cell'),
                'country' => config()->string('platform.country'),
                'locked_key' => $this->keys->newLockedKey(),
            ]);

            $this->context->run($centre->id, fn () => $this->team->invite($ownerPhone, $ownerName, ['centre-owner'], null));
            $this->tellOwner($centre, $ownerName, (string) $ownerPhone);
            $this->log->hq($by, 'centre.opened', ['centre' => $name, 'package' => $package]);

            return $centre;
        });
    }

    public function tellOwner(Centre $centre, string $name, string $phone): void
    {
        $this->messenger->fromHq('owner_invited', ['name' => $name, 'centre' => $centre->name, 'link' => route('sign-in')], $phone, "centre:{$centre->id}");
    }
}
