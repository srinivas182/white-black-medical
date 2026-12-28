<?php

declare(strict_types=1);

namespace App\Privacy;

use App\Country\Country;
use App\Identity\Account;
use App\Identity\AppToken;
use Illuminate\Http\Request;

/** Where an account is signed in, and how to end that. */
final readonly class SignedIn
{
    public function __construct(private AccountEvents $events) {}

    /** @return list<array{id: int, name: string, last: string, here: bool}> */
    public function phones(Account $account, ?AppToken $here): array
    {
        return array_values($account->tokens()->where('expires_at', '>', now())->latest('id')->get()->map(fn (AppToken $t): array => [
            'id' => (int) $t->id,
            'name' => $t->name,
            'last' => ($t->last_used_at ?? $t->created_at)?->setTimezone(Country::zone())->format('j M Y, H:i') ?? '',
            'here' => $here !== null && $t->is($here),
        ])->all());
    }

    public function endPhone(Account $account, int $id): void
    {
        $token = $account->tokens()->findOrFail($id);
        $token->delete();
        $this->events->add($account, 'phone_ended', ['phone' => $token->name]);
    }

    /** Ends every phone and every browser, except the one in use. */
    public function endAllOthers(Account $account, ?AppToken $here, ?Request $browser): void
    {
        $account->tokens()->when($here !== null, fn ($q) => $q->whereKeyNot($here?->id))->delete();
        $account->increment('session_round');
        $browser?->session()->put('session_round', $account->session_round);
        $this->events->add($account, 'all_ended');
    }
}
