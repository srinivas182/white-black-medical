<?php

declare(strict_types=1);

namespace App\Http;

use ErrorException;
use Illuminate\Http\Request;

/** Somebody sent a list where one word belongs. No page of ours does that, so the answer is "bad request" and not an error of ours. */
final class WrongShape
{
    public static function is(ErrorException $e): bool
    {
        return $e->getMessage() === 'Array to string conversion' && array_filter($e->getTrace(), fn (array $t): bool => in_array($t['function'], ['str', 'string'], true) && is_a($t['class'] ?? '', Request::class, true)) !== [];
    }
}
