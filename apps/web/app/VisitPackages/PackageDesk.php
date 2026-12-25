<?php

declare(strict_types=1);

namespace App\VisitPackages;

use App\Activity\ActivityLog;
use App\Bills\Bill;
use App\Bills\BillDraft;
use App\Bills\BillMaker;
use App\Calls\Call;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Patients\Patient;
use App\Prices\Money;
use App\Prices\Payer;
use App\Prices\PriceList;
use App\Prices\Service;
use App\Refusal;
use App\Updates\Updates;

/**
 * Visits paid ahead. The centre sells them, the money goes to the centre, we only count.
 * Never without a number: "as often as you like for a fixed fee" would be a medical scheme.
 */
final readonly class PackageDesk
{
    private const string PATIENT = 'A patient, online';

    public function __construct(private Updates $updates, private PackageRules $rules, private BillMaker $bills, private ActivityLog $log) {}

    /** New ones may be sold. Only after HQ has written down the yes of a lawyer. */
    public function sells(Centre $centre): bool
    {
        return $this->updates->has('visit-packages', $centre);
    }

    /** What was bought stays usable, also when selling is taken back. */
    public function known(Centre $centre): bool
    {
        return $this->sells($centre) || PatientPackage::query()->exists();
    }

    public function offer(string $name, string $serviceId, int $visits, Centre $centre, StaffMember $by): PackageOffer
    {
        $this->sells($centre) || abort(404);
        $service = Service::query()->where('offered', true)->find($serviceId) ?? throw new Refusal('Choose a service that you offer.');

        if (! in_array($service->kind, ['visit', 'video'], true)) {
            throw new Refusal('Only visits can be paid ahead: in the building or online.');
        }

        $this->price($service, $centre);

        if (PackageOffer::query()->where('open', true)->whereRaw('lower(name) = lower(?)', [$name])->exists()) {
            throw new Refusal("You already sell {$name}.");
        }

        $offer = PackageOffer::create(['name' => $name, 'service_id' => $service->id, 'visits' => $visits]);
        $this->log->centre($by, 'package.offered', ['name' => $name]);

        return $offer;
    }

    public function turn(PackageOffer $offer, bool $open, Centre $centre, StaffMember $by): void
    {
        ! $open || $this->sells($centre) || abort(404);
        $offer->update(['open' => $open]);
        $this->log->centre($by, $open ? 'package.offered' : 'package.stopped', ['name' => $offer->name]);
    }

    /** What one visit costs a patient who pays. The same for everybody, and never less because it is paid ahead: see the rules of the HPCSA. */
    public function price(Service $service, Centre $centre): int
    {
        return PriceList::load()->on(Country::of($centre->country)->today()->toDateString(), $service->id, Payer::Cash) ?? throw new Refusal("{$service->name} has no price yet. Set it under Prices.");
    }

    /**
     * Makes the bill. The visits can be used when it is paid.
     *
     * @param  int  $expected  The total on the screen, in cents
     */
    public function sell(PackageOffer $offer, Patient $patient, int $expected, string $billTo, string $key, Centre $centre, StaffMember $by, bool $byPatient = false): PatientPackage
    {
        $this->sells($centre) || abort(404);
        $known = Bill::query()->where('key', $key)->first();

        if ($known !== null) {
            return PatientPackage::query()->where('bill_id', $known->id)->sole();
        }

        if (! $offer->open || ! $offer->service->offered) {
            throw new Refusal('This package is no longer sold.');
        }

        // Two taps on two phones come one after the other.
        Patient::query()->lockForUpdate()->findOrFail($patient->id);
        $has = PatientPackage::query()->with(['uses', 'bill.payments', 'bill.creditNote'])->where('patient_id', $patient->id)->whereNull('ended_at')->get()->filter(fn (PatientPackage $p): bool => $p->left() > 0);

        if ($has->contains(fn (PatientPackage $p): bool => $p->package_offer_id === $offer->id && ! $p->paid())) {
            throw new Refusal('This package is waiting to be paid already. Open its bill.');
        }

        if ($has->count() >= $this->rules->number('perPatient')) {
            throw new Refusal("{$this->rules->number('perPatient')} packages at one time are enough. Use one up first.");
        }

        $price = $this->price($offer->service, $centre);
        $bill = $this->bills->make(new BillDraft($patient->id, Payer::Cash->value, null, [['service' => $offer->service_id, 'quantity' => $offer->visits]], '', '', $billTo, $expected, $key, null, $byPatient ? self::PATIENT : null), $centre, $by);

        if (! $bill instanceof Bill) {
            throw new Refusal('This package could not be made.');
        }

        $package = PatientPackage::create(['patient_id' => $patient->id, 'package_offer_id' => $offer->id, 'service_id' => $offer->service_id, 'bill_id' => $bill->id, 'name' => $offer->name, 'visits' => $offer->visits, 'price_cents' => $price]);
        $this->log->centre($byPatient ? null : $by, 'package.sold', ['person' => $patient->name(), 'number' => (string) $bill->number], self::PATIENT, $patient->id);

        return $package;
    }

    /** The package that can pay for this visit, or null. The oldest first. */
    public function fits(Visit $visit): ?PatientPackage
    {
        return PatientPackage::query()->with(['uses', 'bill.payments', 'bill.creditNote'])->where(['patient_id' => $visit->patient_id, 'service_id' => $visit->service_id])->whereNull('ended_at')->oldest()->get()
            ->first(fn (PatientPackage $p): bool => $p->paid() && $p->left() > 0);
    }

    /** Only for a visit that took place. */
    public function take(Visit $visit, StaffMember $by): PackageUse
    {
        $visit = Visit::query()->lockForUpdate()->findOrFail($visit->id);

        if ($visit->bill_id !== null || PackageUse::query()->where('visit_id', $visit->id)->whereNull('undone_at')->exists()) {
            throw new Refusal('This visit is paid or has a bill already.');
        }

        if ($visit->state !== VisitState::Done) {
            throw new Refusal('Only a visit that is done can be taken from a package.');
        }

        if (Call::query()->where(['visit_id' => $visit->id, 'ended' => 'broken'])->exists()) {
            throw new Refusal('The line did not work, so this visit is not counted.');
        }

        $package = $this->fits($visit) ?? throw new Refusal('No package of this patient has a visit left for this service.');
        PatientPackage::query()->lockForUpdate()->findOrFail($package->id);

        if ($package->load('uses')->left() < 1) {
            throw new Refusal('Somebody just took the last visit of this package.');
        }

        $use = PackageUse::create(['patient_package_id' => $package->id, 'visit_id' => $visit->id, 'taken_by' => $by->id]);
        $visit->update(['bill_id' => $package->bill_id]);
        $this->log->centre($by, 'package.used', ['person' => $visit->patient->name(), 'left' => (string) $package->load('uses')->left()], patientId: $visit->patient_id);

        return $use;
    }

    public function undo(Visit $visit, string $why, StaffMember $by): void
    {
        $use = PackageUse::query()->lockForUpdate()->where('visit_id', $visit->id)->whereNull('undone_at')->first() ?? throw new Refusal('This visit was not taken from a package.');
        $package = PatientPackage::query()->findOrFail($use->patient_package_id);

        if ($package->ended_at !== null) {
            throw new Refusal('The rest of this package was given back already.');
        }

        $use->update(['undone_at' => now(), 'undone_by' => $by->id, 'undone_why' => $why]);
        $visit->update(['bill_id' => null]);
        $this->log->centre($by, 'package.undone', ['person' => $visit->patient->name(), 'why' => $why], patientId: $visit->patient_id);
    }

    /** The patient does not have to say why. */
    public function askBack(PatientPackage $package): void
    {
        if ($package->left() < 1) {
            throw new Refusal('Nothing is left of this package.');
        }

        if ($package->asked_back_at === null) {
            $package->update(['asked_back_at' => now()]);
            $this->log->centre(null, 'package.asked_back', ['person' => $package->patient->name()], self::PATIENT, $package->patient_id);
        }
    }

    /**
     * Ends the package. What was not used comes off the bill, and the bill says what to give back.
     *
     * @return Bill The bill of the package
     */
    public function end(PatientPackage $package, string $why, Centre $centre, StaffMember $by): Bill
    {
        $package = PatientPackage::query()->with(['uses', 'bill'])->lockForUpdate()->findOrFail($package->id);

        if ($package->ended_at !== null) {
            throw new Refusal('This package has ended already.');
        }

        if ($package->left() < 1) {
            throw new Refusal('All visits were used. There is nothing to give back.');
        }

        $this->bills->creditRest($package->bill, $package->left(), $why, $centre, $by);
        $left = $package->left() * $package->price_cents;
        $package->update(['ended_at' => now()]);
        $this->log->centre($by, 'package.ended', ['person' => $package->patient->name(), 'amount' => Money::text($left, Country::of($centre->country)->sign)], patientId: $package->patient_id);

        return $package->bill->refresh();
    }
}
