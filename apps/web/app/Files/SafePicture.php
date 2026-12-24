<?php

declare(strict_types=1);

namespace App\Files;

use App\Refusal;
use GdImage;

/**
 * Opens a picture that somebody sent, and draws it again. Nothing that was hidden in the file comes along:
 * no code, and not the place and time where a photo was taken.
 */
final readonly class SafePicture
{
    /** A small file can hold a giant picture that fills the memory. */
    private const int MOST_PIXELS = 12_000_000;

    private function __construct(public GdImage $image) {}

    public static function open(string $file, int $least = 48): self
    {
        $info = @getimagesizefromstring($file);

        if ($info === false || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) {
            throw new Refusal('This file is not a picture we can use. Choose a PNG, JPG or WebP file.');
        }

        if ($info[0] * $info[1] > self::MOST_PIXELS) {
            throw new Refusal('This picture is too large. Make it smaller and try again.');
        }

        if ($info[0] < $least || $info[1] < $least) {
            throw new Refusal("This picture is too small and would look blurred. Use at least {$least} by {$least} points.");
        }

        $image = @imagecreatefromstring($file);

        if ($image === false) {
            throw new Refusal('This picture is broken. Save it again and try once more.');
        }

        return new self($info[2] === IMAGETYPE_JPEG ? self::upright($image, $file) : $image);
    }

    /** Never larger than this, and never stretched. */
    public function within(int $wide, int $high): self
    {
        $scale = min(1, $wide / imagesx($this->image), $high / imagesy($this->image));

        return $this->resized((int) round(imagesx($this->image) * $scale), (int) round(imagesy($this->image) * $scale));
    }

    public function resized(int $wide, int $high): self
    {
        $new = imagecreatetruecolor(max(1, $wide), max(1, $high));
        imagealphablending($new, false);
        imagesavealpha($new, true);
        imagecopyresampled($new, $this->image, 0, 0, 0, 0, max(1, $wide), max(1, $high), imagesx($this->image), imagesy($this->image));

        return new self($new);
    }

    public function png(): string
    {
        return $this->written(fn (): bool => imagepng($this->image, null, 9));
    }

    /** On white, because a JPG cannot be clear. */
    public function jpg(): string
    {
        $page = imagecreatetruecolor(imagesx($this->image), imagesy($this->image));
        imagefill($page, 0, 0, (int) imagecolorallocate($page, 255, 255, 255));
        imagecopy($page, $this->image, 0, 0, 0, 0, imagesx($this->image), imagesy($this->image));

        return $this->written(fn (): bool => imagejpeg($page, null, 82));
    }

    /** A phone writes down how it was held. That note is lost when we draw the picture again, so we turn it first. */
    private static function upright(GdImage $image, string $file): GdImage
    {
        $stream = fopen('php://memory', 'r+b');

        if ($stream === false) {
            return $image;
        }

        fwrite($stream, $file);
        rewind($stream);
        $notes = @exif_read_data($stream);
        fclose($stream);
        $turn = match ((int) ($notes['Orientation'] ?? 1)) {
            3 => 180, 6 => -90, 8 => 90, default => 0,
        };
        $turned = $turn === 0 ? $image : imagerotate($image, $turn, 0);

        return $turned === false ? $image : $turned;
    }

    private function written(callable $write): string
    {
        ob_start();
        $write();

        return (string) ob_get_clean();
    }
}
