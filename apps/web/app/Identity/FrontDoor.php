<?php

declare(strict_types=1);

namespace App\Identity;

use App\Privacy\AccountEvents;
use App\Refusal;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Phone numbers get lost, sold and given to somebody else. So a code by SMS alone never opens the pages of a family:
 * each new sign-in also types a birth date.
 */
final readonly class FrontDoor
{
    private const int TRIES = 5;

    public function __construct(private AccountEvents $events, private NewOwner $newOwner) {}

    /** Without people there is nothing to protect, and nothing to ask for. */
    public function hasLock(Account $account): bool
    {
        return $account->people()->exists();
    }

    /** Says whose birth date is asked for, without telling a stranger a name. */
    public function asksForOwn(Account $account): bool
    {
        return $account->people()->where('relation', 'self')->exists();
    }

    public function open(Account $account, string $birthDate): void
    {
        $limit = "front-door:{$account->id}";

        if (RateLimiter::tooManyAttempts($limit, self::TRIES)) {
            throw new Refusal('This was wrong too often. Try again tomorrow, or use a code from your centre.');
        }

        $people = $account->people()->get();
        $own = $people->where('relation', 'self');

        if (! ($own->isEmpty() ? $people : $own)->contains(fn (Person $p): bool => hash_equals($p->birth_date, $birthDate))) {
            RateLimiter::hit($limit, 86_400);
            $this->events->add($account, 'door_wrong');

            throw new Refusal('This birth date does not fit. Check the day, month and year.');
        }

        RateLimiter::clear($limit);
        $this->newOwner->stop($account);
    }
}
