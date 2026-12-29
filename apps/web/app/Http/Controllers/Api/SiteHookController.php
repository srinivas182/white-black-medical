<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\SecondSite\SiteBook;
use App\SecondSite\SiteGate;
use App\SecondSite\SiteTalk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Called by the other site of this cell. The signature is checked before. */
final class SiteHookController extends Controller
{
    public function hear(Request $request, SiteTalk $talk, SiteGate $gate): JsonResponse
    {
        $number = ['required', 'integer', 'min:0'];
        $said = $request->validate(['site' => ['required', 'string', 'max:30'], 'role' => ['required', 'in:writes,waits,stands'], 'term' => $number, 'version' => ['required', 'string', 'max:60'], 'position' => $number, 'at' => $number, 'behind' => ['present', 'nullable', 'integer', 'min:0'],
            'looks' => ['present', 'array', 'max:20'], 'looks.*.key' => ['required', 'string', 'max:20'], 'looks.*.ok' => ['required', 'boolean:strict'], 'looks.*.hard' => ['required', 'boolean:strict'], 'looks.*.words' => ['present', 'string', 'max:200']]);
        // Two sites with one name could not tell each other apart.
        abort_if($said['site'] === config()->string('platform.site'), 409);
        $gate->hear(['term' => $said['term'], 'role' => $said['role']]);
        $talk->keep($said);

        return response()->json($talk->own());
    }

    /** Only the next step counts, so an old letter that comes again stops nobody. */
    public function stop(Request $request, SiteBook $book, SiteGate $gate): JsonResponse
    {
        $term = (int) $request->validate(['term' => ['required', 'integer', 'min:1']])['term'];
        abort_if($book->follows() || $term !== ($book->term()->term ?? 0) + 1, 409);

        return response()->json(['position' => $gate->stop()]);
    }
}
