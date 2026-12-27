<?php

declare(strict_types=1);

namespace App\Employers;

use App\Booking\CareLink;
use App\Booking\LinkedFiles;
use App\Centres\Centre;
use App\Identity\Account;
use App\Privacy\AccountEvents;

/** Papers about work, in the own account. Read first, then decide. */
final readonly class MyWork
{
    public function __construct(private LinkedFiles $files, private FitDesk $fit, private EmployerDesk $desk, private EmployerReport $report, private AccountEvents $events) {}

    /** @return array{rows: list<array<string, mixed>>} */
    public function page(Account $account): array
    {
        $rows = [];

        foreach (CareLink::query()->with('person')->whereIn('person_id', $account->people()->select('id'))->oldest()->get() as $link) {
            if (self::sees($link)) {
                array_push($rows, ...($this->files->inside($link, fn (Centre $centre): array => $this->desk->on($centre) ? array_map(fn (array $r): array => [...$r, 'link' => $link->id, 'who' => $link->person->first_name], $this->report->papersOf($link->patient_id, $centre)) : []) ?? []));
            }
        }

        usort($rows, fn (array $a, array $b): int => $b['at'] <=> $a['at']);

        return ['rows' => $rows];
    }

    public function yes(Account $account, string $linkId, string $paper): void
    {
        $name = $this->inside($account, $linkId, fn (Centre $centre, CareLink $link): string => $this->fit->yes($paper, 'app', $centre, null, $link)->details['employer']);
        $this->events->add($account, 'work_yes', ['employer' => $name]);
    }

    public function stop(Account $account, string $linkId, string $paper): void
    {
        $name = $this->inside($account, $linkId, fn (Centre $centre, CareLink $link): string => $this->fit->stop($paper, null, $link)->details['employer']);
        $this->events->add($account, 'work_stop', ['employer' => $name]);
    }

    private static function sees(CareLink $link): bool
    {
        return $link->seesAll() && ($link->person->relation === 'self' || ! $link->person->isAdult());
    }

    /** @param  callable(Centre, CareLink): string  $work */
    private function inside(Account $account, string $linkId, callable $work): string
    {
        $link = CareLink::mine($account, $linkId);
        abort_unless(self::sees($link), 404);

        return $this->files->inside($link, function (Centre $centre, CareLink $link) use ($work): string {
            abort_unless($this->desk->on($centre), 404);

            return $work($centre, $link);
        }) ?? abort(404);
    }
}
