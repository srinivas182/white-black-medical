<?php

declare(strict_types=1);

namespace App\Library;

use App\Booking\BookingSettings;
use App\Centres\Centre;
use App\Prices\Service;
use App\Tenancy\CentreContext;
use Illuminate\Support\Facades\DB;
use stdClass;
use Throwable;

/** How many centres have chosen which setting. Only sums leave a centre, and never a small one. */
final readonly class Choices
{
    private const string REST = 'rest';

    public function __construct(private LessonRules $rules, private Lessons $lessons, private CentreContext $context) {}

    /** Once a night, centre by centre. */
    public function run(): int
    {
        [$sums, $n] = [[], 0];

        foreach (Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->whereNull('practice_of')->lazyById(200) as $centre) {
            // Whoever does not see the sums is not counted either.
            if (! $this->lessons->on($centre)) {
                continue;
            }

            try {
                $own = $this->context->run($centre->id, $this->own(...));
            } catch (Throwable $e) {
                report($e);

                continue;
            }

            $n++;

            foreach ($own as $choice => $value) {
                $value === null || $sums["{$centre->country}|{$centre->package}|{$choice}"][$value] = ($sums["{$centre->country}|{$centre->package}|{$choice}"][$value] ?? 0) + 1;
            }
        }

        $rows = [];

        foreach ($sums as $key => $values) {
            [$country, $package, $choice] = explode('|', $key);
            $row = fn (string $value, ?int $centres): array => ['country' => $country, 'package' => $package, 'choice' => $choice, 'value' => $value, 'centres' => $centres, 'counted_at' => now()];
            $big = array_filter($values, fn (int $c): bool => $c >= Library::LEAST);

            foreach ($big as $value => $c) {
                $rows[] = $row((string) $value, $c);
            }

            // That there are others is said, how many is not.
            $big !== [] && count($big) < count($values) && $rows[] = $row(self::REST, null);
        }

        DB::transaction(function () use ($rows): void {
            DB::table('choice_sums')->delete();
            array_map(fn (array $some) => DB::table('choice_sums')->insert($some), array_chunk($rows, 500));
        });

        return $n;
    }

    /** @return array<string, ?int> Inside of one centre */
    public function own(): array
    {
        $b = BookingSettings::current();
        $visit = Service::query()->toBase()->where(['kind' => 'visit', 'offered' => true])->groupBy('minutes')->selectRaw('minutes, count(*) as n')->orderByDesc('n')->orderBy('minutes')->value('minutes');

        // Who does not book online has not chosen the hours either.
        return ['visit' => $visit === null ? null : (int) $visit, 'online' => (int) $b->open, 'lead' => $b->open ? $b->lead_hours : null, 'ahead' => $b->open ? $b->days_ahead : null, 'change' => $b->open ? $b->change_hours : null];
    }

    /** @return list<array<string, mixed>> */
    public function centre(Centre $centre): array
    {
        $own = $this->own();

        return $this->rows($centre->country, $centre->package, fn (string $choice): ?int => $own[$choice] ?? null);
    }

    /** @return list<array{package: string, rows: list<array<string, mixed>>}> */
    public function hq(string $country): array
    {
        return array_values(DB::table('choice_sums')->where('country', $country)->distinct()->orderBy('package')->pluck('package')->map(fn (string $p): array => ['package' => $p, 'rows' => $this->rows($country, $p, fn (): ?int => null)])->all());
    }

    public function counted(): ?string
    {
        return DB::table('choice_sums')->max('counted_at');
    }

    /**
     * @param  callable(string): ?int  $own
     * @return list<array<string, mixed>>
     */
    private function rows(string $country, string $package, callable $own): array
    {
        $sums = DB::table('choice_sums')->where(['country' => $country, 'package' => $package])->get()->groupBy('choice');

        return array_map(fn (string $key, array $c): array => ['key' => $key, ...$c, 'own' => $own($key),
            'values' => array_values(($sums->get($key) ?? collect())->where('value', '<>', self::REST)->sortBy(fn (stdClass $r): int => (int) $r->value)->map(fn (stdClass $r): array => ['value' => (int) $r->value, 'centres' => (int) $r->centres])->all()),
            'rest' => ($sums->get($key) ?? collect())->contains('value', self::REST)], array_keys($this->rules->choices), $this->rules->choices);
    }
}
