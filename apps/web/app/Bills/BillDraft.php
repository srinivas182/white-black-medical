<?php

declare(strict_types=1);

namespace App\Bills;

/** What the desk asks for. Prices are not in it: the server looks them up. */
final readonly class BillDraft
{
    /** @param  list<array{service: string, quantity: int}>  $lines */
    public function __construct(
        public string $patient,
        public string $payer,
        public ?string $doctor,
        public array $lines,
        public string $discount,
        public string $reason,
        public string $billTo,
        public int $expected,
        public string $key,
        public ?string $visit = null,
        /** Filled when nobody of the team made it: a patient bought online. */
        public ?string $madeBy = null,
        /** The emergency that this bill is for. */
        public ?string $after = null,
        /** @var ?list<array{service_id: string, name: string, quantity: int, price_cents: int, vat_kind: string, vat_rate: int}> Lines of a stay, with the prices of its own list. Then `lines` is empty. */
        public ?array $stay = null,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /** @param  array<string, mixed>  $kept  Written by toArray. */
    public static function from(array $kept): self
    {
        return new self(...$kept);
    }
}
