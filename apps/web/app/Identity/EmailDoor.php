<?php

declare(strict_types=1);

namespace App\Identity;

use App\Connections\Connections;
use App\Messages\Messenger;
use App\Privacy\AccountEvents;
use App\Refusal;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Sign in by email. Somebody inside adds the address and confirms it with a code; after that a code to it opens the same account.
 * The page says the same for a known and an unknown address, and the code goes out after the answer, so the time says nothing either.
 */
final readonly class EmailDoor
{
    public function __construct(private SignInCodes $codes, private TestCode $test, private Connections $connections, private Messenger $messenger, private AccountEvents $events) {}

    /** Without a mailbox of HQ nobody gets a code. A test system shows it, or the team has its own. */
    public function isOn(): bool
    {
        return $this->connections->ready('email') !== null || $this->onScreen();
    }

    public function of(Account $account): ?Email
    {
        $locked = DB::table('account_emails')->where('account_id', $account->id)->value('email');

        return is_string($locked) ? Email::from(Crypt::decryptString($locked)) : null;
    }

    public function account(Email $email): ?Account
    {
        return Account::query()->whereIn('id', DB::table('account_emails')->where('email_index', $email->index())->select('account_id'))->whereNull('parked_at')->first();
    }

    /** @return ?string The code, only when it may be shown on a test screen */
    public function send(Email $email, ?string $lang): ?string
    {
        $account = $this->account($email);
        $code = $this->codes->make($email->index(), $account === null ? null : $this->test->for(Phone::from($account->phone)));

        return $account === null ? null : $this->bring($email, $code, $lang);
    }

    public function enter(Email $email, string $code): ?Account
    {
        return $this->codes->fits($email->index(), $code) ? $this->account($email) : null;
    }

    /** The code to a new address. It counts only for this account. */
    public function ask(Account $account, Email $email): ?string
    {
        $this->isOn() || throw new Refusal('We cannot send emails yet. Sign in with your phone number.');

        return $this->bring($email, $this->codes->make($this->newIndex($account, $email), $this->test->for(Phone::from($account->phone))), $account->language);
    }

    public function confirm(Account $account, Email $email, string $code): void
    {
        $this->codes->fits($this->newIndex($account, $email), $code) || throw new Refusal('This code is wrong or too old. Check the numbers, or ask for a new code.');

        DB::transaction(function () use ($account, $email): void {
            DB::select("select pg_advisory_xact_lock(hashtext('account_emails'))");

            if (DB::table('account_emails')->where('email_index', $email->index())->where('account_id', '<>', $account->id)->exists()) {
                throw new Refusal('This address belongs to another account. Use another one, or take it out there first.');
            }

            DB::table('account_emails')->upsert(['account_id' => $account->id, 'email' => Crypt::encryptString((string) $email), 'email_index' => $email->index(), 'confirmed_at' => now()], ['account_id'], ['email', 'email_index', 'confirmed_at']);
            $this->events->add($account, 'email_added');
        });
        // Whoever holds the phone hears of it, in case it was not them.
        $this->messenger->fromHq('email_added', ['email' => $email->masked(), 'link' => route('sign-in')], $account->phone, 'account');
    }

    public function remove(Account $account): void
    {
        DB::table('account_emails')->where('account_id', $account->id)->delete() > 0 && $this->events->add($account, 'email_removed');
    }

    private function newIndex(Account $account, Email $email): string
    {
        return hash('sha256', "new:{$account->id}:{$email->index()}");
    }

    private function bring(Email $email, string $code, ?string $lang): ?string
    {
        if ($this->connections->ready('email') !== null) {
            $messenger = $this->messenger;
            dispatch(fn () => $messenger->codeByEmail($email, $code, $lang))->afterResponse();
        }

        return $this->onScreen() && ! $this->test->isOn() ? $code : null;
    }

    private function onScreen(): bool
    {
        return config()->boolean('platform.demo') && ! app()->isProduction() && $this->test->onlyTest();
    }
}
