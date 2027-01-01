<?php

declare(strict_types=1);

namespace App\Identity;

use App\HomeCare\HomeCare;
use App\Privacy\AccountEvents;
use App\Refusal;
use App\Sharing\Sharing;
use App\Shop\VendorMember;
use App\Trips\Cards;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A phone number has a new owner. This person never sees the old family, and gets an own empty start after a week.
 * The week is for the old owner: whoever types the right birth date, or still uses the pages, stops it.
 */
final readonly class NewOwner
{
    public const int DAYS = 7;

    public function __construct(private AccountEvents $events, private Sharing $sharing) {}

    public function ask(Account $account): void
    {
        // Stopping the work of somebody must not be this easy.
        if (HqMember::query()->where('account_id', $account->id)->exists() || VendorMember::query()->where(['account_id' => $account->id, 'status' => 'active'])->exists() || DB::table('workplaces')->where('account_id', $account->id)->whereNull('invitation_ends_at')->exists()) {
            throw new Refusal('Somebody works with this number. Ask the centre or the shop to stop that access first.');
        }

        if ($account->new_owner_asked_at === null) {
            $account->update(['new_owner_asked_at' => now()]);
            $this->events->add($account, 'new_owner_asked');
        }
    }

    /** From when the new owner can start. Null: nobody asked. */
    public function from(Account $account): ?Carbon
    {
        return $account->new_owner_asked_at?->copy()->addDays(self::DAYS);
    }

    public function stop(Account $account): void
    {
        if ($account->new_owner_asked_at !== null) {
            $account->update(['new_owner_asked_at' => null]);
            $this->events->add($account, 'new_owner_stopped');
        }
    }

    /** The old family keeps its data under a number that nobody can sign in with. HQ can give it back after a check. */
    public function start(Account $account): void
    {
        $account = Account::query()->lockForUpdate()->findOrFail($account->id);

        if (! $this->from($account)?->isPast()) {
            throw new Refusal('It is not time yet.');
        }

        $this->ask($account);
        $account->tokens()->delete();
        $this->sharing->stopAll($account);
        app(HomeCare::class)->stopAll($account);
        app(Cards::class)->stopAll($account);
        $this->events->add($account, 'new_owner_started');
        app(EmailDoor::class)->remove($account);
        array_map(fn (string $table): int => DB::table($table)->where('account_id', $account->id)->delete(), ['account_passwords', 'own_devices', 'passkeys']);
        $account->forceFill(['phone_index' => hash('sha256', "parked:{$account->id}"), 'parked_at' => now(), 'new_owner_asked_at' => null, 'session_round' => $account->session_round + 1])->save();
    }
}
