<?php

declare(strict_types=1);

namespace App\Queue;

use App\Centres\Centre;
use App\Country\Country;

/** Four numbers that stand in the waiting room, new each day. Who types them on the phone is most likely there. */
final class CheckInCode
{
    public function of(Centre $centre): string
    {
        $mark = hash_hmac('sha256', 'check-in:'.$centre->id.':'.Country::of($centre->country)->today()->toDateString(), config()->string('app.key'));

        return str_pad((string) (hexdec(substr($mark, 0, 8)) % 10_000), 4, '0', STR_PAD_LEFT);
    }

    public function fits(Centre $centre, string $typed): bool
    {
        return hash_equals($this->of($centre), preg_replace('/\D/', '', $typed) ?? '');
    }
}
