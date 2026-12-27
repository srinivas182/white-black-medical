<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Watch\Eyes;
use App\Watch\WatchRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * For a service outside that calls us when nobody inside can. "/up" only says that the program starts; this says that it works.
 * It tells yes or no, and not what is broken: everybody can open it.
 */
final class PulseController extends Controller
{
    public function __invoke(WatchRules $rules): JsonResponse
    {
        try {
            DB::select('select 1');
            $beats = array_map(Eyes::silent(...), ['beat:timer', 'beat:workers']);
            $works = array_all($beats, fn (?int $silent): bool => $silent !== null && $silent < $rules->silentMinutes);
        } catch (Throwable) {
            $works = false;
        }

        return response()->json(['works' => $works], $works ? 200 : 503)->header('Cache-Control', 'no-store');
    }
}
