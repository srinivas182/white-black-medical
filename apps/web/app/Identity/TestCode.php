<?php

declare(strict_types=1);

namespace App\Identity;

use App\Connections\Connections;
use App\Refusal;
use Illuminate\Support\Facades\RateLimiter;

/**
 * A test system that everybody can open. There no code may stand on the screen: a stranger would be super admin with one tap.
 * So the team has one fixed code for all made-up people, also as the second step. Our robot has accounts of its own with a code of its own.
 * It never works on the live system, and not when a real service for messages is connected.
 */
final readonly class TestCode
{
    /** Numbers of the robot: 082 555 9000 to 9099. Nobody else signs in with them, and the robot with no other ones. */
    private const string ROBOT = '/^\+278255590\d\d$/';

    private const int WRONG = 15;

    private const int WRONG_ALL = 300;

    public function __construct(private Connections $connections) {}

    public function for(Phone $phone): ?string
    {
        if (! config()->boolean('platform.demo') || app()->isProduction() || ! $this->onlyTest()) {
            return null;
        }

        $code = config(preg_match(self::ROBOT, (string) $phone) === 1 ? 'platform.robot_code' : 'platform.test_code');

        return is_string($code) && preg_match('/^\d{6}$/', $code) === 1 ? $code : null;
    }

    /** Is there one at all? Then no page shows a code. */
    public function isOn(): bool
    {
        return preg_match('/^\d{6}$/', (string) config('platform.test_code')) === 1 && $this->for(Phone::from(Phone::example())) !== null;
    }

    /** The code is the same for many numbers, so wrong tries are counted for the whole system, and for each address. */
    public function guard(): void
    {
        if ($this->isOn() && (RateLimiter::tooManyAttempts('test-code:'.request()->ip(), self::WRONG) || RateLimiter::tooManyAttempts('test-code', self::WRONG_ALL))) {
            throw new Refusal('Too many wrong codes. Try again in one hour.');
        }
    }

    public function wrong(): void
    {
        if ($this->isOn()) {
            RateLimiter::hit('test-code:'.request()->ip(), 3600);
            RateLimiter::hit('test-code', 3600);
        }
    }

    public function onlyTest(): bool
    {
        return array_filter(['sms', 'whatsapp'], fn (string $kind): bool => ! in_array($this->connections->ready($kind)?->service, [null, 'test'], true)) === [];
    }
}
