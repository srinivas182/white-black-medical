<?php

declare(strict_types=1);

namespace App\Scripts;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;

/** The code on a prescription. Ten letters and numbers that nobody mixes up, 800 million million of them. */
final class ScriptCode
{
    private const string LETTERS = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    private const int LENGTH = 10;

    public function fresh(): string
    {
        return implode('', array_map(fn (): string => self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)], range(1, self::LENGTH)));
    }

    public function keep(Prescription $script): void
    {
        DB::table('script_codes')->insert(['fingerprint' => self::fingerprint($script->code), 'for_centre_id' => $script->centre_id, 'prescription_id' => $script->id, 'ends_at' => $script->created_at->copy()->addYear()]);
    }

    /** @return ?array{centre: string, script: string} */
    public static function find(string $typed): ?array
    {
        $found = DB::table('script_codes')->where('fingerprint', self::fingerprint($typed))->where('ends_at', '>', now())->first();

        return $found === null ? null : ['centre' => (string) $found->for_centre_id, 'script' => (string) $found->prescription_id];
    }

    public static function plain(string $typed): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', strtoupper($typed));
    }

    public static function fingerprint(string $code): string
    {
        return hash_hmac('sha256', 'script:'.self::plain($code), config()->string('app.key'));
    }

    public static function picture(string $code): string
    {
        return self::draw(route('rx.scan', $code));
    }

    /** The same picture for any words. */
    public static function draw(string $words): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle(260, 1), new SvgImageBackEnd)))->writeString($words);
    }
}
