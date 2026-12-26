<?php

declare(strict_types=1);

namespace App\Apps;

use App\Identity\AppToken;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Our three phone apps: the oldest version that still works, where to get a new one, and how to reach us. HQ sets it. */
final readonly class AppRules
{
    public const array APPS = ['patient' => 'Patient app', 'care' => 'Care app', 'delivery' => 'Delivery app'];

    /** Two or three numbers with points, as both stores want them. */
    public const string VERSION = '/^[0-9]{1,4}(\.[0-9]{1,4}){1,2}$/';

    /** @return ?array{0: string, 1: string} App and version, or null: an app from before this, or not an app */
    public static function read(?string $header): ?array
    {
        [$app, $version] = [...explode('/', (string) $header, 2), ''];

        return isset(self::APPS[$app]) && preg_match(self::VERSION, $version) === 1 ? [$app, $version] : null;
    }

    /** @return ?array{ios: string, android: string} Where the new one is. Null: this version works */
    public function tooOld(string $app, string $version): ?array
    {
        $rule = DB::table('app_rules')->where('app', $app)->first();

        return $rule === null || version_compare($version, $rule->oldest, '>=') ? null : ['ios' => (string) $rule->ios_link, 'android' => (string) $rule->android_link];
    }

    /** @param  list<string>  $apps */
    public function areLinked(array $apps): bool
    {
        return DB::table('app_rules')->whereIn('app', $apps)->where('ios_link', '<>', '')->where('android_link', '<>', '')->count() === count($apps);
    }

    /** @return array{ios: string, android: string} */
    public function links(string $app): array
    {
        $rule = DB::table('app_rules')->where('app', $app)->first(['ios_link', 'android_link']);

        return ['ios' => (string) $rule?->ios_link, 'android' => (string) $rule?->android_link];
    }

    /** @return array{email: string, phone: string} */
    public function contact(): array
    {
        $found = DB::table('app_contact')->where('id', 1)->first(['email', 'phone']);

        return ['email' => (string) $found?->email, 'phone' => (string) $found?->phone];
    }

    /** @return list<array<string, mixed>> For HQ: each app, its rule, and which versions people have */
    public function overview(): array
    {
        $rules = DB::table('app_rules')->get()->keyBy('app');
        $used = AppToken::query()->toBase()->whereNotNull('app')->where('expires_at', '>', now())->where('last_used_at', '>', now()->subDays(30))->groupBy('app', 'app_version')->selectRaw('app, app_version, count(*) as n')->get()->groupBy('app');
        $told = DB::table('push_phones')->groupBy('app')->selectRaw('app, count(*) as n')->pluck('n', 'app');

        return array_map(function (string $app, string $title) use ($rules, $used, $told): array {
            $rule = $rules[$app];
            $versions = ($used->get($app) ?? collect())->map(fn (stdClass $r): array => ['name' => (string) $r->app_version, 'value' => (int) $r->n, 'old' => version_compare((string) $r->app_version, $rule->oldest, '<')])->all();
            usort($versions, fn (array $a, array $b): int => version_compare($b['name'], $a['name']));

            return ['app' => $app, 'title' => $title, 'oldest' => $rule->oldest, 'ios' => $rule->ios_link, 'android' => $rule->android_link, 'by' => $rule->changed_by, 'versions' => $versions, 'told' => (int) ($told[$app] ?? 0)];
        }, array_keys(self::APPS), self::APPS);
    }

    public function set(string $app, string $oldest, string $ios, string $android, string $by): void
    {
        DB::table('app_rules')->where('app', $app)->update(['oldest' => $oldest, 'ios_link' => $ios, 'android_link' => $android, 'changed_by' => $by, 'updated_at' => now()]);
    }

    public function reach(string $email, string $phone): void
    {
        DB::table('app_contact')->where('id', 1)->update(['email' => $email, 'phone' => $phone]);
    }
}
