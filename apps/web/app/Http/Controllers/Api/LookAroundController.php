<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Apps\LookAround;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Only on the system that is made for looking around. On every other one this address does not exist. */
final class LookAroundController extends Controller
{
    public function __invoke(Request $request, LookAround $look): JsonResponse
    {
        abort_unless(LookAround::isOpen(), 404);
        $app = $request->validate(['app' => ['required', Rule::in(['patient', 'care', 'delivery'])]])['app'];

        return response()->json(['token' => $look->token($app)]);
    }
}
