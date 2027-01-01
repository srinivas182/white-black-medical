<?php

declare(strict_types=1);

namespace App\Privacy;

use App\Ambulances\AmbulancePerson;
use App\Centres\StaffMember;
use App\Centres\Team;
use App\Country\Country;
use App\Delivery\CrewMember;
use App\Employers\EmployerDesk;
use App\Employers\EmployerPerson;
use App\HomeCare\HomeCare;
use App\Identity\Account;
use App\Identity\FrontDoor;
use App\Identity\HqMember;
use App\Messages\HqMessage;
use App\Messages\Messenger;
use App\Partners\PartnerPerson;
use App\Passport\Papers;
use App\Refusal;
use App\Sharing\Sharing;
use App\Shop\VendorMember;
use App\Tenancy\CentreContext;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Somebody deletes the own account. It closes at once, and is erased a week later. The week is for a thief with the phone in the
 * hand, and for people who change their mind. The files at medical centres stay: they belong to the centre, and it has to keep them.
 */
final readonly class Leaving
{
    public const int DAYS = 7;

    public const int MESSAGE_DAYS = 90;

    public function __construct(private AccountEvents $events, private FrontDoor $door, private Sharing $sharing, private CentreContext $context, private Messenger $messenger, private Gone $gone) {}

    /** Why it is not possible now, in words. Null: it is. */
    public function blocked(Account $account): ?string
    {
        if (HqMember::query()->where('account_id', $account->id)->exists()) {
            return 'You work at HQ with this number. Ask a colleague at HQ to stop that access first.';
        }

        if (VendorMember::query()->where(['account_id' => $account->id, 'status' => 'active'])->exists() || CrewMember::query()->where(['account_id' => $account->id, 'status' => 'active'])->exists()) {
            return 'You work for a shop with this number. Ask the shop to stop that access first.';
        }

        foreach ($this->centres($account) as $id) {
            $alone = $this->context->run($id, function () use ($account): bool {
                $owners = StaffMember::query()->where('status', 'active')->whereJsonContains('roles', 'centre-owner')->pluck('account_id');

                return $owners->contains($account->id) && $owners->unique()->count() === 1;
            });

            if ($alone) {
                return 'You are the only owner of a centre. Make somebody else an owner first, or ask us to close the centre: open Help.';
            }
        }

        return null;
    }

    /** @param  string  $born  Typed again, so a phone that lies open is not enough */
    public function ask(Account $account, string $born): void
    {
        $why = $this->blocked($account);
        $why === null || throw new Refusal($why);
        $this->door->hasLock($account) && $this->door->open($account, $born);

        DB::transaction(function () use ($account): void {
            $now = Account::query()->lockForUpdate()->findOrFail($account->id);

            if ($now->leave_on !== null) {
                return;
            }

            foreach ($this->centres($now) as $id) {
                $this->context->run($id, fn () => app(Team::class)->leave($now));
            }

            foreach (DB::table('employer_doors')->where('account_id', $now->id)->get() as $door) {
                $this->context->run($door->for_centre_id, fn () => EmployerPerson::query()->where('account_id', $now->id)->get()->each(app(EmployerDesk::class)->end(...)));
            }

            PartnerPerson::query()->where('account_id', $now->id)->get()->each(fn (PartnerPerson $p) => $p->update(['state' => 'stopped', 'name' => 'Somebody who has left', 'phone' => '']));
            AmbulancePerson::query()->where('account_id', $now->id)->get()->each(fn (AmbulancePerson $p) => $p->update(['state' => 'stopped', 'team_id' => null, 'name' => 'Somebody who has left', 'phone' => '']));
            $this->sharing->stopAll($now);
            app(HomeCare::class)->stopAll($now);
            $on = now()->addDays(self::DAYS);
            $now->forceFill(['leave_on' => $on, 'session_round' => $now->session_round + 1])->save();
            $now->tokens()->delete();
            $this->events->add($now, 'leave_asked');
            $this->messenger->fromHq('account_leaves', ['day' => $on->copy()->setTimezone(Country::zone())->format('j F'), 'link' => route('sign-in')], $now->phone, 'account');
        });
    }

    /** Signed in again within the week, and wants to stay. */
    public function keep(Account $account): void
    {
        Account::query()->whereKey($account->id)->whereNotNull('leave_on')->update(['leave_on' => null]) === 1 && $this->events->add($account, 'leave_stopped');
    }

    /** The list of what HQ sent has a locked phone number in each line, also of people who are erased. */
    public function clearOldMessages(): int
    {
        return (int) HqMessage::query()->where('created_at', '<', now()->subDays(self::MESSAGE_DAYS))->limit(5000)->delete();
    }

    /** @return int How many accounts are gone */
    public function eraseDue(): int
    {
        $gone = 0;

        foreach (Account::query()->whereNotNull('leave_on')->where('leave_on', '<=', now())->oldest('leave_on')->limit(500)->pluck('id') as $id) {
            $this->erase((string) $id);
            $gone++;
        }

        return $gone;
    }

    private function erase(string $id): void
    {
        $account = Account::query()->findOrFail($id);
        // The last message, as long as we still know the number.
        $this->messenger->fromHq('account_gone', ['link' => route('support')], $account->phone, 'account');
        $this->wipe($account);
    }

    /**
     * An old backup was put back, and people are in it who were erased since. They go again, without a message: they had one.
     *
     * @return int How many
     */
    public function eraseAgain(): int
    {
        $again = 0;

        foreach (array_chunk($this->gone->all(), 500) as $ids) {
            foreach (Account::query()->whereIn('id', $ids)->whereRaw("phone_index <> encode(sha256(('gone:' || id)::bytea), 'hex')")->get() as $account) {
                $account->forceFill(['leave_on' => now()->subMinute()])->save();
                $this->wipe($account);
                $again++;
            }
        }

        return $again;
    }

    /** The note comes first: when it cannot be written, nothing is erased, and the next night tries again. */
    private function wipe(Account $account): void
    {
        $this->gone->note($account->id);
        app(Papers::class)->eraseAll($account);
        array_map(fn (string $table): int => DB::table($table)->where('account_id', $account->id)->delete(), ['account_emails', 'account_passwords', 'own_devices', 'passkeys']);
        DB::select('select erase_account(?, ?)', [$account->id, Crypt::encryptString('')]);
    }

    /** @return list<string> */
    private function centres(Account $account): array
    {
        return array_values(DB::table('workplaces')->where('account_id', $account->id)->pluck('centre_id')->map(strval(...))->all());
    }
}
