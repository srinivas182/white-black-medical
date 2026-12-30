<?php

declare(strict_types=1);

namespace App\Country;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Rules that differ per country, read from packages/domain/countries.json. Nothing of this is fixed in the code.
 * One installation serves one country: here(). A country is added in the file, so all tests run over it before anybody uses it.
 */
final readonly class Country
{
    /**
     * @param  bool  $test  Made up. Never on the live system.
     * @param  list<string>  $languages  Besides English, which everybody can choose.
     * @param  array{decimals: int, thousands: string, point: string}  $format  How money is written.
     * @param  non-empty-list<int>  $weekend  1 is Monday.
     * @param  array{sundayMovesOn: bool, days: list<array{title: string, on?: string, easter?: int}>}  $holidays
     * @param  array{code: string, length: int, trunk: string, example: string}  $phone  The length is without the number in front.
     * @param  ?array{kind: string, title: string, hint: string, pattern: string, digits: bool}  $id  The paper that most people have. Null: only passports.
     * @param  array{council: array{name: string, link: ?string, example: string, pattern: string}, medicines: string, privacy: string, companies: string}  $offices
     * @param  list<array{from: string, basisPoints: int}>  $vatRates
     * @param  int  $fullInvoiceAbove  In cents. Above it a bill with VAT needs the address of the buyer.
     * @param  list<int>  $cash  Notes and coins in cents, the biggest first.
     * @param  list<array{title: string, number: string}>  $emergency  Phone numbers for an emergency.
     * @param  list<string>  $medicalAids  Suggestions only. People can type another name.
     * @param  'all'|list<string>  $written  Functions with rules of their own, for which somebody has written the rules of this country.
     */
    private function __construct(
        public string $code,
        public string $title,
        public bool $test,
        public array $languages,
        public string $sign,
        public string $currency,
        public array $format,
        public string $timezone,
        private array $weekend,
        private array $holidays,
        public array $phone,
        public ?array $id,
        public array $offices,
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
        private string|array $written,
    ) {}

    public static function of(string $code): self
    {
        return self::all()[$code] ?? throw new RuntimeException("Country {$code} is not set up.");
    }

    /** The country of this installation. */
    public static function here(): self
    {
        return self::of(config()->string('platform.country'));
    }

    public static function zone(): string
    {
        return self::here()->timezone;
    }

    /** @return array<string, self> */
    public static function all(): array
    {
        /** @var ?array<string, self> $all */
        static $all = null;

        return $all ??= array_column(array_map(fn (array $c): self => new self($c['code'], $c['title'], $c['test'], $c['languages'], $c['sign'], $c['currency'], $c['format'], $c['timezone'], $c['weekend'], $c['holidays'], $c['phone'], $c['idNumber'], $c['offices'], $c['vatNumber'], $c['vatNumberHint'], $c['vatRates'], $c['medicalAids'], $c['fullInvoiceAbove'], $c['practiceNumber'], $c['practiceNumberHint'], $c['companyNumber'], $c['companyNumberHint'], $c['quietFrom'], $c['quietUntil'], $c['cash'], $c['emergency'], $c['written']),
            json_decode((string) file_get_contents(base_path('../../packages/domain/countries.json')), true, flags: JSON_THROW_ON_ERROR)), null, 'code');
    }

    public function today(): Carbon
    {
        return Carbon::today($this->timezone);
    }

    /** The smallest amount that people can pay, in cents: 1, or 100 where nobody uses cents. */
    public function step(): int
    {
        return 10 ** (2 - $this->format['decimals']);
    }

    /** Has somebody written the rules of this country for a function that needs them? */
    public function hasRulesFor(string $function): bool
    {
        return $this->written === 'all' || in_array($function, $this->written, true);
    }

    /** The name of a public holiday, or null. */
    public function holiday(CarbonInterface|string $day): ?string
    {
        $day = is_string($day) ? Carbon::parse($day) : $day;
        $title = $this->named($day);

        // The day after a Sunday holiday is free too, where the law says so.
        return $title ?? ($this->holidays['sundayMovesOn'] && $day->dayOfWeekIso === 1 && ($before = $this->named($day->copy()->subDay())) !== null ? "{$before}, the day after" : null);
    }

    public function isWorkday(CarbonInterface $day): bool
    {
        return ! in_array($day->dayOfWeekIso, $this->weekend, true) && $this->holiday($day) === null;
    }

    /**
     * Some working days later, at the same time of day.
     *
     * @template T of Carbon
     *
     * @param  T  $from
     * @return T
     */
    public function addWorkdays(Carbon $from, int $days): Carbon
    {
        $at = $from->copy();

        while ($days > 0) {
            $at->addDay();
            $days -= $this->isWorkday($at) ? 1 : 0;
        }

        return $at;
    }

    /** @return list<array{title: string, on?: string, easter?: int}> */
    public function holidays(): array
    {
        return $this->holidays['days'];
    }

    public function movesOn(): bool
    {
        return $this->holidays['sundayMovesOn'];
    }

    /** Working days in words: Monday to Friday, or Sunday to Thursday. */
    public function week(): string
    {
        $names = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        $first = max($this->weekend) % 7 + 1;

        return "{$names[$first]} to {$names[(min($this->weekend) + 5) % 7 + 1]}";
    }

    /** @return list<array{from: string, basisPoints: int}> */
    public function rates(): array
    {
        // With what two people of HQ have written down since. Their change of a day wins over the one in the file.
        $rates = [...array_column($this->vatRates, null, 'from'), ...array_column(app(TaxRates::class)->of($this->code), null, 'from')];
        ksort($rates);

        return array_values($rates);
    }

    /** An amount in the way of this country, also when it is not the one of this installation. */
    public function money(int $cents, ?string $sign = null): string
    {
        return ($sign ?? $this->sign).number_format(intdiv($cents, 100), 0, '', $this->format['thousands']).($cents % 100 === 0 ? '' : $this->format['point'].sprintf('%02d', $cents % 100));
    }

    /** The standard VAT rate on a day, in hundredths of a percent: 1500 is 15%. */
    public function vatRateOn(string $day): int
    {
        $rate = 0;

        foreach ($this->rates() as $row) {
            if ($row['from'] <= $day) {
                $rate = $row['basisPoints'];
            }
        }

        return $rate;
    }

    private function named(CarbonInterface $day): ?string
    {
        foreach ($this->holidays['days'] as $h) {
            if (($h['on'] ?? null) === $day->format('m-d') || ($h['on'] ?? null) === $day->format('Y-m-d') || (isset($h['easter']) && self::easter($day->year)->addDays($h['easter'])->toDateString() === $day->toDateString())) {
                return $h['title'];
            }
        }

        // Days that are not each year, typed in at HQ by two people.
        return app(FreeDays::class)->on($this->code, $day->format('Y-m-d'));
    }

    /** Easter Sunday of the western churches, after Gauss in the form of Meeus. */
    private static function easter(int $year): Carbon
    {
        [$a, $b, $c] = [$year % 19, intdiv($year, 100), $year % 100];
        $h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
        $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $n = $h + $l - 7 * $m + 114;

        return Carbon::createStrict($year, intdiv($n, 31), $n % 31 + 1, 0, 0, 0);
    }
}
