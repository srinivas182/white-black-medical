<?php

declare(strict_types=1);

namespace App\Look;

/** The same sum as contrast() in packages/design, for the check when a centre saves its colour. */
final class Colour
{
    /** WCAG AA for normal text. */
    public const float READABLE = 4.5;

    public static function isReadable(string $hex): bool
    {
        return self::onWhite($hex) >= self::READABLE;
    }

    /** Contrast between this colour and white, from 1 to 21. White words on a button have the same contrast. */
    public static function onWhite(string $hex): float
    {
        return 1.05 / (self::luminance((int) hexdec(substr($hex, 1))) + 0.05);
    }

    public static function luminance(int $rgb): float
    {
        return 0.2126 * self::channel(($rgb >> 16) & 255) + 0.7152 * self::channel(($rgb >> 8) & 255) + 0.0722 * self::channel($rgb & 255);
    }

    private static function channel(int $value): float
    {
        $v = $value / 255;

        return $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
    }
}
