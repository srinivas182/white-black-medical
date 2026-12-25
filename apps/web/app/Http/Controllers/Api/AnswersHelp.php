<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\HandlesHelp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Help as JSON, for both apps. */
trait AnswersHelp
{
    use HandlesHelp;

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->helpPage($request));
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json($this->helpPage($request, $this->askHelp($request)->id), 201);
    }

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->helpPage($request, $this->id($request)));
    }

    public function reply(Request $request): JsonResponse
    {
        $this->replyHelp($request, $this->id($request));

        return $this->show($request);
    }

    public function finish(Request $request): JsonResponse
    {
        $this->closeHelp($request, $this->id($request));

        return $this->show($request);
    }

    private function id(Request $request): string
    {
        $id = $request->route('help');

        return is_string($id) ? $id : abort(404);
    }
}
