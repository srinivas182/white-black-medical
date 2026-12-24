<?php

declare(strict_types=1);

namespace App\Connections;

/**
 * A service where patients pay online, into the own account of the centre.
 * Card numbers are typed on the page of the service only. They never reach us.
 */
interface PaymentService
{
    /**
     * @param  array<string, string>  $keys
     * @param  string  $reference  Our own number. The service takes each one once.
     * @return string The address of the page where the patient pays.
     *
     * @throws SendFailed
     */
    public function start(array $keys, string $reference, int $cents, string $currency, string $back): string;

    /**
     * Asks the service what became of a payment. Only this answer counts, never what a browser says.
     *
     * @param  array<string, string>  $keys
     *
     * @throws SendFailed
     */
    public function look(array $keys, string $reference): PaymentAnswer;

    /**
     * Safe to call twice with the same $refund: the money goes back once.
     *
     * @param  array<string, string>  $keys
     *
     * @throws SendFailed
     */
    public function giveBack(array $keys, string $reference, string $refund, int $cents, string $currency): void;

    /**
     * @param  array<string, string>  $keys
     * @return string sent, done or failed
     *
     * @throws SendFailed
     */
    public function lookBack(array $keys, string $refund, int $cents): string;

    /**
     * Does this call really come from the service?
     *
     * @param  array<string, string>  $keys
     * @param  array<string, string>  $headers  Names in small letters
     */
    public function isSigned(array $keys, string $body, array $headers): bool;

    /**
     * Our number inside a call of the service.
     *
     * @param  array<string, mixed>  $call
     */
    public function referenceIn(array $call): ?string;

    /**
     * Asks something that costs nothing, to see if the keys work.
     *
     * @param  array<string, string>  $keys
     *
     * @throws SendFailed
     */
    public function test(array $keys): void;

    /**
     * True: keys for practice, no real money moves.
     *
     * @param  array<string, string>  $keys
     */
    public function isPractice(array $keys): bool;
}
