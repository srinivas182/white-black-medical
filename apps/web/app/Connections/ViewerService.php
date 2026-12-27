<?php

declare(strict_types=1);

namespace App\Connections;

/**
 * A licensed viewer or picture archive of somebody else. It opens in a window of its own, with its own sign-in.
 * It gets the number of the order, and never a name from us. We show nothing of it on our pages.
 */
interface ViewerService
{
    /**
     * Where this order opens.
     *
     * @param  array<string, string>  $keys
     * @param  array{id: string, number: int}  $order
     *
     * @throws SendFailed
     */
    public function address(array $keys, array $order): string;

    /**
     * @param  array<string, string>  $keys
     *
     * @throws SendFailed
     */
    public function test(array $keys): void;
}
