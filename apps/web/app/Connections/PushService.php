<?php

declare(strict_types=1);

namespace App\Connections;

/** Brings a few fixed words to a phone that has our app. */
interface PushService
{
    /**
     * @param  array<string, string>  $keys
     * @param  list<array{to: string, title: string, words: string, note: string, quiet: bool, urgent: bool}>  $notes  At most 100
     * @return list<array{id: ?string, gone: bool}> In the same order. Gone: the app is not on this phone any more
     *
     * @throws SendFailed
     */
    public function send(array $keys, array $notes): array;

    /**
     * What became of them. A number that is not in the answer has no news yet.
     *
     * @param  array<string, string>  $keys
     * @param  list<string>  $ids
     * @return array<string, 'ok'|'gone'|'failed'>
     *
     * @throws SendFailed
     */
    public function receipts(array $keys, array $ids): array;
}
