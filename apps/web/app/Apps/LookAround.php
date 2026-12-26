<?php

declare(strict_types=1);

namespace App\Apps;

use App\Identity\Account;
use App\Identity\Phone;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * For the people who check our apps for the stores, and for everybody who wants to look first.
 * It runs on a system of its own that holds made-up people only. The live system has no such door, not even a closed one:
 * without PLATFORM_DEMO the address does not exist, and a production system never turns it on.
 */
final readonly class LookAround
{
    private const int HOURS = 24;

    public static function isOpen(): bool
    {
        return config()->boolean('platform.look_around') && config()->boolean('platform.demo') && ! app()->isProduction();
    }

    /** Each visitor gets an own made-up person or centre, so nobody finds what somebody else has typed. */
    public function token(string $app): string
    {
        [$desk, $patient, $seller, $chief, $crew] = array_map(fn (): string => '06'.random_int(10_000_000, 99_999_999), range(1, 5));
        Artisan::call('demo:centre', ['phone' => $desk, 'name' => 'Example Medical Centre '.random_int(1000, 9999), ...($app === 'patient' ? ['--family' => $patient] : ['--online' => true])]);
        $app === 'delivery' && Artisan::call('demo:shop', ['phone' => $seller, 'name' => 'Example Supplies '.random_int(1000, 9999), '--branches' => $chief, '--crew' => $crew, '--centre' => $desk]);

        return DB::transaction(function () use ($app, $desk, $patient, $crew): string {
            $account = Account::forPhone(Phone::from(['patient' => $patient, 'delivery' => $crew][$app] ?? $desk));
            $account->update(['verified_at' => now()]);
            $token = $account->createToken('Looking around', ['app'], now()->addHours(self::HOURS));
            // Nobody who looks around has our authenticator.
            $token->accessToken->forceFill(['second_step_at' => now(), 'door_open' => true])->save();

            return $token->plainTextToken;
        });
    }
}
