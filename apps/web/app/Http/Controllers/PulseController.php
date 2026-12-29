<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\SecondSite\SiteBook;
use App\SecondSite\SiteGate;
use App\SecondSite\SiteTalk;
use App\Watch\Eyes;
use App\Watch\WatchRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * For a service outside that calls us when nobody inside can. "/up" only says that the program starts; this says that it works.
 * It tells yes or no, and not what is broken: everybody can open it.
 */
final class PulseController extends Controller
{
    public function __invoke(WatchRules $rules, SiteBook $book, SiteGate $gate): JsonResponse
    {
        try {
            // The second site is well when it could take over.
            if (SiteTalk::paired() && $book->follows()) {
                /** @var array{looks: list<array{ok: bool, hard: bool}>} $ready */
                $ready = Cache::get('site:ready', ['looks' => []]);
                $works = $ready['looks'] !== [] && array_all($ready['looks'], fn (array $l): bool => $l['ok'] || ! $l['hard']);

                return $this->say($works);
            }

            if (! $gate->open()) {
                return $this->say(false);
            }

            DB::select('select 1');
            $beats = array_map(Eyes::silent(...), ['beat:timer', 'beat:workers']);
            $works = array_all($beats, fn (?int $silent): bool => $silent !== null && $silent < $rules->silentMinutes);
        } catch (Throwable) {
            $works = false;
        }

        return $this->say($works);
    }

    private function say(bool $works): JsonResponse
    {
        return response()->json(['works' => $works], $works ? 200 : 503)->header('Cache-Control', 'no-store');
    }
}
