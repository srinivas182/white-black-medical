<?php

declare(strict_types=1);

namespace App\Counsel;

use App\Centres\StaffMember;
use App\Identity\Account;
use App\Identity\Passwords;
use App\Identity\SecondStep;
use App\Identity\TestCode;
use App\Refusal;
use App\Specialists\PeopleCareRules;
use Closure;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\DB;

/** The extra lock of the notes of a counsellor: a code of the authenticator or the password, again, and only for some quiet minutes. */
final readonly class ExtraLock
{
    private const string KEY = 'counsel_open';

    public function __construct(private SecondStep $codes, private Passwords $passwords, private TestCode $test, private PeopleCareRules $rules) {}

    public function open(Account $account, StaffMember $me, string $code, Session $session): void
    {
        if ($this->byApp($account)) {
            $this->codes->check($account, $code) || throw new Refusal('The code is not right, or it was used a moment ago. Wait for the next one in the app and type it.');
        } else {
            $this->passwords->has($account) || throw new Refusal('Choose a password under My sign-in first. This lock asks for it.');
            $this->passwords->fits($account, $code, $account->phone) || throw new Refusal('This password is wrong. Capital letters count.');
        }

        $session->put(self::KEY, ['who' => $me->id, 'at' => now()->getTimestamp()]);
    }

    /** Who has no authenticator app types the password again. */
    public function byApp(Account $account): bool
    {
        return $this->codes->isReady($account) || $this->test->isForApp($account);
    }

    public function close(Session $session): void
    {
        $session->forget(self::KEY);
    }

    /** Each page counts as a sign of life. Whoever has written for a long time does not lose the words: saving has half an hour more. */
    public function isOpen(StaffMember $me, Session $session, bool $saves = false): bool
    {
        $open = $session->get(self::KEY);

        if (! is_array($open) || ($open['who'] ?? '') !== $me->id || now()->getTimestamp() - (int) ($open['at'] ?? 0) > ($this->minutes() + ($saves ? 30 : 0)) * 60) {
            $this->close($session);

            return false;
        }

        $session->put(self::KEY, ['who' => $me->id, 'at' => now()->getTimestamp()]);

        return true;
    }

    public function minutes(): int
    {
        return (int) $this->rules->counsel['quietMinutes'];
    }

    /**
     * Tells the database who reads. Only in here it gives the notes back.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public static function inside(StaffMember $me, Closure $work): mixed
    {
        return DB::transaction(function () use ($me, $work): mixed {
            DB::select("select set_config('app.counsel', ?, true)", [$me->id]);
            $result = $work();
            // The transaction around it goes on.
            DB::select("select set_config('app.counsel', '', true)");

            return $result;
        });
    }
}
