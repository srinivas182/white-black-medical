<?php

declare(strict_types=1);

namespace App\VisitPackages;

use App\Centres\Centre;
use App\Country\Country;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Patients\Patient;
use App\Prices\Payer;
use App\Prices\PriceList;
use App\Prices\Service;
use Illuminate\Support\Carbon;

/** Visits paid ahead, in the shape that screens need. */
final readonly class PackageReport
{
    private const int WEEKS = 8;

    private const array WITH = ['patient', 'service', 'bill.payments', 'bill.creditNote', 'uses.visit.person'];

    public function __construct(private PackageDesk $desk, private PackageRules $rules) {}

    /** @return array<string, mixed> */
    public function page(Centre $centre): array
    {
        $country = Country::of($centre->country);
        $all = PatientPackage::query()->with(self::WITH)->whereNull('ended_at')->latest()->limit(500)->get();
        $live = $all->filter(fn (PatientPackage $p): bool => $p->left() > 0);
        $paid = $live->filter(fn (PatientPackage $p): bool => $p->paid());
        $used = PackageUse::query()->whereNull('undone_at')->where('created_at', '>=', $country->today()->startOfWeek()->subWeeks(self::WEEKS - 1))->get();
        $old = now()->subYears($this->rules->number('lookAfterYears'));

        return [
            'sells' => $this->desk->sells($centre),
            'offers' => $this->offers($centre, false),
            'services' => array_values(Service::query()->where('offered', true)->whereIn('kind', ['visit', 'video'])->orderBy('name')->get()->map(fn (Service $s): array => ['id' => $s->id, 'name' => $s->name, 'price' => $this->price($s, $country)])->all()),
            'numbers' => [
                'left' => $paid->sum(fn (PatientPackage $p): int => $p->left()),
                // Not income yet: this money belongs to patients.
                'owed' => $paid->sum(fn (PatientPackage $p): int => $p->left() * $p->price_cents),
                'patients' => $paid->pluck('patient_id')->unique()->count(), 'month' => PackageUse::query()->whereNull('undone_at')->where('created_at', '>=', $country->today()->startOfMonth())->count(),
                'asked' => $live->whereNotNull('asked_back_at')->count(),
            ],
            'packages' => array_values($live->sortByDesc(fn (PatientPackage $p): bool => $p->asked_back_at !== null)->map(fn (PatientPackage $p): array => [...$this->line($p, $country), 'patient' => $p->patient->name(), 'patientId' => $p->patient_id, 'old' => $p->created_at->lt($old), 'stuck' => ! $p->service->offered])->all()),
            'weeks' => $this->weeks($used->map(fn (PackageUse $u): Carbon => $u->created_at)->all(), $country),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function offers(Centre $centre, bool $open): array
    {
        $country = Country::of($centre->country);

        return array_values(PackageOffer::query()->with('service')->when($open, fn ($q) => $q->where('open', true))->orderByDesc('open')->orderBy('visits')->get()->map(function (PackageOffer $o) use ($country): array {
            $price = $o->service->offered ? $this->price($o->service, $country) : null;

            return ['id' => $o->id, 'name' => $o->name, 'service' => $o->service->name, 'video' => $o->service->kind === 'video', 'visits' => $o->visits, 'open' => $o->open, 'price' => $price, 'total' => $price === null ? null : $price * $o->visits];
        })->filter(fn (array $o): bool => ! $open || $o['total'] !== null)->all());
    }

    /** @return list<array<string, mixed>> */
    public function ofPatient(Patient $patient, Centre $centre): array
    {
        return array_values(PatientPackage::query()->with(self::WITH)->where('patient_id', $patient->id)->latest()->limit(20)->get()->map(fn (PatientPackage $p): array => $this->line($p, Country::of($centre->country)))->all());
    }

    /** @return array<string, mixed> */
    public function line(PatientPackage $p, Country $country): array
    {
        return [
            'id' => $p->id, 'name' => $p->name, 'service' => $p->service->name, 'visits' => $p->visits, 'left' => $p->left(), 'price' => $p->price_cents, 'back' => $p->left() * $p->price_cents, 'state' => $p->state(),
            'bill' => $p->bill_id, 'number' => $p->bill->number, 'toPay' => max(0, $p->bill->open()), 'bought' => $this->day($p->created_at, $country), 'asked' => $p->asked_back_at === null ? null : $this->day($p->asked_back_at, $country),
            'uses' => array_values($p->uses->whereNull('undone_at')->map(fn (PackageUse $u): array => ['id' => $u->id, 'visit' => $u->visit_id, 'day' => $this->day($u->visit->starts_at, $country), 'person' => $u->visit->person->name])->all()),
        ];
    }

    /** @return ?array{name: string, left: int, taken: bool, may: bool} For the page of a visit */
    public function forVisit(Visit $visit): ?array
    {
        $use = PackageUse::query()->where('visit_id', $visit->id)->whereNull('undone_at')->first();
        $package = $use === null ? ($visit->bill_id === null ? $this->desk->fits($visit) : null) : PatientPackage::query()->with('uses')->findOrFail($use->patient_package_id);

        return $package === null ? null : ['name' => $package->name, 'left' => $package->left(), 'taken' => $use !== null, 'may' => $use === null && $visit->state === VisitState::Done];
    }

    private function price(Service $service, Country $country): ?int
    {
        return PriceList::load()->on($country->today()->toDateString(), $service->id, Payer::Cash);
    }

    private function day(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->toDateString();
    }

    /**
     * @param  array<array-key, Carbon>  $moments
     * @return array{labels: list<string>, values: list<int>}
     */
    private function weeks(array $moments, Country $country): array
    {
        [$labels, $values] = [[], []];

        for ($i = self::WEEKS - 1; $i >= 0; $i--) {
            $from = $country->today()->startOfWeek()->subWeeks($i);
            $labels[] = $from->format('j M');
            $values[] = count(array_filter($moments, fn (Carbon $m): bool => $m->gte($from) && $m->lt($from->copy()->addWeek())));
        }

        return ['labels' => $labels, 'values' => $values];
    }
}
