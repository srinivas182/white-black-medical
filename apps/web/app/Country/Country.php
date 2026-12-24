<?php

declare(strict_types=1);

namespace App\Country;

use Illuminate\Support\Carbon;
use RuntimeException;

/** Rules that differ per country, read from packages/domain/countries.json. Nothing of this is fixed in the code. */
final readonly class Country
{
    /**
     * @param  list<array{from: string, basisPoints: int}>  $vatRates
     * @param  int  $fullInvoiceAbove  In cents. Above it a bill with VAT needs the address of the buyer.
     * @param  list<int>  $cash  Notes and coins in cents, the biggest first.
     * @param  list<array{title: string, number: string}>  $emergency  Phone numbers for an emergency.
     * @param  list<string>  $medicalAids  Suggestions only. People can type another name.
     */
    private function __construct(
        public string $code,
        public string $sign,
        public string $currency,
        public string $timezone,
        public string $vatNumber,
        public string $vatNumberHint,
        private array $vatRates,
        public array $medicalAids,
        public int $fullInvoiceAbove,
        public string $practiceNumber,
        public string $practiceNumberHint,
        public string $companyNumber,
        public string $companyNumberHint,
        public string $quietFrom,
        public string $quietUntil,
        public array $cash,
        public array $emergency,
    ) {}

    public static function of(string $code): self
    {
        $json = file_get_contents(base_path('../../packages/domain/countries.json'));

        foreach (json_decode((string) $json, true, flags: JSON_THROW_ON_ERROR) as $c) {
            if ($c['code'] === $code) {
                return new self($c['code'], $c['sign'], $c['currency'], $c['timezone'], $c['vatNumber'], $c['vatNumberHint'], $c['vatRates'], $c['medicalAids'], $c['fullInvoiceAbove'], $c['practiceNumber'], $c['practiceNumberHint'], $c['companyNumber'], $c['companyNumberHint'], $c['quietFrom'], $c['quietUntil'], $c['cash'], $c['emergency']);
            }
        }

        throw new RuntimeException("Country {$code} is not set up.");
    }

    public function today(): Carbon
    {
        return Carbon::today($this->timezone);
    }

    /** The standard VAT rate on a day, in hundredths of a percent: 1500 is 15%. */
    public function vatRateOn(string $day): int
    {
        $rate = 0;

        foreach ($this->vatRates as $row) {
            if ($row['from'] <= $day) {
                $rate = $row['basisPoints'];
            }
        }

        return $rate;
    }
}
