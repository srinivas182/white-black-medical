<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Exchange\ExchangeDoor;
use App\Exchange\ExchangeRules;
use App\Exchange\FhirShapes;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The door for other computer systems, in the standard FHIR R4. Only reading. No session and no person: a key of its own. */
final class FhirController extends Controller
{
    private const string KIND = 'application/fhir+json; fhirVersion=4.0';

    /** The same for every centre, also for one that does not exist. */
    public function abilities(Request $request, FhirShapes $shapes): JsonResponse
    {
        return $this->say(200, $shapes->abilities($this->address($request), '2026-12-27'));
    }

    public function smart(Request $request, ExchangeRules $rules): JsonResponse
    {
        return response()->json([
            'token_endpoint' => $this->address($request).'/token', 'token_endpoint_auth_methods_supported' => ['client_secret_basic', 'client_secret_post'], 'grant_types_supported' => ['client_credentials'],
            'scopes_supported' => array_map(fn (string $t): string => "system/{$t}.rs", array_keys($rules::TYPES)), 'capabilities' => ['client-confidential-symmetric', 'permission-v2'],
        ]);
    }

    public function token(Request $request, ExchangeDoor $door): JsonResponse
    {
        $text = fn (string $key): string => is_string($request->post($key)) ? $request->post($key) : '';

        if ($text('grant_type') !== 'client_credentials') {
            return response()->json(['error' => 'unsupported_grant_type'], 400);
        }

        $said = $door->token($this->centreId($request), $request->getUser() ?? $text('client_id'), $request->getPassword() ?? $text('client_secret'), $text('scope'));

        return response()->json($said['body'], $said['status'], ['Cache-Control' => 'no-store', ...($said['status'] === 401 ? ['WWW-Authenticate' => 'Basic'] : [])]);
    }

    public function read(Request $request, ExchangeDoor $door): JsonResponse
    {
        $id = $request->route('id');
        $said = $door->read($this->centreId($request), (string) $request->bearerToken(), $this->named($request, 'type'), is_string($id) ? $id : null, $request->query(), $this->address($request));

        return $this->say($said['status'], $said['body']);
    }

    /** @param  array<string, mixed>  $body */
    private function say(int $status, array $body): JsonResponse
    {
        return response()->json($body, $status, ['Content-Type' => self::KIND, 'Cache-Control' => 'no-store', ...($status === 401 ? ['WWW-Authenticate' => 'Bearer'] : [])], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    private function address(Request $request): string
    {
        return url("/api/fhir/r4/{$this->centreId($request)}");
    }

    private function centreId(Request $request): string
    {
        return $this->named($request, 'place');
    }
}
