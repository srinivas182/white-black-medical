<?php

declare(strict_types=1);

namespace App\Imaging;

use App\Refusal;
use GdImage;

/**
 * Reads what a file of a machine says about itself, and draws a picture to look at. It is not for finding an illness:
 * the grey is made simple, and a screen of an office is no screen of a radiologist.
 *
 * Every length in the file is a claim of somebody else. Nothing is read outside of the file.
 */
final readonly class DicomFile
{
    /** Longest side of the picture to look at. */
    private const int SIDE = 1400;

    private const int MOST_PIXELS = 40_000_000;

    /** Kinds of values with a long length in files that name the kind. */
    private const array LONG = ['OB', 'OD', 'OF', 'OL', 'OV', 'OW', 'SQ', 'SV', 'UC', 'UN', 'UR', 'UT', 'UV'];

    private const string IMPLICIT = '1.2.840.10008.1.2';

    private const string EXPLICIT = '1.2.840.10008.1.2.1';

    private const string BIG = '1.2.840.10008.1.2.2';

    private const string PACKED = '1.2.840.10008.1.2.1.99';

    /** @param  array<string, string>  $values  By group and element, for example 00100010 */
    private function __construct(private string $bytes, private array $values, private string $syntax, private ?int $pixels, private int $pixelBytes) {}

    public static function isOne(string $bytes): bool
    {
        return strlen($bytes) > 200 && substr($bytes, 128, 4) === 'DICM';
    }

    public static function open(string $bytes): self
    {
        self::isOne($bytes) || throw new Refusal('This is not a file of an imaging machine.');
        [$meta, $at] = self::read($bytes, 132, true, true);
        $syntax = rtrim($meta['00020010'] ?? '', "\0 ");
        in_array($syntax, ['', self::BIG, self::PACKED], true) && throw new Refusal('This kind of file cannot be read here. Save it at the machine as "Explicit VR Little Endian", or as a JPG.');
        [$values, , $pixels, $length] = self::read($bytes, $at, $syntax !== self::IMPLICIT, false);

        return new self($bytes, $values, $syntax, $pixels, $length);
    }

    /**
     * @return array{name: string, birth: ?string, number: string, day: ?string, machine: string, side: string, dose: array<string, float>}
     */
    public function says(): array
    {
        $dose = [];
        // The standard gives this area dose in dGy·cm². We keep mGy·cm².
        ($dap = $this->number('0018115E')) !== null && $dap > 0 && $dose['dap'] = round($dap * 100, 3);
        ($ctdi = $this->double('00189345')) !== null && $ctdi > 0 && $dose['ctdi'] = round($ctdi, 3);
        ($agd = $this->number('00400316')) !== null && $agd > 0 && $dose['agd'] = round($agd * 100, 3);

        return [
            'name' => mb_substr(trim(str_replace('^', ' ', $this->text('00100010'))), 0, 120), 'birth' => $this->day('00100030'), 'number' => mb_substr($this->text('00100020'), 0, 64), 'day' => $this->day('00080020'),
            'machine' => mb_substr($this->text('00080060'), 0, 16), 'side' => match ($this->text('00200062') ?: $this->text('00200060')) {
                'L' => 'left', 'R' => 'right', default => ''
            }, 'dose' => $dose,
        ];
    }

    /** A JPG to look at. Null: this file is packed in a way that we do not open. */
    public function picture(): ?string
    {
        $wide = $this->short('00280011');
        $high = $this->short('00280010');
        $bits = $this->short('00280100');
        $colour = $this->text('00280004');

        if (! in_array($this->syntax, [self::IMPLICIT, self::EXPLICIT], true) || $this->pixels === null || ! in_array($bits, [8, 16], true) || ($this->short('00280002') ?? 1) !== 1 || ! in_array($colour, ['MONOCHROME1', 'MONOCHROME2'], true)) {
            return null;
        }

        if ($wide === null || $high === null || $wide < 1 || $high < 1 || $wide * $high > self::MOST_PIXELS || $wide * $high * intdiv($bits, 8) > $this->pixelBytes) {
            return null;
        }

        $scale = max(1.0, max($wide, $high) / self::SIDE);
        [$w, $h] = [max(1, (int) floor($wide / $scale)), max(1, (int) floor($high / $scale))];
        $signed = $this->short('00280103') === 1;
        $slope = $this->number('00281053') ?? 1.0;
        $shift = $this->number('00281052') ?? 0.0;
        $rows = [];
        [$low, $top] = [INF, -INF];

        for ($y = 0; $y < $h; $y++) {
            $line = substr($this->bytes, $this->pixels + (int) floor($y * $scale) * $wide * intdiv($bits, 8), $wide * intdiv($bits, 8));
            $all = array_values((array) unpack($bits === 8 ? 'C*' : 'v*', $line));
            $row = [];

            for ($x = 0; $x < $w; $x++) {
                $v = $all[(int) floor($x * $scale)];
                $v = $signed && $v >= 1 << ($bits - 1) ? $v - (1 << $bits) : $v;
                $row[] = $real = $v * $slope + $shift;
                [$low, $top] = [min($low, $real), max($top, $real)];
            }

            $rows[] = $row;
        }

        $width = $this->number('00281051');
        $centre = $this->number('00281050');

        if ($width !== null && $centre !== null && $width >= 1) {
            [$low, $top] = [$centre - $width / 2, $centre + $width / 2];
        }

        return $this->draw($rows, $w, $h, $low, max($top, $low + 1), $colour === 'MONOCHROME1');
    }

    /** @param  list<list<float|int>>  $rows */
    private function draw(array $rows, int $w, int $h, float $low, float $top, bool $turned): string
    {
        $image = imagecreatetruecolor(max(1, $w), max(1, $h));
        $image instanceof GdImage || throw new Refusal('The picture could not be drawn.');

        foreach ($rows as $y => $row) {
            foreach ($row as $x => $v) {
                $grey = max(0, min(255, (int) round(255 * ($v - $low) / ($top - $low))));
                $grey = $turned ? 255 - $grey : $grey;
                imagesetpixel($image, $x, $y, ($grey << 16) | ($grey << 8) | $grey);
            }
        }

        ob_start();
        imagejpeg($image, null, 85);

        return (string) ob_get_clean();
    }

    /**
     * @param  bool  $named  Does the file name the kind of each value?
     * @return array{array<string, string>, int, ?int, int}
     */
    private static function read(string $bytes, int $at, bool $named, bool $head): array
    {
        $values = [];
        $end = strlen($bytes);

        // A file of a machine has some hundred values. More than this is somebody who plays with us.
        for ($n = 0; $n < 20_000 && $at + 8 <= $end; $n++) {
            /** @var array{g: int, e: int} $tag */
            $tag = unpack('vg/ve', $bytes, $at);

            if ($head && $tag['g'] !== 2) {
                break;
            }

            $name = sprintf('%04X%04X', $tag['g'], $tag['e']);
            $vr = $named ? substr($bytes, $at + 4, 2) : '';
            $long = $named && in_array($vr, self::LONG, true);

            if ($long && $at + 12 > $end) {
                break;
            }

            $length = ! $named ? self::int($bytes, $at + 4, 'V') : ($long ? self::int($bytes, $at + 8, 'V') : self::int($bytes, $at + 6, 'v'));
            $at += $long ? 12 : 8;

            if ($name === '7FE00010') {
                return [$values, $at, $length === 0xFFFFFFFF || $at + $length > $end ? null : $at, $length];
            }

            if ($length === 0xFFFFFFFF) {
                $at = self::skip($bytes, $at, $named);

                continue;
            }

            if ($at + $length > $end) {
                break;
            }

            // Only short values: names, days and numbers.
            $length <= 1024 && $vr !== 'SQ' && $values[$name] = substr($bytes, $at, $length);
            $at += $length;
        }

        return [$values, $at, null, 0];
    }

    /** A list without a length ends with a mark. Lists lie inside lists. */
    private static function skip(string $bytes, int $at, bool $named): int
    {
        $deep = 1;
        $end = strlen($bytes);

        while ($deep > 0 && $at + 8 <= $end) {
            $tag = sprintf('%04X%04X', self::int($bytes, $at, 'v'), self::int($bytes, $at + 2, 'v'));

            if ($tag === 'FFFEE0DD' || $tag === 'FFFEE00D') {
                $deep -= $tag === 'FFFEE0DD' ? 1 : 0;
                $at += 8;

                continue;
            }

            if ($tag === 'FFFEE000') {
                // Inside of a part we go on value by value, because it can hold a list without a length.
                $at += 8;

                continue;
            }

            $long = $named && in_array(substr($bytes, $at + 4, 2), self::LONG, true);

            if ($long && $at + 12 > $end) {
                return $end;
            }

            $length = ! $named ? self::int($bytes, $at + 4, 'V') : ($long ? self::int($bytes, $at + 8, 'V') : self::int($bytes, $at + 6, 'v'));
            $at += $long ? 12 : 8;
            $length === 0xFFFFFFFF ? $deep++ : $at += $length;
        }

        return min($at, $end);
    }

    private static function int(string $bytes, int $at, string $how): int
    {
        $read = unpack($how, $bytes, $at);

        return is_array($read) ? (int) $read[1] : 0;
    }

    private function text(string $tag): string
    {
        $raw = trim($this->values[$tag] ?? '', "\0 ");

        // Old files are Latin letters without saying so.
        return mb_check_encoding($raw, 'UTF-8') ? $raw : mb_convert_encoding($raw, 'UTF-8', 'ISO-8859-1');
    }

    private function day(string $tag): ?string
    {
        return preg_match('/^(\d{4})(\d{2})(\d{2})$/', $this->text($tag), $d) === 1 && checkdate((int) $d[2], (int) $d[3], (int) $d[1]) ? "{$d[1]}-{$d[2]}-{$d[3]}" : null;
    }

    /** The first number of a text such as "40\400". */
    private function number(string $tag): ?float
    {
        $one = trim(explode('\\', $this->text($tag))[0]);

        return is_numeric($one) && is_finite((float) $one) ? (float) $one : null;
    }

    private function short(string $tag): ?int
    {
        return strlen($this->values[$tag] ?? '') >= 2 ? self::int($this->values[$tag], 0, 'v') : null;
    }

    private function double(string $tag): ?float
    {
        $read = strlen($this->values[$tag] ?? '') === 8 ? unpack('e', $this->values[$tag]) : false;

        return is_array($read) && is_finite($read[1]) ? $read[1] : null;
    }
}
