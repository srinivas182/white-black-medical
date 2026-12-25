<?php

declare(strict_types=1);

namespace App\Connections;

/** Compares medicines with licensed data. It gets no name, no number and no birth date of the patient. */
interface MedicineCheck
{
    /**
     * @param  array<string, string>  $keys
     * @param  list<string>  $medicines  Name and strength, as the doctor typed them
     * @param  list<string>  $allergies
     * @param  list<string>  $takes
     * @return list<array{stops: bool, words: string, more: ?string, from: string}>
     *
     * @throws SendFailed
     */
    public function check(array $keys, array $medicines, array $allergies, array $takes): array;

    /**
     * @param  array<string, string>  $keys
     *
     * @throws SendFailed
     */
    public function test(array $keys): void;
}
