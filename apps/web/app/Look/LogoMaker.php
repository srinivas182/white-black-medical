<?php

declare(strict_types=1);

namespace App\Look;

use App\Files\SafePicture;
use App\Refusal;

/** A logo for a light page, small enough to load fast. */
final class LogoMaker
{
    private const int WIDE = 640;

    private const int HIGH = 320;

    /** @return string A new PNG */
    public function make(string $file): string
    {
        $logo = SafePicture::open($file)->within(self::WIDE, self::HIGH);

        if (! $this->isSeenOnWhite($logo)) {
            throw new Refusal('This logo is white, and it stands on a white page. Choose the version for a light background.');
        }

        return $logo->png();
    }

    /** At least one in a hundred points must stand out. */
    private function isSeenOnWhite(SafePicture $picture): bool
    {
        $small = $picture->resized(40, 40)->image;
        $seen = 0;

        for ($i = 0; $i < 1600; $i++) {
            $point = (int) imagecolorat($small, $i % 40, intdiv($i, 40));
            $clear = ($point >> 24) & 127;
            $seen += $clear < 64 && 1.05 / (Colour::luminance($point & 0xFFFFFF) + 0.05) >= 1.5 ? 1 : 0;
        }

        return $seen >= 16;
    }
}
