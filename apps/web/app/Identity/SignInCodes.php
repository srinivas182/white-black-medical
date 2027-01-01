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
        $limit = 'code-send:'.$phone->index();

        if (RateLimiter::tooManyAttempts($limit, $this->test->isOn() ? self::PER_HOUR_TEST : self::PER_HOUR)) {
            $minutes = (int) ceil(RateLimiter::availableIn($limit) / 60);

            throw new Refusal("Too many codes were asked for this number. Try again in {$minutes} minutes.");
        }

        RateLimiter::hit($limit, 3600);
        $code = $this->test->for($phone) ?? str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        DB::transaction(function () use ($phone, $code): void {
            // A new code ends every older one.
            DB::table('sign_in_codes')->where('phone_index', $phone->index())->delete();
            DB::table('sign_in_codes')->insert([
                'id' => (string) Str::uuid7(),
                'phone_index' => $phone->index(),
                'code_hash' => Hash::make($code),
                'expires_at' => now()->addMinutes(self::MINUTES),
                'created_at' => now(),
            ]);
        });

        return $this->sender->send($phone, $code, $lang);
    }

    /** Counts every try before it looks at the code, so parallel guesses do not get extra tries. */
    public function check(Phone $phone, string $code): bool
    {
        $this->test->guard();
        $row = DB::table('sign_in_codes')
            ->where('phone_index', $phone->index())
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->first();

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
