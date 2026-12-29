<?php

declare(strict_types=1);

namespace App\Scans;

use App\Delivery\Barcode;

/**
 * What kind of code is this? A band has ten figures. An own label has a letter and ten figures, and the last two prove the others.
 * A box has the number of its maker. Whatever begins with 0 after that belongs to the test sheet, and to nobody.
 */
final readonly class Codes
{
    public const string THING = 'T';

    public const string CUPBOARD = 'K';

    /** @param  'band'|'label'|'cupboard'|'box'|'test'|'other'  $kind */
    private function __construct(public string $kind, public string $code, public ?string $batch = null, public ?string $endsOn = null) {}

    public static function read(string $raw): self
    {
        // A scanner may say first which kind of code it was, and the sign between two parts has to stay.
        $text = (string) preg_replace('/^\][A-Za-z]\d/', '', trim($raw));
        $plain = strtoupper((string) preg_replace('/[\s-]/', '', $text));

        if (preg_match('/^\d{10}$/', $plain) === 1) {
            return new self($plain[0] === '0' ? 'test' : 'band', $plain);
        }

        if (preg_match('/^[TK]\d{10}$/', $plain) === 1) {
            return match (true) {
                ! self::proves($plain) => new self('other', $plain), $plain[1] === '0' => new self('test', $plain), default => new self($plain[0] === self::THING ? 'label' : 'cupboard', $plain),
            };
        }

        $box = Barcode::read($text);

        if ($box->product !== null) {
            return self::addsUp($box->product) ? new self(self::isTestBox($box->product) ? 'test' : 'box', $box->product, $box->batch, $box->endsOn) : new self('other', $plain);
        }

        // Only bars with a number, without batch and end.
        if (preg_match('/^(\d{8}|\d{12,14})$/', $plain) === 1 && self::addsUp($plain)) {
            $product = str_pad($plain, 14, '0', STR_PAD_LEFT);

            return new self(self::isTestBox($product) ? 'test' : 'box', $product);
        }

        return new self('other', mb_substr($plain, 0, 40));
    }

    /** Eight figures by chance, the first never 0, and two that prove them. */
    public static function fresh(string $letter): string
    {
        return self::with($letter, (string) random_int(10_000_000, 99_999_999));
    }

    public static function with(string $letter, string $eight): string
    {
        return $letter.$eight.str_pad((string) (98 - (int) "{$eight}00" % 97), 2, '0', STR_PAD_LEFT);
    }

    /** One wrong figure, or two that changed places, never fit. */
    private static function proves(string $code): bool
    {
        return self::with($code[0], substr($code, 1, 8)) === $code;
    }

    /** Numbers that begin with 02 are for use inside a house. No maker has them. */
    private static function isTestBox(string $product): bool
    {
        return str_starts_with($product, '0299999');
    }

    /** The last figure of a product number proves the others. */
    public static function addsUp(string $digits): bool
    {
        $sum = 0;

        foreach (str_split(strrev($digits)) as $i => $d) {
            $sum += (int) $d * ($i % 2 === 1 ? 3 : 1);
        }

        return $sum % 10 === 0;
    }
}
