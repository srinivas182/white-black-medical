<?php

declare(strict_types=1);

namespace App\Delivery;

/**
 * What stands in a barcode. The square codes and long bars on medical boxes follow GS1: a number says what comes next.
 * 01 product, 10 batch, 17 good until, 21 serial number. Everything else is taken as it was typed.
 */
final readonly class Barcode
{
    private const array FIXED = ['00' => 18, '01' => 14, '02' => 14, '11' => 6, '12' => 6, '13' => 6, '15' => 6, '16' => 6, '17' => 6, '20' => 2];

    /** Free length, until the sign between two parts. */
    private const array FREE = ['10', '21', '22', '30', '37', '240', '241', '250', '400'];

    private function __construct(public ?string $product, public ?string $batch, public ?string $serial, public ?string $endsOn, public string $plain) {}

    public static function read(string $code): self
    {
        $code = trim($code);
        // A scanner may say first which kind of code it was: ]d2 or ]C1.
        $text = (string) preg_replace('/^\][A-Za-z]\d/', '', $code);
        $parts = str_starts_with($text, '(') ? self::printed($text) : self::raw($text);

        if ($parts === null) {
            return new self(null, null, null, null, $text);
        }

        return new self($parts['01'] ?? null, $parts['10'] ?? null, $parts['21'] ?? null, isset($parts['17']) ? self::day($parts['17']) : null, $text);
    }

    public function batchOrTyped(): string
    {
        return $this->batch ?? ($this->product === null ? $this->plain : '');
    }

    public function serialOrTyped(): string
    {
        return $this->serial ?? ($this->product === null ? $this->plain : '');
    }

    /** @return ?array<int|string, string> As people read it under the bars: (01)...(17)...(10)... */
    private static function printed(string $text): ?array
    {
        return preg_match_all('/\((\d{2,3})\)([^(]+)/', $text, $found) > 0 ? array_map(trim(...), array_combine($found[1], $found[2])) : null;
    }

    /** @return ?array<int|string, string> */
    private static function raw(string $text): ?array
    {
        // Only when it begins with a product number that adds up. A batch such as 01223 is no product.
        if (preg_match('/^\x1d?01(\d{14})/', $text, $first) !== 1 || ! self::addsUp($first[1])) {
            return null;
        }

        $parts = [];
        $rest = ltrim($text, "\x1d");

        while ($rest !== '') {
            $two = substr($rest, 0, 2);

            if (isset(self::FIXED[$two])) {
                $parts[$two] = substr($rest, 2, self::FIXED[$two]);
                $rest = ltrim(substr($rest, 2 + self::FIXED[$two]), "\x1d");

                continue;
            }

            $free = array_find(self::FREE, fn (string $f): bool => str_starts_with($rest, $f));

            if ($free === null) {
                break;
            }

            [$value, $rest] = [...explode("\x1d", substr($rest, strlen($free)), 2), ''];
            $parts[$free] = $value;
        }

        return $parts;
    }

    private static function addsUp(string $digits): bool
    {
        $sum = 0;

        foreach (str_split($digits) as $i => $d) {
            $sum += (int) $d * ($i % 2 === 0 ? 3 : 1);
        }

        return $sum % 10 === 0;
    }

    /** 270300: the last day of March 2027. */
    private static function day(string $six): ?string
    {
        if (preg_match('/^(\d\d)(\d\d)(\d\d)$/', $six, $d) !== 1 || ! checkdate((int) $d[2], max(1, (int) $d[3]), 2000 + (int) $d[1])) {
            return null;
        }

        return $d[3] === '00' ? date('Y-m-t', (int) strtotime("20{$d[1]}-{$d[2]}-01")) : "20{$d[1]}-{$d[2]}-{$d[3]}";
    }
}
