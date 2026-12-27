<?php

declare(strict_types=1);

namespace App\Exchange;

use App\Booking\CareLink;
use App\Booking\LinkedFiles;
use App\Centres\Centre;
use App\Identity\Account;
use App\Patients\Patient;
use App\Privacy\AccountEvents;

/** The patient says yes or stop in the own account. For yourself, and for your children under 12. */
final readonly class MySystems
{
    public function __construct(private LinkedFiles $files, private ExchangeDesk $desk, private AccountEvents $events) {}

    /** @param  list<string>  $kinds */
    public function yes(Account $account, string $linkId, string $system, array $kinds): void
    {
        $name = $this->inside($account, $linkId, fn (Centre $centre, CareLink $link, Patient $patient): string => $this->desk->yes($system, $patient, $kinds, 'app', $centre, null, $link)->system->name);
        $this->events->add($account, 'system_yes', ['person' => CareLink::mine($account, $linkId)->person->first_name, 'system' => $name]);
    }

    public function stop(Account $account, string $linkId, string $system): void
    {
        $name = $this->inside($account, $linkId, fn (Centre $centre, CareLink $link, Patient $patient): ?string => $this->desk->no($system, $patient, null) ? ExchangeSystem::query()->findOrFail($system)->name : null);
        $name === null || $this->events->add($account, 'system_stop', ['person' => CareLink::mine($account, $linkId)->person->first_name, 'system' => $name]);
    }

    /**
     * @template T
     *
     * @param  callable(Centre, CareLink, Patient): T  $work
     * @return T
     */
    private function inside(Account $account, string $linkId, callable $work): mixed
    {
        $link = CareLink::mine($account, $linkId);
        abort_unless($link->seesAll() && ($link->person->relation === 'self' || ! $link->person->isAdult()), 404);

        return $this->files->inside($link, function (Centre $centre, CareLink $link) use ($work): array {
            abort_unless($this->desk->on($centre), 404);

            return [$work($centre, $link, Patient::query()->findOrFail($link->patient_id))];
        })[0] ?? abort(404);
    }
}
