<?php

declare(strict_types=1);

namespace App\Centres;

use App\Activity\ActivityLog;
use App\Country\Country;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Launch\LaunchGate;
use App\Messages\Messenger;
use App\Refusal;
use App\Security\CentreKeys;
use App\Tenancy\CentreContext;
use App\Watch\Cell;
use App\Watch\Eyes;
use Illuminate\Support\Facades\DB;

/** Opens a new centre in this cell, with its own key and its first owner. */
final readonly class OpenCentre
{
    public function __construct(private CentreKeys $keys, private CentreContext $context, private Team $team, private ActivityLog $log, private Messenger $messenger, private LaunchGate $gate) {}

    public function open(string $name, string $package, Phone $ownerPhone, string $ownerName, HqMember $by): Centre
    {
        return DB::transaction(function () use ($name, $package, $ownerPhone, $ownerName, $by): Centre {
            $this->gate->letCentreIn();
            app()->isProduction() && Country::here()->test && throw new Refusal('This is a made-up country. Set PLATFORM_COUNTRY to a real one.');
            $this->room();
            $centre = Centre::create([
                'name' => $name,
                'package' => $package,
                'cell' => config()->string('platform.cell'),
                'country' => config()->string('platform.country'),
                'locked_key' => $this->keys->newLockedKey(),
            ]);

            $this->context->run($centre->id, fn () => $this->team->invite($ownerPhone, $ownerName, ['centre-owner'], null));
            $this->tellOwner($centre, $ownerName, (string) $ownerPhone);
            $this->log->hq($by, 'centre.opened', ['centre' => $name, 'package' => $package, 'cell' => $centre->cell]);

            return $centre;
        });
    }

    /** A cell that takes more and more centres gets slow for all of them. */
    private function room(): void
    {
        // Two people may open a centre at the same time.
        DB::statement("select pg_advisory_xact_lock(hashtext('cell-room'))");

        if (Eyes::used() < config()->integer('platform.cell_room')) {
            return;
        }

        $next = Cell::query()->where('seen_at', '>', now()->subMinutes(10))->orderBy('name')->get()->first(fn (Cell $c): bool => $c->report !== null && ! $c->report['test'] && $c->report['used'] < $c->report['room']);

        throw new Refusal('This cell is full. '.($next === null ? 'Prepare the next one first, page Cells.' : "Open the centre in {$next->title}, at {$next->address}."));
    }

    public function tellOwner(Centre $centre, string $name, string $phone): void
    {
        $this->messenger->fromHq('owner_invited', ['name' => $name, 'centre' => $centre->name, 'link' => route('sign-in')], $phone, "centre:{$centre->id}");
    }
}
