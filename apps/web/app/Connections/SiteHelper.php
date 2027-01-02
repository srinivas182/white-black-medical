<?php

declare(strict_types=1);

namespace App\Connections;

/** Answers a question of a visitor out of the words of our website. It gets no name, no number and nothing of a patient or a centre. */
interface SiteHelper
{
    /**
     * @param  array<string, string>  $keys
     * @param  string  $knows  Everything it may use
     * @return ?string Null: the words do not hold an answer
     *
     * @throws SendFailed
     */
    public function answer(array $keys, string $knows, string $question): ?string;

    /**
     * @param  array<string, string>  $keys
     *
     * @throws SendFailed
     */
    public function test(array $keys): void;
}
