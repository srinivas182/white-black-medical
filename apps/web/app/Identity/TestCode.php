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
        $code = config($this->isRobot($phone) ? 'platform.robot_code' : 'platform.test_code');

        if (! is_string($code) || preg_match('/^\d{6}$/', $code) !== 1) {
            return null;
        }

        return config()->boolean('platform.demo') && ! app()->isProduction() && $this->onlyTest() ? $code : null;
    }

    /** The team types one password too, so an easy code is not enough for a stranger. Our robot has a code that nobody can guess. */
    public function wantsPassword(Phone $phone): bool
    {
        return strlen(config()->string('platform.test_password')) === 64 && ! $this->isRobot($phone) && $this->for($phone) !== null;
    }

    public function passwordFits(string $typed): bool
    {
        $this->guard();

        if ($this->isTestPassword($typed)) {
            return true;
        }

        $this->wrong();

        return false;
    }

    public function isTestPassword(string $typed): bool
    {
        return hash_equals(strtolower(config()->string('platform.test_password')), hash('sha256', $typed));
    }

    /** On a test system the code of the team stands for the authenticator app too, so nobody has to set one up (owner, 1 January 2027). */
    public function isForApp(Account $account): bool
    {
        return config()->string('platform.test_code') !== '' && $this->for(Phone::from($account->phone)) !== null;
    }

    private function isRobot(Phone $phone): bool
    {
        return preg_match(self::ROBOT, (string) $phone) === 1;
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
