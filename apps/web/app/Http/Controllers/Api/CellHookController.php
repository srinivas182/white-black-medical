<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\CellSetup\CellPlans;
use App\CountryCell\CountryPack;
use App\Http\Controllers\Controller;
use App\Http\Middleware\KnowTheCell;
use App\Watch\Cell;
use App\Watch\CellTalk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Called by the other cells. The signature is checked before. */
final class CellHookController extends Controller
{
    public function beat(Request $request, CellTalk $talk): JsonResponse
    {
        $number = ['required', 'integer', 'min:0', 'max:10000000'];
        /** @var array{version: string, test: bool, country?: string, place?: string, ok: bool, alarms: int, used: int, room: int, backup?: ?int, weeks?: ?int, setup?: ?bool, kit?: string, places?: bool, open?: bool, only?: ?string, print: string, at: int} $said */
        $said = $request->validate(['version' => ['required', 'string', 'max:60'], 'test' => ['required', 'boolean:strict'], // A cell with the program before this one does not say all of them.
            'country' => ['sometimes', 'string', 'size:2'], 'place' => ['sometimes', 'nullable', 'string', 'max:120'], 'kit' => ['sometimes', 'string', 'regex:/^[0-9a-f]{12}$/'], 'places' => ['sometimes', 'boolean:strict'], 'open' => ['sometimes', 'boolean:strict'], 'ok' => ['required', 'boolean:strict'], 'alarms' => $number, 'used' => $number, 'room' => $number, 'backup' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:99999999999'], 'weeks' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:10000000'], 'setup' => ['sometimes', 'nullable', 'boolean:strict'], 'only' => ['sometimes', 'nullable', 'string', 'max:80'], 'print' => ['required', 'string', 'size:12'], 'at' => ['required', 'integer', 'min:1']]);
        abort_if(abs($said['at'] - now()->getTimestamp()) > CellTalk::CLOCKS, 403);
        $talk->hear(KnowTheCell::from($request), $said);

        return response()->json(['heard' => true]);
    }

    /** Yes or no, nothing else. The other cell asks for somebody who has just proven this number there. */
    public function works(Request $request, CellTalk $talk): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/']]);

        return response()->json(['works' => $talk->isNear(KnowTheCell::from($request)) && $talk->works($data['phone'])]);
    }

    /** What two people have checked about a country: rules, words and days. No name, no patient, no centre. */
    public function country(Request $request, CountryPack $pack): JsonResponse
    {
        $data = $request->validate(['country' => ['required', 'string', 'regex:/^[A-Z]{2}$/']]);

        return response()->json(['pack' => $pack->collect($data['country'])]);
    }

    /** Nobody learns if a code is wrong, old or used by another server. */
    public function plan(Request $request, CellPlans $plans): JsonResponse
    {
        $said = $request->validate(['code' => ['required', 'string', 'regex:/^[0-9a-f]{40}$/'], 'mark' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/']]);
        $plan = $plans->take($said['code'], $said['mark']);

        return $plan === null ? response()->json(['message' => 'This code does not work here.'], 404) : response()->json(['plan' => $plan])->header('Cache-Control', 'no-store');
    }
}
