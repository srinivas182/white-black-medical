<?php

declare(strict_types=1);

namespace App\Packages;

use App\Access\RoleBook;
use App\Activity\ActivityLog;
use App\Identity\HqMember;
use App\Refusal;
use Illuminate\Support\Facades\DB;

/** What a customer reads about a package: for whom it is, and what is inside. HQ can change it, the standard stands in packages/domain/packages.json. */
final readonly class PackageWords
{
    public const int MOST = 8;

    public function __construct(private RoleBook $book, private PriceBook $prices, private ActivityLog $log) {}

    /** @return array{for: string, gets: list<string>, standard: bool} */
    public function of(string $package): array
    {
        $own = DB::table('hq_package_words')->where('package', $package)->first();

        if ($own !== null) {
            /** @var list<string> $gets */
            $gets = json_decode((string) $own->gets, true, flags: JSON_THROW_ON_ERROR);

            return ['for' => (string) $own->for, 'gets' => $gets, 'standard' => false];
        }

        $p = $this->book->package($package);

        return ['for' => $p['for'], 'gets' => $p['gets'], 'standard' => true];
    }

    /** @param  list<string>  $gets */
    public function set(string $package, string $for, array $gets, HqMember $by): void
    {
        $title = $this->book->packageTitle($package);
        $gets = array_values(array_filter(array_map(trim(...), $gets), fn (string $g): bool => $g !== ''));

        if (trim($for) === '' || $gets === [] || count($gets) > self::MOST) {
            throw new Refusal('Say for whom it is, and 1 to '.self::MOST.' things that are inside.');
        }

        DB::table('hq_package_words')->upsert(['package' => $package, 'for' => trim($for), 'gets' => json_encode($gets, JSON_THROW_ON_ERROR), 'by' => $by->name, 'created_at' => now(), 'updated_at' => now()], ['package'], ['for', 'gets', 'by', 'updated_at']);
        $this->log->hq($by, 'package.words', ['item' => $title]);
    }

    public function standard(string $package, HqMember $by): void
    {
        DB::table('hq_package_words')->where('package', $package)->delete() > 0 && $this->log->hq($by, 'package.words', ['item' => $this->book->packageTitle($package)]);
    }

    /** @return list<array{key: string, title: string, for: string, gets: list<string>, per: string, cents: int}> */
    public function all(string $day): array
    {
        return array_map(fn (array $p): array => ['key' => $p['key'], 'title' => $p['title'], 'for' => ($w = $this->of($p['key']))['for'], 'gets' => $w['gets'], 'per' => $p['per'], 'cents' => $this->prices->price("package:{$p['key']}", $day)['cents']], $this->book->packages());
    }

    /** @return list<array{key: string, title: string, cents: ?int}> Without a price: it is not built yet. */
    public function extras(string $day): array
    {
        return array_values(array_map(fn (array $m): array => ['key' => $m['key'], 'title' => $m['title'], 'cents' => $m['built'] ? $this->prices->price("module:{$m['key']}", $day)['cents'] : null], array_filter($this->book->modules(), fn (array $m): bool => ! $m['always'] && $m['key'] !== 'store')));
    }
}
