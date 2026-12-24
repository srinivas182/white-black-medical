<?php

declare(strict_types=1);

namespace App\Look;

use App\Refusal;
use GdImage;

/** Draws the picture again, so nothing that was hidden in the file comes along: no code, no place where a photo was taken. */
final class LogoMaker
{
    private const int WIDE = 640;

    private const int HIGH = 320;

    private const int MOST_PIXELS = 12_000_000;

    private const int LEAST = 48;

    /** @return string A new PNG */
    public function make(string $file): string
    {
        $info = @getimagesizefromstring($file);

        if ($info === false || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) {
            throw new Refusal('This file is not a picture we can use. Choose a PNG, JPG or WebP file.');
        }

        [$wide, $high] = $info;

        // Looked at before the picture is opened: a small file can hold a giant picture that fills the memory.
        if ($wide * $high > self::MOST_PIXELS) {
            throw new Refusal('This picture is too large. Make it smaller, for example 1000 by 500 points.');
        }

        if ($wide < self::LEAST || $high < self::LEAST) {
            throw new Refusal('This picture is too small and would look blurred. Use at least 48 by 48 points.');
        }

        $old = @imagecreatefromstring($file);

        if ($old === false) {
            throw new Refusal('This picture is broken. Save it again as PNG and try once more.');
        }

        $scale = min(1, self::WIDE / $wide, self::HIGH / $high);
        $new = $this->draw($old, $wide, $high, max(1, (int) round($wide * $scale)), max(1, (int) round($high * $scale)));

        if (! $this->isSeenOnWhite($new)) {
            throw new Refusal('This logo is white, and it stands on a white page. Choose the version for a light background.');
        }

        ob_start();
        imagepng($new, null, 9);

        return (string) ob_get_clean();
    }

    private function draw(GdImage $old, int $wide, int $high, int $newWide, int $newHigh): GdImage
    {
        $new = imagecreatetruecolor(max(1, $newWide), max(1, $newHigh));
        imagealphablending($new, false);
        imagesavealpha($new, true);
        imagecopyresampled($new, $old, 0, 0, 0, 0, $newWide, $newHigh, $wide, $high);

        return $new;
    }

    /** At least one in a hundred points must stand out. */
    private function isSeenOnWhite(GdImage $picture): bool
    {
        $wide = imagesx($picture);
        $high = imagesy($picture);
        $small = $this->draw($picture, $wide, $high, 40, 40);
        $seen = 0;

        for ($i = 0; $i < 1600; $i++) {
            $point = (int) imagecolorat($small, $i % 40, intdiv($i, 40));
            $clear = ($point >> 24) & 127;
            $seen += $clear < 64 && 1.05 / (Colour::luminance($point & 0xFFFFFF) + 0.05) >= 1.5 ? 1 : 0;
        }

        return $seen >= 16;
    }
}
