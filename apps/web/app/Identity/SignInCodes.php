<?php

declare(strict_types=1);

namespace App\Identity;

use App\Refusal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/** One-time codes of six digits. Only a hash is stored. */
final readonly class SignInCodes
{
    public const int MINUTES = 10;

    private const int TRIES = 5;

    private const int PER_HOUR = 5;

    /** Many testers share one number of a made-up person. */
    private const int PER_HOUR_TEST = 100;

    public function __construct(private CodeSender $sender, private TestCode $test) {}

    public function send(Phone $phone, ?string $lang = null): ?string
    {
        return $this->sender->send($phone, $this->make($phone->index(), $this->test->for($phone)), $lang);
    }

    /** Counts every try before it looks at the code, so parallel guesses do not get extra tries. */
    public function check(Phone $phone, string $code): bool
    {
        return $this->fits($phone->index(), $code);
    }

    /**
     * A new code for a phone or an email. Only the hash stays here.
     *
     * @param  string  $index  Of the phone or the email
     * @param  ?string  $fixed  The one of the team on a test system
     */
    public function make(string $index, ?string $fixed = null): string
    {
        $limit = "code-send:{$index}";

        if (RateLimiter::tooManyAttempts($limit, $this->test->isOn() ? self::PER_HOUR_TEST : self::PER_HOUR)) {
            $minutes = (int) ceil(RateLimiter::availableIn($limit) / 60);

            throw new Refusal("Too many codes were asked for this number. Try again in {$minutes} minutes.");
        }

        RateLimiter::hit($limit, 3600);
        $code = $fixed ?? str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        DB::transaction(function () use ($index, $code): void {
            // A new code ends every older one.
            DB::table('sign_in_codes')->where('phone_index', $index)->delete();
            DB::table('sign_in_codes')->insert(['id' => (string) Str::uuid7(), 'phone_index' => $index, 'code_hash' => Hash::make($code), 'expires_at' => now()->addMinutes(self::MINUTES), 'created_at' => now()]);
        });

        return $code;
    }

    public function fits(string $index, string $code): bool
    {
        $this->test->guard();
        $row = DB::table('sign_in_codes')->where('phone_index', $index)->whereNull('used_at')->where('expires_at', '>', now())->first();

        if ($row === null) {
            return false;
        }

        $counted = DB::table('sign_in_codes')->where('id', $row->id)->where('attempts', '<', self::TRIES)->increment('attempts');

        if ($counted === 0 || ! Hash::check($code, $row->code_hash)) {
            $this->test->wrong();

            return false;
        }

        return DB::table('sign_in_codes')->where('id', $row->id)->whereNull('used_at')->update(['used_at' => now()]) === 1;
    }
}
