<?php

declare(strict_types=1);

namespace App\Identity;

use App\Country\Country;
use InvalidArgumentException;
use Stringable;

/** A phone number in the international form, for example +27821234567. */
final readonly class Phone implements Stringable
{
    private function __construct(private string $number) {}

    /** Without a country it is the one of this installation. The rules stand in packages/domain/countries.json. */
    public static function from(string $typed, ?string $country = null): self
    {
        $digits = preg_replace('/[\s().-]/', '', trim($typed)) ?? '';
        ['code' => $code, 'length' => $length, 'trunk' => $trunk] = self::rules($country);

        // With the country in front, with the zero, with both, or with neither of them: people type all four.
        if (preg_match("/^(?:(?:\\+|00)?{$code}(?:{$trunk})?|{$trunk})?([1-9][0-9]{".($length - 1).'})$/', $digits, $found) !== 1) {
            throw new InvalidArgumentException('This is not a phone number we can use.');
        }

        return new self("+{$code}{$found[1]}");
    }

    /** What to say when a number does not fit. */
    public static function hint(?string $country = null): string
    {
        $rules = self::rules($country);

        return 'It has '.($rules['length'] + strlen($rules['trunk']))." digits, for example {$rules['example']}.";
    }

    public static function example(): string
    {
        return self::rules(null)['example'];
    }

    /** A spreadsheet cuts the zero in front. */
    public static function withFront(string $digits, ?string $country = null): string
    {
        $rules = self::rules($country);

        return $rules['trunk'] !== '' && preg_match('/^[1-9]\d{'.($rules['length'] - 1).'}$/', $digits) === 1 ? $rules['trunk'].$digits : $digits;
    }

    /** A made-up number, another one each time. */
    public static function madeUp(): self
    {
        $rules = self::rules(null);

        return new self("+{$rules['code']}6".str_pad((string) random_int(0, 10 ** ($rules['length'] - 1) - 1), $rules['length'] - 1, '0', STR_PAD_LEFT));
    }

    /** A made-up number for demo centres, always the same for the same end: 072 555 and four numbers. */
    public static function demo(string $end): string
    {
        $rules = self::rules(null);

        return "+{$rules['code']}7".substr("2555{$end}", 1 - $rules['length']);
    }

    /** @return array{code: string, length: int, trunk: string, example: string} */
    private static function rules(?string $country): array
    {
        return ($country === null ? Country::here() : Country::of($country))->phone;
    }

    /** Finds an account without storing the number in the clear. */
    public function index(): string
    {
        return hash_hmac('sha256', $this->number, config()->string('platform.phone_index_key'));
    }

    /** For the screen: +27 ** *** 4567 */
    public function masked(): string
    {
        $front = '+'.self::rules(null)['code'];

        return (str_starts_with($this->number, $front) ? $front : substr($this->number, 0, 3)).' ** *** '.substr($this->number, -4);
    }

    public function __toString(): string
    {
        return $this->number;
    }
}
