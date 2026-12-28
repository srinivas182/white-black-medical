<?php

declare(strict_types=1);

namespace App\Connections;

/**
 * A switch that carries questions and claims to the medical aids. Every real one gets an adapter with these steps, and has to pass every case of the trial, see App\ClaimTrial\SwitchTrial.
 * "active" is yes, no or unknown. "left" is enough, part, none or unknown.
 *
 * @phpstan-type MemberAnswer array{active: string, left: string, cents: ?int, reference: string}
 * @phpstan-type ClaimAnswer array{accepted: bool, reference: string, reason: string, cents: ?int}
 * @phpstan-type Outcome array{number: string, day: string, reference: string, needs: bool, words: string, lines: list<array{cents: int, code: string, words: string}>}
 */
interface ClaimService
{
    /**
     * @param  array<string, string>  $keys
     * @param  array{scheme: string, plan: string, member: string, dependant: string, born: string, practice: string}  $about  No name and no illness
     * @return MemberAnswer
     *
     * @throws SendFailed
     */
    public function member(array $keys, string $key, array $about): array;

    /**
     * The same key twice is the same claim.
     *
     * @param  array<string, string>  $keys
     * @param  array<string, mixed>  $claim  See ClaimPacket
     * @return ClaimAnswer
     *
     * @throws SendFailed
     */
    public function send(array $keys, string $key, array $claim): array;

    /**
     * What became of a claim whose answer never came back.
     *
     * @param  array<string, string>  $keys
     * @return ?ClaimAnswer Null: it never arrived, so it can be sent
     *
     * @throws SendFailed
     */
    public function status(array $keys, string $key): ?array;

    /**
     * What the medical aid pays, some time after it has taken the claim. Codes and words stay as the service sends them.
     *
     * @param  array<string, string>  $keys
     * @return ?Outcome Null: not decided yet. One line for each line of the claim, in the same order
     *
     * @throws SendFailed
     */
    public function outcome(array $keys, string $key): ?array;

    /**
     * The bill was cancelled, so nothing may be paid. Asking twice is the same as asking once.
     *
     * @param  array<string, string>  $keys
     * @param  string  $key  Of the claim that was sent
     * @return array{accepted: bool, reference: string, reason: string}
     *
     * @throws SendFailed
     */
    public function takeBack(array $keys, string $key): array;

    /**
     * @param  array<string, string>  $keys
     *
     * @throws SendFailed
     */
    public function test(array $keys): void;
}
