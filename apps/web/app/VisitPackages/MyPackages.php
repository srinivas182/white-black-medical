<?php

declare(strict_types=1);

namespace App\VisitPackages;

use App\Booking\CareLink;
use App\Booking\LinkedFiles;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Identity\Account;
use App\Look\Looks;
use App\Online\PayLinks;
use App\Patients\Patient;
use App\Privacy\AccountEvents;
use App\Refusal;
use Illuminate\Support\Facades\DB;

/** Visits paid ahead, on the side of the patient. Only for files that this account may see in full: a package says what was done and when. */
final readonly class MyPackages
{
    public function __construct(private LinkedFiles $files, private PackageDesk $desk, private PackageReport $report, private PayLinks $links, private Looks $looks, private AccountEvents $events) {}

    /** @return array{mine: list<array<string, mixed>>, offers: list<array<string, mixed>>} */
    public function all(Account $account): array
    {
        [$mine, $offers] = [[], []];

        foreach ($this->mine($account) as $link) {
            $this->files->inside($link, function (Centre $centre, CareLink $link) use (&$mine, &$offers): void {
                $patient = Patient::query()->findOrFail($link->patient_id);
                $about = ['link' => $link->id, 'centre' => $this->looks->of($centre)->name(), 'who' => $link->person->first_name];
                $mine = [...$mine, ...array_map(fn (array $p): array => [...$p, ...$about], $this->desk->known($centre) ? $this->report->ofPatient($patient, $centre) : [])];
                $offers = [...$offers, ...array_map(fn (array $o): array => [...$o, ...$about], $this->desk->sells($centre) ? $this->report->offers($centre, true) : [])];
            });
        }

        return ['mine' => $mine, 'offers' => $offers];
    }

    /** Is there something to show? Most centres sell nothing ahead. */
    public function any(Account $account): bool
    {
        return array_any($this->mine($account), fn (CareLink $link): bool => $this->files->inside($link, fn (Centre $centre, CareLink $link): bool => PatientPackage::query()->where('patient_id', $link->patient_id)->exists() || ($this->desk->sells($centre) && PackageOffer::query()->where('open', true)->exists())) === true);
    }

    /** @return ?string The page to pay on. Null: this centre has no online payment, so the patient pays at the desk. */
    public function buy(Account $account, string $linkId, string $offerId, int $expected, string $key): ?string
    {
        $done = $this->files->inside($this->link($account, $linkId), function (Centre $centre, CareLink $link) use ($account, $offerId, $expected, $key): array {
            // Somebody of the centre has to stand for the bill. On the paper stands who really made it.
            $owner = StaffMember::query()->where('status', '<>', 'stopped')->oldest()->get()->first(fn (StaffMember $m): bool => $m->isOwner()) ?? throw new Refusal('Please call the centre.');
            $package = $this->desk->sell(PackageOffer::query()->with('service')->findOrFail($offerId), Patient::query()->findOrFail($link->patient_id), $expected, '', $key, $centre, $owner, true);
            $this->events->add($account, 'package_bought', ['person' => $link->person->first_name, 'centre' => $this->looks->of($centre)->name()]);

            return [$this->links->possible($package->bill) ? $this->links->make($package->bill) : null];
        }) ?? abort(404);

        return $done[0];
    }

    /** The page to pay on for a package that is not paid yet. */
    public function pay(Account $account, string $linkId, string $packageId): ?string
    {
        $done = $this->files->inside($this->link($account, $linkId), function (Centre $centre, CareLink $link) use ($packageId): array {
            $package = PatientPackage::query()->where('patient_id', $link->patient_id)->findOrFail($packageId);

            return [$this->links->possible($package->bill) ? $this->links->make($package->bill) : null];
        }) ?? abort(404);

        return $done[0];
    }

    public function askBack(Account $account, string $linkId, string $packageId): void
    {
        $this->files->inside($this->link($account, $linkId), function (Centre $centre, CareLink $link) use ($packageId): void {
            DB::transaction(fn () => $this->desk->askBack(PatientPackage::query()->with(['uses', 'patient'])->where('patient_id', $link->patient_id)->lockForUpdate()->findOrFail($packageId)));
        });
    }

    private function link(Account $account, string $id): CareLink
    {
        $link = CareLink::mine($account, $id);
        abort_unless($link->seesAll(), 404);

        return $link;
    }

    /** @return list<CareLink> */
    private function mine(Account $account): array
    {
        return array_values(CareLink::query()->with('person')->whereIn('person_id', $account->people()->select('id'))->oldest()->get()->filter(fn (CareLink $l): bool => $l->seesAll())->all());
    }
}
