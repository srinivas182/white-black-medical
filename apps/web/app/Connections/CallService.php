<?php

declare(strict_types=1);

namespace App\Connections;

/** A service that carries picture and sound. It gets no name of anybody, only the number of the room and the side. */
interface CallService
{
    /**
     * What a browser needs to come in. Good for a few minutes, for one side of one room.
     *
     * @param  array<string, string>  $keys
     * @param  string  $side  patient, staff or interpreter. An interpreter sends no picture
     * @return array{kind: string, url: string, token: string}
     */
    public function ticket(array $keys, string $room, string $side): array;

    /**
     * Sends everybody out.
     *
     * @param  array<string, string>  $keys
     *
     * @throws SendFailed
     */
    public function close(array $keys, string $room): void;

    /**
     * Sends one side out.
     *
     * @param  array<string, string>  $keys
     *
     * @throws SendFailed
     */
    public function out(array $keys, string $room, string $side): void;

    /**
     * Asks something that costs nothing, to see if the keys work.
     *
     * @param  array<string, string>  $keys
     *
     * @throws SendFailed
     */
    public function test(array $keys): void;
}
