<?php

declare(strict_types=1);

namespace App\Connections\Services;

use App\Connections\MedicineCheck;
use App\Connections\SendFailed;

/** Knows only two medicines, and both are invented: Exampril and Samplofen. For test systems. Real data needs a licence. */
final class TestMedicines implements MedicineCheck
{
    public function check(array $keys, array $medicines, array $allergies, array $takes): array
    {
        $all = mb_strtolower(implode(' ', [...$medicines, ...$takes]));

        return str_contains($all, 'exampril') && str_contains($all, 'samplofen')
            ? [['stops' => true, 'words' => 'Exampril and Samplofen do not go together', 'more' => 'Invented for practice. These medicines do not exist.', 'from' => 'Test service']] : [];
    }

    public function test(array $keys): void
    {
        $keys['word'] === 'wrong' && throw new SendFailed('The service does not accept the keys. Check them.');
    }
}
