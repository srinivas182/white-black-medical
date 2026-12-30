<?php

declare(strict_types=1);

namespace App\CellSetup;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/** On the new server: fetches from the first cell what this one shall be. */
final readonly class PlanFetch
{
    /** @return array{cell: string, country: string, place: string, title: string, address: string, phone: string, person: string, other: string, secret: string, test: bool} */
    public function ask(string $from, string $code, SetupFile $file): array
    {
        // The plan has a secret in it, so it never comes over an open line. On a computer for trying out there is no certificate.
        $https = app()->isProduction() ? 'https' : 'https?';
        preg_match("~^{$https}://[a-z0-9.-]+(:\\d{2,5})?$~", $from = rtrim($from, '/')) === 1 || throw new RuntimeException('Say the address of the first cell, with https.');
        preg_match('/^[0-9a-f]{40}$/', $code) === 1 || throw new RuntimeException('Set CELL_CODE for this command. The page "The next cells" shows it once.');
        // Only this server can fetch it a second time.
        $file->fill(['CELL_SETUP_MARK' => bin2hex(random_bytes(32))]);

        try {
            $answer = Http::timeout(20)->withoutRedirecting()->acceptJson()->post("{$from}/api/cells/plan", ['code' => $code, 'mark' => $file->get('CELL_SETUP_MARK')]);
        } catch (ConnectionException) {
            throw new RuntimeException('The first cell does not answer. Look at the address and the line, then start again.');
        }

        $answer->successful() || $answer->status() === 404 || throw new RuntimeException($answer->status() === 429 ? 'Too many tries. Wait a minute, then start again.' : "The first cell has a problem itself (answer {$answer->status()}). The code still works. Look there first, then start again.");
        $plan = $answer->json('plan');
        is_array($plan) || throw new RuntimeException('The first cell does not know this code. It is too old, or another server has used it. Ask for a new one there.');
        $good = Validator::make($plan, ['cell' => ['required', 'string', 'regex:/^[a-z0-9-]{2,30}$/'], 'title' => ['required', 'string', 'max:80'], 'address' => ['required', 'string', 'max:200'], 'country' => ['required', 'string', 'regex:/^[A-Z]{2}$/'],
            'place' => ['required', 'string', 'max:120'], 'person' => ['required', 'string', 'max:120'], 'phone' => ['required', 'string', 'max:30'], 'other' => ['required', 'string', 'max:300'], 'secret' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/'], 'test' => ['required', 'boolean']]);
        $good->fails() && throw new RuntimeException('The answer of the first cell is not whole. Is it the same program?');

        /** @var array{cell: string, country: string, place: string, title: string, address: string, phone: string, person: string, other: string, secret: string, test: bool} */
        return $good->validated();
    }
}
