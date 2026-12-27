<?php

declare(strict_types=1);

namespace App\OwnPart;

use App\Claims\BenefitCheck;
use App\Claims\ClaimCheck;
use App\Country\Country;
use App\Diary\Visit;
use App\Patients\Patient;
use App\Prices\Payer;
use App\Prices\PriceList;

/**
 * What a visit costs most likely, before it happens. Only the visit itself, with the price of this centre and what the medical aid said.
 * It is never a promise: the medical aid decides after the visit, and tests or treatment come on top.
 *
 * @phpstan-type Cost array{payer: string, kind: string, price: int, least: int, most: int, said: ?string, left: ?int}
 */
final readonly class LikelyCost
{
    public function __construct(private OwnPartRules $rules) {}

    /** @return ?Cost Null: the centre has not set a price */
    public function of(PriceList $prices, string $day, string $service, ?string $staff, string $payer, ?BenefitCheck $check): ?array
    {
        $cash = $prices->on($day, $service, Payer::Cash, $staff);
        $aid = $prices->on($day, $service, Payer::MedicalAid, $staff);
        $said = ['said' => $check?->day, 'left' => $check?->left_over === 'part' ? $check->cents : null];

        if ($payer !== Payer::MedicalAid->value) {
            return $cash === null ? null : ['payer' => 'cash', 'kind' => 'cash', 'price' => $cash, 'least' => $cash, 'most' => $cash, 'said' => null, 'left' => null];
        }

        // Not a member any more: then the cash price counts.
        if ($check?->active === 'no') {
            $price = $cash ?? $aid;

            return $price === null ? null : ['payer' => 'medical_aid', 'kind' => 'no', 'price' => $price, 'least' => $price, 'most' => $price, ...$said];
        }

        if ($aid === null) {
            return null;
        }

        return ['payer' => 'medical_aid', 'price' => $aid, ...match ($check?->active === 'yes' ? $check->left_over : 'unknown') {
            // Even then the medical aid can pay less than this centre asks.
            'enough' => ['kind' => 'enough', 'least' => 0, 'most' => $aid],
            'none' => ['kind' => 'none', 'least' => $aid, 'most' => $aid],
            'part' => ['kind' => 'part', 'least' => $check?->cents === null ? 0 : max(0, $aid - $check->cents), 'most' => $aid],
            default => ['kind' => 'ask', 'least' => 0, 'most' => $aid],
        }, ...$said];
    }

    /** The newest answer that still counts, about the membership that stands in the file now. */
    public function answer(Patient $patient, Country $country): ?BenefitCheck
    {
        $aid = $patient->medical_aid;

        return $aid === null ? null : BenefitCheck::query()->where('patient_id', $patient->id)->where('day', '>=', $country->today()->subDays($this->rules->sureDays)->toDateString())->orderByDesc('id')->get()
            ->first(fn (BenefitCheck $b): bool => $b->member === ClaimCheck::membership($aid));
    }

    /** @return ?Cost */
    public function visit(Visit $visit, Patient $patient, Country $country, bool $withAnswer = true): ?array
    {
        return $this->of(PriceList::load(), $visit->starts_at->copy()->setTimezone($country->timezone)->toDateString(), (string) $visit->service_id, $visit->staff_member_id, $patient->payer, $withAnswer ? $this->answer($patient, $country) : null);
    }

    /** Keeps what the patient saw when booking. */
    public function keep(Visit $visit, Patient $patient, Country $country, bool $withAnswer): void
    {
        $cost = $this->visit($visit, $patient, $country, $withAnswer);
        $cost === null || VisitCost::create(['visit_id' => $visit->id, 'payer' => $cost['payer'], 'kind' => $cost['kind'], 'price_cents' => $cost['price'], 'least_cents' => $cost['least'], 'most_cents' => $cost['most'], 'said_on' => $cost['said']]);
    }

    /** @return ?array{payer: string, kind: string, price: int, least: int, most: int, said: ?string, left: null, on: string} What the patient was told */
    public function told(Visit $visit, Country $country): ?array
    {
        $c = VisitCost::query()->where('visit_id', $visit->id)->orderByDesc('id')->first();

        return $c === null ? null : ['payer' => $c->payer, 'kind' => $c->kind, 'price' => $c->price_cents, 'least' => $c->least_cents, 'most' => $c->most_cents, 'said' => $c->said_on, 'left' => null, 'on' => $c->created_at->copy()->setTimezone($country->timezone)->toDateString()];
    }
}
