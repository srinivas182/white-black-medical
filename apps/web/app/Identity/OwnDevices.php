<?php

declare(strict_types=1);

namespace App\Identity;

use App\Country\Country;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;

/** Browsers of which somebody said: this is my own. There the password alone is enough for some time. */
final readonly class OwnDevices
{
    private const string COOKIE = 'own_device';

    private const int DAYS_WORK = 30;

    private const int DAYS_PATIENT = 365;

    /** Many accounts can use one device, for example a family. So the cookie is one key, and each account has its own line. */
    public function knows(Request $request, Account $account): bool
    {
        $hash = $this->hash($request, $account);

        return $hash !== null && DB::table('own_devices')->where(['account_id' => $account->id, 'key_hash' => $hash])->where('expires_at', '>', now())->update(['last_used_at' => now()]) === 1;
    }

    public function remember(Request $request, Account $account): void
    {
        $key = $request->cookie(self::COOKIE);
        $key = is_string($key) && preg_match('/^[a-f0-9]{64}$/', $key) === 1 ? $key : bin2hex(random_bytes(32));
        $days = self::works($account) ? self::DAYS_WORK : self::DAYS_PATIENT;
        DB::table('own_devices')->upsert(['id' => (string) str()->uuid7(), 'account_id' => $account->id, 'key_hash' => self::mix($key, $account), 'name' => self::name($request), 'last_used_at' => now(), 'expires_at' => now()->addDays($days), 'created_at' => now()], ['key_hash'], ['name', 'last_used_at', 'expires_at']);
        Cookie::queue(Cookie::make(self::COOKIE, $key, self::DAYS_PATIENT * 1440, httpOnly: true, sameSite: 'lax'));
    }

    /** @return list<array{id: string, name: string, last: string, here: bool}> */
    public function list(Request $request, Account $account): array
    {
        $here = $this->hash($request, $account);

        return array_values(DB::table('own_devices')->where('account_id', $account->id)->where('expires_at', '>', now())->orderByDesc('last_used_at')->limit(30)->get()
            ->map(fn (object $d): array => ['id' => (string) $d->id, 'name' => (string) $d->name, 'last' => Carbon::parse($d->last_used_at)->setTimezone(Country::zone())->format('j M Y'), 'here' => $d->key_hash === $here])->all());
    }

    public function forget(Account $account, ?string $id = null): void
    {
        DB::table('own_devices')->where('account_id', $account->id)->when($id !== null, fn ($q) => $q->where('id', $id))->delete();
    }

    /** Does this person work anywhere? Then one proof is not enough. */
    public static function works(Account $account): bool
    {
        return HqMember::query()->where('account_id', $account->id)->exists() || array_any(['workplaces', 'vendor_members', 'crew_members', 'employer_doors', 'ambulance_people', 'partner_people'], fn (string $table): bool => DB::table($table)->where('account_id', $account->id)->exists());
    }

    /** For a list that a person reads: "Chrome on Windows". */
    public static function name(Request $request): string
    {
        $agent = (string) $request->userAgent();
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge', str_contains($agent, 'OPR/') => 'Opera', str_contains($agent, 'SamsungBrowser') => 'Samsung browser', str_contains($agent, 'Firefox/') => 'Firefox', str_contains($agent, 'Chrome/') => 'Chrome', str_contains($agent, 'Safari/') => 'Safari', default => 'A browser'
        };
        $system = match (true) {
            str_contains($agent, 'iPhone') => ' on an iPhone', str_contains($agent, 'iPad') => ' on an iPad', str_contains($agent, 'Android') => ' on Android', str_contains($agent, 'Windows') => ' on Windows', str_contains($agent, 'Mac OS') => ' on a Mac', str_contains($agent, 'Linux') => ' on Linux', default => ''
        };

        return $browser.$system;
    }

    private function hash(Request $request, Account $account): ?string
    {
        $key = $request->cookie(self::COOKIE);

        return is_string($key) && $key !== '' ? self::mix($key, $account) : null;
    }

    private static function mix(string $key, Account $account): string
    {
        return hash('sha256', "{$key}:{$account->id}");
    }
}
