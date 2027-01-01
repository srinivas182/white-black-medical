<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Website\Website;
use Illuminate\Http\Request;
use Illuminate\Http\Response as FileResponse;
use Inertia\Inertia;
use Inertia\Response;

/** The public website. Everybody can read it. Until we go live each page tells search engines to stay away. */
final class PublicSiteController extends Controller
{
    public function show(Request $request, Website $site): Response
    {
        return Inertia::render('Website', ['content' => $site->live(), ...$site->shop(), 'inside' => $request->user() !== null]);
    }

    public function picture(string $picture, Website $site): FileResponse
    {
        return response($site->picture($picture), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=31536000, immutable', 'X-Content-Type-Options' => 'nosniff']);
    }
}
