<?php

declare(strict_types=1);

namespace App\Hosting;

use App\Access\RoleBook;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Country\Country;
use App\Identity\HqMember;
use App\Packages\PriceBook;
use App\Prices\Money;
use App\Refusal;
use App\Reports\ReportRules;
use App\Watch\Eyes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** How full is this cell, when does the next one have to stand, and what does one centre cost? */
final readonly class RoomReport
{
    public function __construct(private HostingRules $rules, private JobTimes $jobs, private RoleBook $roles, private PriceBook $prices, private ReportRules $shield, private ActivityLog $log) {}

    /** @return array<string, mixed> */
    public function page(bool $sets): array
    {
        $numbers = $this->numbers();
        $size = CellSize::query()->orderByDesc('day')->first();
        $jobs = $this->jobs->rows();
        $limits = $this->limits($numbers, $size, $jobs);
        $room = $this->fits($limits);
        $used = Eyes::used();
        $perWeek = $this->perWeek();

        return [
            'cell' => config()->string('platform.cell'), 'used' => $used, 'fits' => $room, 'perWeek' => $perWeek, 'full' => $this->rules->full, 'splitWeeks' => $this->rules->splitWeeks,
            'weeksLeft' => self::weeksLeft($used, $room, $perWeek), 'limits' => $limits, 'jobs' => $jobs, 'sets' => $sets,
            'numbers' => array_values(array_map(fn (array $n): array => [...$n, 'value' => $numbers[$n['key']]->value ?? null, 'source' => (string) ($numbers[$n['key']]->source ?? ''), 'by' => (string) ($numbers[$n['key']]->by ?? ''), 'on' => isset($numbers[$n['key']]) ? $this->day((string) $numbers[$n['key']]->created_at) : null], $this->rules->numbers)),
            'size' => $size === null ? null : ['day' => $size->day, 'centres' => $size->centres, 'database' => $size->database_bytes, 'files' => $size->file_bytes, 'messages' => $size->messages, 'tables' => $size->tables],
            'days' => $this->days(), 'cost' => $size === null || $size->centres < 1 ? null : $this->cost($numbers, $size, $room),
        ];
    }

    /** @return array{used: int, fits: int, weeksLeft: ?int} The same as on the page. For the person on call and for the other cells */
    public function soon(): array
    {
        $size = CellSize::query()->orderByDesc('day')->first();
        $fits = $this->fits($this->limits($this->numbers(), $size, $this->jobs->rows()));

        return ['used' => $used = Eyes::used(), 'fits' => $fits, 'weeksLeft' => self::weeksLeft($used, $fits, $this->perWeek())];
    }

    /** @return array{fits: int, centres: int, fixed: float, use: ?float, income: ?int, missing: list<string>, perWeek: float} What growth is counted from. Use is null as long as nothing was measured */
    public function model(): array
    {
        $size = CellSize::query()->orderByDesc('day')->first();
        $numbers = $this->numbers();
        $soon = $this->soon();
        $money = array_filter($this->rules->numbers, fn (array $n): bool => $n['kind'] === 'money');
        $sum = $size === null || $size->centres < 1 ? null : new CellCost(array_map(fn (array $n): ?int => $numbers[$n['key']]->value ?? null, $money), $size->packages, $size->database_bytes, (int) $size->file_bytes, $size->messages);
        $income = $this->income();

        return ['fits' => max(1, $soon['fits']), 'centres' => $size->centres ?? 0, 'fixed' => $sum?->month()['fixed'] ?? 0.0, 'use' => $sum?->use(), 'perWeek' => $this->perWeek(),
            'income' => $income === [] ? null : (int) round(array_sum(array_map(fn (array $i): float => $i['cents'] * $i['n'], $income)) / array_sum(array_column($income, 'n'))),
            'missing' => array_values(array_map(fn (array $n): string => $n['title'], array_filter($money, fn (array $n): bool => ! isset($numbers[$n['key']]))))];
    }

    /** @return array{month: ?int, complete: bool, losing: list<string>} What this cell costs as counted, and packages that cost more than they bring */
    public function counted(): array
    {
        $size = CellSize::query()->orderByDesc('day')->first();

        if ($size === null || $size->centres < 1) {
            return ['month' => null, 'complete' => false, 'losing' => []];
        }

        /** @var array{month: array{total: int}, missing: list<string>, packages: list<array{title: string, cost: ?int, income: ?int}>} $cost */
        $cost = $this->cost($this->numbers(), $size, $size->centres);

        return ['month' => $cost['month']['total'], 'complete' => $cost['missing'] === [], 'losing' => array_column(array_filter($cost['packages'], fn (array $p): bool => $p['cost'] !== null && $p['income'] !== null && $p['cost'] > $p['income']), 'title')];
    }

    /** @param  list<array{fits: ?int}>  $limits */
    private function fits(array $limits): int
    {
        $fits = array_filter(array_column($limits, 'fits'), is_int(...));

        return $fits === [] ? config()->integer('platform.cell_room') : min($fits);
    }

    private static function weeksLeft(int $used, int $fits, float $perWeek): ?int
    {
        return $used >= $fits ? 0 : ($perWeek <= 0 ? null : (int) floor(($fits - $used) / $perWeek));
    }

    /** A new number stands beside the old one, so that a year later somebody still knows what it was. */
    public function set(string $key, ?int $value, string $source, HqMember $by): void
    {
        $n = $this->rules->numbers[$key] ?? throw new Refusal('There is no such number.');
        $value === null && ! isset($this->numbers()[$key]) && throw new Refusal('It is empty already.');
        DB::table('hosting_numbers')->insert(['key' => $key, 'value' => $value, 'source' => $source, 'by' => $by->name, 'created_at' => now()]);
        $this->log->hq($by, 'hosting.number', ['item' => $n['title'], 'value' => $value === null ? 'empty' : ($n['kind'] === 'money' ? Money::text($value) : (string) $value)]);
    }

    /** @return array<string, object{key: string, value: int, source: string, by: string, created_at: string}> */
    private function numbers(): array
    {
        /** @var array<string, object{key: string, value: int, source: string, by: string, created_at: string}> */
        return DB::table('hosting_numbers')->whereIn('id', DB::table('hosting_numbers')->groupBy('key')->selectRaw('max(id)'))->whereNotNull('value')->get()->keyBy('key')->all();
    }

    /**
     * Each limit by itself. The lowest one decides how many centres fit in.
     * It counts on: twice as many centres need twice as much. That is a guess, and the page says so.
     *
     * @param  array<string, object{key: string, value: int, source: string, by: string, created_at: string}>  $numbers
     * @param  list<array{job: string, every: int, longest: int, usual: int, runs: int, failed: int, share: ?int}>  $jobs
     * @return list<array{key: string, title: string, todo: string, now: ?float, most: ?float, share: ?int, fits: ?int, about: string}>
     */
    private function limits(array $numbers, ?CellSize $size, array $jobs): array
    {
        $used = Eyes::used();
        $lines = DB::selectOne("select (select count(*) from pg_stat_activity)::int as used, current_setting('max_connections')::int as most");
        $busiest = (int) DB::table('watch_minutes')->where('minute', '>=', now()->subDays($this->rules->busyDays))->max('pages');
        $job = collect($jobs)->first(fn (array $j): bool => $j['every'] > 0 && $j['every'] <= $this->rules->often);
        $found = [
            'centres' => [(float) $used, (float) config()->integer('platform.cell_room'), ''],
            'pages' => [round($busiest / 60, 2), isset($numbers['pages']) ? (float) $numbers['pages']->value : null, 'Pages a second'],
            'disk' => [$size === null ? null : round($size->database_bytes / CellCost::GB, 2), isset($numbers['disk_gb']) ? (float) $numbers['disk_gb']->value : null, 'GB'],
            'jobs' => [$job === null ? null : round($job['longest'] / 1000, 1), $job === null ? null : $job['every'] * 60 * $this->rules->jobShare / 100, $job === null ? '' : "Seconds, {$job['job']}"],
            'lines' => [(float) $lines->used, (float) $lines->most, 'Now'],
        ];
        $rows = [];

        foreach ($found as $key => [$now, $most, $about]) {
            $share = $now === null || $most === null || $most <= 0 ? null : (int) ceil(100 * $now / $most);
            // Lines depend on the servers and not on the centres. And a few centres say nothing about many.
            $counts = $key === 'centres' || ($key !== 'lines' && ($key === 'disk' ? (int) $size?->centres : $used) >= $this->shield->number('hqCentres') && $now > 0);
            // The space was measured last night, with the centres of that moment.
            $of = $key === 'disk' ? (int) $size?->centres : $used;
            $rows[] = ['key' => $key, ...$this->rules->limits[$key], 'now' => $now, 'most' => $most, 'share' => $share, 'fits' => $share === null || ! $counts ? null : (int) ($key === 'centres' ? $most : floor($of * $most * $this->rules->full / 100 / $now)), 'about' => $about];
        }

        return $rows;
    }

    /** New centres in a week, over the last twelve. */
    private function perWeek(): float
    {
        return round(Centre::query()->where('cell', config()->string('platform.cell'))->whereNull('practice_of')->where('status', '<>', 'retired')->where('created_at', '>=', now()->subWeeks(12))->count() / 12, 1);
    }

    /** @return array{labels: list<string>, database: list<float>, centres: list<int>} */
    private function days(): array
    {
        $rows = CellSize::query()->where('day', '>', Country::here()->today()->subDays(60)->toDateString())->orderBy('day')->get()->toBase();

        return ['labels' => array_values($rows->map(fn (CellSize $r): string => Carbon::parse($r->day)->format('j M'))->all()), 'database' => array_values($rows->map(fn (CellSize $r): float => round($r->database_bytes / CellCost::GB, 2))->all()), 'centres' => array_values($rows->map(fn (CellSize $r): int => $r->centres)->all())];
    }

    /**
     * @param  array<string, object{key: string, value: int, source: string, by: string, created_at: string}>  $numbers
     * @return array<string, mixed>
     */
    private function cost(array $numbers, CellSize $size, int $room): array
    {
        $money = array_filter($this->rules->numbers, fn (array $n): bool => $n['kind'] === 'money');
        $packages = $size->packages;
        $sum = new CellCost(array_map(fn (array $n): ?int => $numbers[$n['key']]->value ?? null, $money), $packages, $size->database_bytes, (int) $size->file_bytes, $size->messages);
        $income = $this->income();
        $all = $income === [] ? null : array_sum(array_map(fn (array $i): float => $i['cents'] * $i['n'], $income)) / array_sum(array_column($income, 'n'));

        return [
            'centres' => $sum->centres(), 'fullWith' => max($room, $sum->centres()), 'month' => array_map(fn (float $c): int => (int) round($c), $sum->month()), 'perCentre' => (int) round($sum->perCentre($sum->centres())), 'whenFull' => (int) round($sum->perCentre(max($room, $sum->centres()))), 'use' => (int) round($sum->use()),
            // An empty price counts as nothing, so the sum is too low and the page has to say it.
            'missing' => array_values(array_map(fn (array $n): string => $n['title'], array_filter($money, fn (array $n): bool => ! isset($numbers[$n['key']])))), 'income' => $all === null ? null : (int) round($all), 'breakEven' => $all === null ? null : $sum->breakEven($all),
            'packages' => array_map(function (array $l) use ($packages, $income): array {
                $few = $l['centres'] < $this->shield->number('hqCentres');

                return ['title' => $this->roles->packageTitle($l['package']), 'centres' => $l['centres'], 'price' => $this->prices->price("package:{$l['package']}", Country::here()->today()->toDateString())['cents'], 'per' => $this->roles->package($l['package'])['per'],
                    // The size of one or two centres is their own business.
                    'cost' => $few ? null : (int) round($l['cost']), 'patients' => $few ? null : intdiv($packages[$l['package']]['patients'], $l['centres']), 'income' => isset($income[$l['package']]) ? (int) round($income[$l['package']]['cents']) : null];
            }, $sum->byPackage()),
        ];
    }

    /** @return array<string, array{cents: float, n: int}> What one centre of a package paid last month, without VAT */
    private function income(): array
    {
        $month = Country::here()->today()->startOfMonth()->subMonthNoOverflow()->toDateString();

        return DB::table('hq_invoices as i')->join('centres as c', 'c.id', '=', 'i.for_centre_id')->where('i.month', $month)->whereNull('i.corrects_id')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('hq_invoices as x')->whereColumn('x.corrects_id', 'i.id'))
            ->groupBy('c.package')->selectRaw('c.package, avg(i.total_cents - i.vat_cents) as cents, count(*) as n')->get()->mapWithKeys(fn (object $r): array => [(string) $r->package => ['cents' => (float) $r->cents, 'n' => (int) $r->n]])->all();
    }

    private function day(string $at): string
    {
        return Carbon::parse($at)->setTimezone(Country::zone())->toDateString();
    }
}
