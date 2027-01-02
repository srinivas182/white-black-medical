<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Connections\Catalogue;
use App\Connections\Connection;
use App\Connections\Connections;
use App\Http\Controllers\Centre\CentreController;
use App\Messages\Letter;
use App\Messages\Templates;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The same steps for HQ and for a centre: connect, test, turn on or off. */
trait HandlesConnections
{
    private function saveConnection(Request $request, string $kind, Connections $connections, Catalogue $catalogue): Connection
    {
        abort_unless(in_array($kind, array_column($catalogue->kinds(! $this instanceof CentreController), 'kind'), true), 404);
        $data = $request->validate(['service' => ['required', 'string', 'max:40'], 'keys' => ['present', 'array'], 'keys.*' => ['nullable', 'string', 'max:1000']], ['service.*' => 'Choose a service.', 'keys.*' => 'This is too long.']);

        return $connections->save($kind, $data['service'], $data['keys']);
    }

    /** @return array{Connection, bool} */
    private function testConnection(Request $request, string $kind, Connections $connections, Templates $templates, string $from, string $phone): array
    {
        $connection = $connections->own($kind) ?? abort(404);

        if (in_array($kind, ['online', 'call', 'sign', 'medicines', 'push', 'phone', 'claims', 'viewer', 'site'], true)) {
            return [$connection, $connections->test($connection, null)];
        }

        $email = $kind === 'email' ? $request->validate(['email' => ['required', 'email', 'max:200']], ['email.*' => 'Type the email address for the test.'])['email'] : null;
        $letter = $templates->letter('test', ['centre' => $from], $phone, $email);

        return [$connection, $connections->test($connection, new Letter($letter->template, $letter->values, $letter->words, $letter->phone, $letter->email, $from))];
    }

    private function turned(Request $request): bool
    {
        return (bool) $request->validate(['active' => ['required', Rule::in([true, false, 1, 0, '1', '0'])]])['active'];
    }
}
