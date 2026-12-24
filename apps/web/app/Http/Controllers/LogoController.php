<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Look\CentreLook;
use Illuminate\Http\Response;

/** The logo of a centre, for the payment page, the television and the apps. */
final class LogoController extends Controller
{
    public function __invoke(string $centre, string $mark): Response
    {
        $look = CentreLook::query()->where('logo_mark', $mark)->findOrFail($centre, ['for_centre_id', 'logo']);

        return response((string) base64_decode((string) $look->logo, true), 200, [
            'Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=31536000, immutable',
            'Cross-Origin-Resource-Policy' => 'cross-origin',
        ]);
    }
}
