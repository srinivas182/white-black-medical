<?php

declare(strict_types=1);

namespace App\Packages;

use App\Access\RoleBook;
use App\Activity\ActivityLog;
use App\Country\Country;
use App\Identity\HqMember;
use App\Prices\Money;
use App\Refusal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** What HQ sells and for how much. Prices are per month with VAT inside. */
final readonly class PriceBook
{
    /** A centre that pays already hears of a new price this many days before. */
    public const int NOTICE_DAYS = 30;

    public function __construct(private RoleBook $book, private ActivityLog $log, private VendorPlan $plan) {}

    /** @return array{cents: int, standard: bool} Standard: the price from packages/domain, which HQ has not changed. */
    public function price(string $item, string $day): array
    {
        $set = DB::table('hq_prices')->where('item', $item)->where('from_day', '<=', $day)->orderByDesc('from_day')->orderByDesc('id')->value('price_cents');
        [$kind, $key] = explode(':', $item, 2);
        $standard = match ($kind) {
            'package' => $this->book->package($key)['price'], 'vendor' => $this->plan->items[$key]['price'], default => $this->book->module($key)['price'] ?? 0
        };

        return $set === null ? ['cents' => $standard, 'standard' => true] : ['cents' => (int) $set, 'standard' => false];
    }

    /** @return ?array{cents: int, from: string} A price that starts later. */
    public function next(string $item, string $day): ?array
    {
        $next = DB::table('hq_prices')->where('item', $item)->where('from_day', '>', $day)->orderBy('from_day')->orderByDesc('id')->first();

        return $next === null ? null : ['cents' => (int) $next->price_cents, 'from' => (string) $next->from_day];
    }

    public function set(string $item, int $cents, string $from, Country $country, HqMember $by): void
    {
        $today = $country->today();
        $this->checkItem($item);
        $earliest = $this->earliest($item, $today);

        if ($from < $earliest->toDateString()) {
            throw new Refusal("Choose {$earliest->format('j M Y')} or later, so everybody who pays hears of it in time.");
        }

        DB::table('hq_prices')->insert(['item' => $item, 'price_cents' => $cents, 'from_day' => $from, 'set_by' => $by->name, 'created_at' => now()]);
        $this->log->hq($by, 'package.price', ['item' => $this->title($item), 'price' => Money::text($cents, $country->sign), 'from' => Carbon::parse($from)->format('j M Y')]);
    }

    /** The first change of a standard price may start today, as long as nobody pays yet. After that centres get notice. */
    public function earliest(string $item, Carbon $today): Carbon
    {
        $nobodyPays = ! DB::table(str_starts_with($item, 'vendor:') ? 'vendor_terms' : 'centre_accounts')->where('billed_from', '<=', $today->toDateString())->exists();

        return $nobodyPays && $this->price($item, $today->toDateString())['standard'] ? $today : $today->copy()->addDays(self::NOTICE_DAYS);
    }

    /** @return list<string> The modules inside a package, next to the base that everybody has. */
    public function modulesOf(string $package): array
    {
        $own = DB::table('hq_package_modules')->where('package', $package)->value('modules');

        return $own === null ? $this->book->package($package)['modules'] : json_decode((string) $own, true, flags: JSON_THROW_ON_ERROR);
    }

    /** @param  list<string>  $modules */
    public function setModules(string $package, array $modules, HqMember $by): void
    {
        $this->book->package($package);

        foreach ($modules as $module) {
            $this->checkModule($module);
        }

        DB::table('hq_package_modules')->upsert(['package' => $package, 'modules' => json_encode($modules, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()], ['package'], ['modules', 'updated_at']);
        $this->log->hq($by, 'package.modules', ['item' => $this->book->packageTitle($package), 'modules' => implode(', ', array_map(fn (string $m): string => $this->title("module:{$m}"), $modules)) ?: 'only the base']);
    }

    /** Only what is built and is not in the base can be sold. */
    public function checkModule(string $key): void
    {
        $module = $this->book->module($key);

        if ($module === null || $module['always'] || ! $module['built']) {
            throw new Refusal('This module cannot be sold yet.');
        }
    }

    public function title(string $item): string
    {
        [$kind, $key] = explode(':', $item, 2);

        return match ($kind) {
            'package' => $this->book->packageTitle($key), 'vendor' => $this->plan->items[$key]['title'] ?? $key, default => $this->book->module($key)['title'] ?? $key
        };
    }

    private function checkItem(string $item): void
    {
        [$kind, $key] = [...explode(':', $item, 2), ''];

        match ($kind) {
            'package' => $this->book->package($key), 'module' => $this->checkModule($key), 'vendor' => isset($this->plan->items[$key]) || throw new Refusal('This cannot be sold.'), default => throw new Refusal('This cannot be sold.')
        };
    }
}
