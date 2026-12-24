<?php

declare(strict_types=1);

namespace App\Prices;

use Illuminate\Support\Collection;

/** Reads prices. The own price of a person comes first, then the price of the centre. */
final readonly class PriceList
{
    /** @param  Collection<int, ServicePrice>  $lines Oldest day first. */
    private function __construct(private Collection $lines) {}

    public static function load(): self
    {
        return new self(ServicePrice::query()->orderBy('starts_on')->get());
    }

    /** What a service costs on a day, in cents. Null: no price is set yet. */
    public function on(string $day, string $serviceId, Payer $payer, ?string $staffMemberId = null): ?int
    {
        $own = $staffMemberId === null ? null : $this->latest($day, $serviceId, $payer, $staffMemberId);

        return $own->amount_cents ?? $this->latest($day, $serviceId, $payer, null)?->amount_cents;
    }

    /** The first change after a day. */
    public function next(string $day, string $serviceId, Payer $payer, ?string $staffMemberId = null): ?ServicePrice
    {
        return $this->of($serviceId, $payer, $staffMemberId)->first(fn (ServicePrice $p): bool => $p->starts_on > $day);
    }

    /** @return Collection<int, ServicePrice> */
    public function history(string $serviceId): Collection
    {
        return $this->lines->where('service_id', $serviceId)->values();
    }

    private function latest(string $day, string $serviceId, Payer $payer, ?string $staffMemberId): ?ServicePrice
    {
        return $this->of($serviceId, $payer, $staffMemberId)->last(fn (ServicePrice $p): bool => $p->starts_on <= $day);
    }

    /** @return Collection<int, ServicePrice> */
    private function of(string $serviceId, Payer $payer, ?string $staffMemberId): Collection
    {
        return $this->lines->filter(fn (ServicePrice $p): bool => $p->service_id === $serviceId && $p->payer === $payer && $p->staff_member_id === $staffMemberId);
    }
}
