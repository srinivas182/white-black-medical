<?php

declare(strict_types=1);

namespace App\Identity;

use InvalidArgumentException;
use Stringable;

/** A phone number in the international form, for example +27821234567. */
final readonly class Phone implements Stringable
{
    /** Country code and length without the leading zero. New countries are added here. */
    private const array COUNTRIES = ['ZA' => ['27', 9]];

    private function __construct(private string $number) {}

    public static function from(string $typed, string $country = 'ZA'): self
    {
        $digits = preg_replace('/[\s().-]/', '', trim($typed)) ?? '';
        [$code, $length] = self::COUNTRIES[$country] ?? throw new InvalidArgumentException("Country {$country} is not set up.");

        if (preg_match("/^(?:\\+{$code}|00{$code}|{$code}|0)([1-9][0-9]{".($length - 1).'})$/', $digits, $found) !== 1) {
            throw new InvalidArgumentException('This is not a phone number we can use.');
        }

        return new self("+{$code}{$found[1]}");
    }

    /** Finds an account without storing the number in the clear. */
    public function index(): string
    {
        return hash_hmac('sha256', $this->number, config()->string('platform.phone_index_key'));
    }

    /** For the screen: +27 ** *** 4567 */
    public function masked(): string
    {
        return substr($this->number, 0, 3).' ** *** '.substr($this->number, -4);
    }

    public function __toString(): string
    {
        return $this->number;
    }
}
