<?php

declare(strict_types=1);

namespace App\Identity;

use App\Privacy\AccountEvents;
use App\Refusal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/** Passwords of people. Only a slow hash is stored. On a test system all made-up people have one in common, see TestCode. */
final readonly class Passwords
{
    public const int LEAST = 10;

    public const int MOST = 200;

    private const int TRIES = 5;

    private const int WAIT = 900;

    private const int RELEASE_HOURS = 24;

    /** Parts of passwords that everybody tries first. */
    private const array EASY = ['password', 'passw0rd', '12345678', '87654321', 'qwerty', 'azerty', 'abcdefgh', 'iloveyou', 'welcome', 'letmein', 'blackandwhite', 'medical', 'southafrica', 'johannesburg', 'capetown'];

    public function __construct(private TestCode $test, private AccountEvents $events) {}

    public function has(Account $account): bool
    {
        return $this->test->wantsPassword(Phone::from($account->phone)) || $this->hash($account) !== null;
    }

    /** Without an account it takes the same time, so nobody learns which numbers are known. */
    public function fits(?Account $account, string $typed, string $who): bool
    {
        $limits = ['password:'.hash('sha256', $who), 'password-from:'.request()->ip()];

        foreach ($limits as $i => $limit) {
            if (RateLimiter::tooManyAttempts($limit, $i === 0 ? self::TRIES : self::TRIES * 10)) {
                throw new Refusal('Too many wrong passwords. Use a code, or try again in '.(int) ceil(RateLimiter::availableIn($limit) / 60).' minutes.');
            }
        }

        $typed = mb_substr($typed, 0, self::MOST);
        $hash = $account === null ? null : $this->hash($account);
        $right = Hash::check($typed, $hash ?? self::nobody()) && $hash !== null;

        if (! $right && $account !== null && $this->test->wantsPassword(Phone::from($account->phone))) {
            $right = $this->test->passwordFits($typed);
        }

        if ($right) {
            RateLimiter::clear($limits[0]);

            return true;
        }

        array_map(fn (string $limit): int => RateLimiter::hit($limit, self::WAIT), $limits);

        return false;
    }

    public function choose(Account $account, string $new): void
    {
        $this->check($account, $new);
        DB::table('account_passwords')->upsert(['account_id' => $account->id, 'hash' => Hash::make($new), 'set_at' => now(), 'release_until' => null, 'released_by' => null], ['account_id'], ['hash', 'set_at', 'release_until', 'released_by']);
        $this->events->add($account, 'password_chosen');
    }

    /** The owner of a centre, or HQ, has spoken to this person. Then a code to the phone is enough to choose a new one. */
    public function release(Account $account, string $by): void
    {
        DB::table('account_passwords')->upsert(['account_id' => $account->id, 'release_until' => now()->addHours(self::RELEASE_HOURS), 'released_by' => $by], ['account_id'], ['release_until', 'released_by']);
        $this->events->add($account, 'password_released', ['person' => $by]);
    }

    public function isReleased(Account $account): bool
    {
        $until = DB::table('account_passwords')->where('account_id', $account->id)->value('release_until');

        return is_string($until) && Carbon::parse($until)->isFuture();
    }

    private function check(Account $account, string $new): void
    {
        $plain = mb_strtolower($new);
        $digits = substr($account->phone, -7);

        match (true) {
            mb_strlen($new) < self::LEAST => throw new Refusal('Use '.self::LEAST.' letters or more. Three or four words that only you put together are strong and easy to remember.'),
            mb_strlen($new) > self::MOST => throw new Refusal('This is too long. Use up to '.self::MOST.' letters.'),
            count(array_unique(mb_str_split($plain))) < 5, array_any(self::EASY, fn (string $easy): bool => str_contains($plain, $easy)) => throw new Refusal('This password is easy to guess. Use words that only you put together.'),
            str_contains(preg_replace('/\D/', '', $new) ?? '', $digits) => throw new Refusal('Do not use your phone number in the password.'),
            $this->test->isTestPassword($new) => throw new Refusal('This is the password of the test system. Choose one of your own.'),
            default => null,
        };
    }

    private function hash(Account $account): ?string
    {
        $hash = DB::table('account_passwords')->where('account_id', $account->id)->value('hash');

        return is_string($hash) ? $hash : null;
    }

    /** A hash that no password fits, made once for each setting of the hash. */
    private static function nobody(): string
    {
        return cache()->rememberForever('password:nobody:'.hash('sha256', (string) json_encode(config('hashing'))), fn (): string => Hash::make(bin2hex(random_bytes(24))));
    }
}
