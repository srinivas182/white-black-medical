<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Identity\Account;
use Illuminate\Http\Request;
use RuntimeException;

abstract class Controller
{
    protected function account(Request $request): Account
    {
        $account = $request->user();

        return $account instanceof Account ? $account : throw new RuntimeException('Nobody is signed in.');
    }

    /** A part of the address, by its name. */
    protected function named(Request $request, string $name): string
    {
        $part = $request->route($name);

        return is_string($part) ? $part : abort(404);
    }

    /** @return array{kind: string, title: string, text: string} */
    protected function done(string $title, string $text): array
    {
        return ['kind' => 'done', 'title' => $title, 'text' => $text];
    }

    /**
     * Without a flower and without a colour: for news that nobody cheers about.
     *
     * @return array{kind: string, title: string, text: string, quiet: true}
     */
    protected function calmly(string $title, string $text): array
    {
        return [...$this->done($title, $text), 'quiet' => true];
    }
}
