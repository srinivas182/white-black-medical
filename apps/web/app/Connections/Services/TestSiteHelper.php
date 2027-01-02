<?php

declare(strict_types=1);

namespace App\Connections\Services;

use App\Connections\SendFailed;
use App\Connections\SiteHelper;

/** Knows nothing and asks nobody. For test systems: it shows how the page looks with a helper. */
final class TestSiteHelper implements SiteHelper
{
    public function answer(array $keys, string $knows, string $question): ?string
    {
        return match (true) {
            str_contains($question, 'nobody') => null,
            str_contains($question, 'invented price') => 'It costs R1 only.',
            default => 'This is the test helper. The real one answers out of the words of our website.',
        };
    }

    public function test(array $keys): void
    {
        $keys['word'] === 'wrong' && throw new SendFailed('The service does not accept the keys. Check them.');
    }
}
