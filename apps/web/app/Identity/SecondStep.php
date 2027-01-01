<?php

declare(strict_types=1);

namespace App\Identity;

use App\Refusal;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/** The second step for staff and HQ: a code from an authenticator app, or a recovery code. */
final readonly class SecondStep
{
    public function __construct(private Google2FA $codes, private TestCode $test) {}

    public function isReady(Account $account): bool
    {
        return $account->authenticator_confirmed_at !== null;
    }

    /** @return array{secret: string, picture: string, address: string} */
    public function prepare(Account $account): array
    {
        if ($this->isReady($account)) {
            throw new Refusal('The second step is already set up.');
        }

        if ($account->authenticator_secret === null) {
            $account->forceFill(['authenticator_secret' => $this->codes->generateSecretKey(32)])->save();
        }

        $secret = (string) $account->authenticator_secret;
        $address = $this->codes->getQRCodeUrl('Black and White Medicals', Phone::from($account->phone)->masked(), $secret);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd)))->writeString($address);

        return ['secret' => $secret, 'address' => $address, 'picture' => 'data:image/svg+xml;base64,'.base64_encode($svg)];
    }

    /** @return list<string> Eight recovery codes, shown once. */
    public function confirm(Account $account, string $code): array
    {
        if ($this->isReady($account) || ! $this->check($account, $code)) {
            throw new Refusal('The code is not right. Wait for the next one in the app and type it again.');
        }

        $plain = array_map(fn (): string => strtolower(Str::random(5).'-'.Str::random(5)), range(1, 8));
        $account->forceFill([
            'authenticator_confirmed_at' => now(),
            'recovery_codes' => array_map(self::hash(...), $plain),
        ])->save();

        return $plain;
    }

    /** Each code works once: a used time step is remembered, and a used recovery code is removed. */
    public function check(Account $account, string $code): bool
    {
        $limit = "second-step:{$account->id}";

        if (RateLimiter::tooManyAttempts($limit, 5)) {
            throw new Refusal('Too many wrong codes. Try again in '.(int) ceil(RateLimiter::availableIn($limit) / 60).' minutes.');
        }

        $this->test->guard();
        $known = $this->test->for(Phone::from($account->phone));

        // The phone of a made-up person has no authenticator app. Who has one can still use it.
        if ($known !== null && hash_equals($known, trim($code))) {
            RateLimiter::clear($limit);

            return true;
        }

        RateLimiter::hit($limit, 900);

        $right = DB::transaction(function () use ($account, $code): bool {
            $fresh = Account::query()->lockForUpdate()->findOrFail($account->id);
            $code = strtolower(trim($code));

            if (preg_match('/^[0-9]{6}$/', $code) === 1) {
                // Nobody has set up an app here.
                $step = $fresh->authenticator_secret === null ? false : $this->codes->verifyKeyNewer((string) $fresh->authenticator_secret, $code, $fresh->authenticator_last_step ?? 0);

                if (! is_int($step)) {
                    return false;
                }

                $fresh->forceFill(['authenticator_last_step' => $step])->save();

                return true;
            }

            $left = array_values(array_diff($fresh->recovery_codes ?? [], [self::hash($code)]));

            if (count($left) === count($fresh->recovery_codes ?? [])) {
                return false;
            }

            $fresh->forceFill(['recovery_codes' => $left])->save();

            return true;
        });

        if ($right) {
            RateLimiter::clear($limit);
            $account->refresh();
        } else {
            $this->test->wrong();
        }

        return $right;
    }

    /**
     * Only looks, for a site that cannot write. A code counts once here too, but no recovery code: using one up has to be written.
     *
     * @return ?int The time step of the code
     */
    public function read(Account $account, string $code): ?int
    {
        $limit = "second-step:{$account->id}";
        RateLimiter::tooManyAttempts($limit, 5) && throw new Refusal('Too many wrong codes. Try again in '.(int) ceil(RateLimiter::availableIn($limit) / 60).' minutes.');
        RateLimiter::hit($limit, 900);
        $step = $this->isReady($account) && preg_match('/^[0-9]{6}$/', trim($code)) === 1 ? $this->codes->verifyKeyNewer((string) $account->authenticator_secret, trim($code), $account->authenticator_last_step ?? 0) : false;

        return is_int($step) && Cache::add("second-step:used:{$account->id}:{$step}", true, 900) ? $step : null;
    }

    /** A plain hash is enough here: the codes are random and long, not chosen by a person. */
    private static function hash(string $code): string
    {
        return hash('sha256', $code);
    }
}
