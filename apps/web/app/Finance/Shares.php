<?php

declare(strict_types=1);

namespace App\Finance;

use App\Bills\Bill;
use App\Bills\BillLine;
use App\Bills\Payment;
use App\Country\Country;
use App\Prices\Money;
use App\Prices\Service;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Works out the share of a doctor. The terms of the day of the bill count, for the bill, its payments and its credit note.
 * So a change of the terms never counts anything twice, or not at all. VAT is taken off first: it is not income.
 *
 * @phpstan-type Row array{number: int, day: string, what: string, base: int, share: int, credit: bool}
 * @phpstan-type Body array{terms: list<string>, lines: list<Row>, extras: list<array{words: string, cents: int}>, base: int, shares: int, fixed: int, extra: int, total: int, vat: bool}
 */
final class Shares
{
    /** @var ?Collection<string, Collection<int, ShareTerm>> */
    private ?Collection $terms = null;

    /** @var ?array<string, string> */
    private ?array $services = null;

    public function forget(): void
    {
        $this->terms = null;
    }

    public function termsOn(string $staff, string $day): ?ShareTerm
    {
        return $this->termsOf($staff)->last(fn (ShareTerm $t): bool => $t->from_on <= $day);
    }

    /** @return Collection<int, ShareTerm> The oldest first. Of two for the same day the later one counts. */
    public function termsOf(string $staff): Collection
    {
        return $this->allTerms()->get($staff) ?? new Collection;
    }

    /** @return list<string> Everybody who has terms */
    public function people(): array
    {
        return array_values($this->allTerms()->keys()->all());
    }

    /** @return Body */
    public function month(string $staff, string $month, Country $country): array
    {
        $end = Carbon::parse($month)->endOfMonth()->toDateString();
        [$billed, $vat] = $this->billed($staff, $month, $end);
        [$paid, $vatPaid] = $this->paid($staff, $month, $end);
        $lines = [...$billed, ...$paid];
        usort($lines, fn (array $a, array $b): int => [$a['day'], $a['number'], $a['what']] <=> [$b['day'], $b['number'], $b['what']]);
        $extras = array_map(fn (ShareExtra $e): array => ['words' => $e->body['words'], 'cents' => $e->body['cents']], self::extras($staff, $month));
        [$fixed, $terms] = $this->fixed($staff, $month, $country);
        $shares = (int) array_sum(array_column($lines, 'share'));
        $extra = (int) array_sum(array_column($extras, 'cents'));

        return ['terms' => $terms, 'lines' => $lines, 'extras' => $extras, 'base' => (int) array_sum(array_column($lines, 'base')), 'shares' => $shares, 'fixed' => $fixed, 'extra' => $extra, 'total' => $shares + $fixed + $extra, 'vat' => $vat || $vatPaid];
    }

    /** @return list<ShareExtra> Without the ones that were taken back */
    public static function extras(string $staff, string $month): array
    {
        $all = ShareExtra::query()->where(['staff_member_id' => $staff, 'month' => $month])->orderBy('created_at')->get();
        $gone = $all->pluck('undoes_id')->filter();

        return array_values($all->filter(fn (ShareExtra $e): bool => $e->undoes_id === null && ! $gone->contains($e->id))->all());
    }

    public function say(ShareTerm $t, Country $country): string
    {
        $names = $this->services ??= Service::query()->get()->mapWithKeys(fn (Service $s): array => [$s->id => $s->name])->all();
        $rate = fn (array $r): string => isset($r['cents']) ? Money::text($r['cents'], $country->sign).' each time' : self::percent($r['points'] ?? 0);
        $own = array_map(fn (string $id, array $r): string => ($names[$id] ?? 'A service').': '.$rate($r), array_keys($t->terms['services']), $t->terms['services']);
        $fixed = $t->terms['fixed'];

        return implode('. ', [
            self::percent($t->terms['points']).' of what was '.$t->terms['basis'].', from '.Carbon::parse($t->from_on)->format('j M Y'),
            ...$own, ...($fixed === 0 ? [] : [($fixed > 0 ? 'Plus ' : 'Less ').Money::text(abs($fixed), $country->sign).' each month'.($fixed > 0 ? '' : ' for rooms and help')]),
        ]).'.';
    }

    public static function percent(int $points): string
    {
        return rtrim(rtrim(number_format($points / 100, 2, ',', ''), '0'), ',').'%';
    }

    /** @return Collection<string, Collection<int, ShareTerm>> */
    private function allTerms(): Collection
    {
        /** @var Collection<string, Collection<int, ShareTerm>> */
        return $this->terms ??= ShareTerm::query()->orderBy('from_on')->orderBy('created_at')->orderBy('id')->get()->toBase()->groupBy('staff_member_id');
    }

    /** @return array{0: list<Row>, 1: bool} Bills and credit notes of this month */
    private function billed(string $staff, string $from, string $to): array
    {
        [$rows, $vat] = [[], false];
        $bills = Bill::query()->with('lines')->where('staff_member_id', $staff)->whereBetween('day', [$from, $to])->get();
        $first = Bill::query()->whereIn('id', $bills->pluck('corrects_id')->filter())->pluck('day', 'id');

        foreach ($bills as $bill) {
            $terms = $this->termsOn($staff, $bill->corrects_id === null ? $bill->day : (string) $first[$bill->corrects_id])?->terms;

            if ($terms === null || $terms['basis'] !== 'billed') {
                continue;
            }

            foreach ($bill->lines as $l) {
                $base = $l->amount_cents - $l->vat_cents;
                $vat = $vat || $l->vat_cents !== 0;
                $rows[] = ['number' => $bill->number, 'day' => $bill->day, 'what' => self::what($l), 'base' => $base, 'share' => ShareMath::part($base, self::rate($terms, $l), $l->quantity), 'credit' => $bill->corrects_id !== null];
            }
        }

        return [$rows, $vat];
    }

    /** @return array{0: list<Row>, 1: bool} Money that came in or went back in this month */
    private function paid(string $staff, string $from, string $to): array
    {
        [$rows, $vat] = [[], false];
        $ids = Payment::query()->whereBetween('day', [$from, $to])->distinct()->pluck('bill_id');
        $bills = $ids->chunk(1000)->flatMap(fn (Collection $some) => Bill::query()->with(['lines', 'payments'])->where('staff_member_id', $staff)->whereKey($some)->get());

        foreach ($bills as $bill) {
            $terms = $this->termsOn($staff, $bill->day)?->terms;

            if ($terms === null || $terms['basis'] !== 'paid') {
                continue;
            }

            $base = $bill->total_cents - $bill->vat_cents;
            $share = (int) $bill->lines->sum(fn (BillLine $l): int => ShareMath::part($l->amount_cents - $l->vat_cents, self::rate($terms, $l), $l->quantity));
            $what = $bill->lines->map(self::what(...));
            $name = $what->first().($what->count() > 1 ? ' and '.($what->count() - 1).' more' : '');
            $vat = $vat || $bill->vat_cents !== 0;
            $come = 0;

            foreach ($bill->payments as $p) {
                [$before, $come] = [$come, $come + $p->amount_cents];

                if ($p->day < $from || $p->day > $to) {
                    continue;
                }

                $step = fn (int $value): int => ShareMath::reached($value, $come, $bill->total_cents) - ShareMath::reached($value, $before, $bill->total_cents);
                $rows[] = ['number' => $bill->number, 'day' => $p->day, 'what' => $name, 'base' => $step($base), 'share' => $step($share), 'credit' => $p->amount_cents < 0];
            }
        }

        return [$rows, $vat];
    }

    /** @return array{0: int, 1: list<string>} The fixed amount, by days when the terms changed in the month */
    private function fixed(string $staff, string $month, Country $country): array
    {
        $first = Carbon::parse($month);
        $days = [];
        $terms = [];

        for ($i = 0; $i < $first->daysInMonth; $i++) {
            $t = $this->termsOn($staff, $first->copy()->addDays($i)->toDateString());

            if ($t !== null) {
                $days[$t->id] = ($days[$t->id] ?? 0) + 1;
                $terms[$t->id] = $t;
            }
        }

        $sum = array_sum(array_map(fn (ShareTerm $t): int => ShareMath::days($t->terms['fixed'], $days[$t->id], $first->daysInMonth), $terms));

        return [$sum, array_values(array_map(fn (ShareTerm $t): string => $this->say($t, $country), $terms))];
    }

    /**
     * @param  array{points: int, services: array<string, array{points?: int, cents?: int}>, ...}  $terms
     * @return array{points?: int, cents?: int}
     */
    private static function rate(array $terms, BillLine $l): array
    {
        return $terms['services'][$l->service_id] ?? ['points' => $terms['points']];
    }

    private static function what(BillLine $l): string
    {
        return $l->name.(abs($l->quantity) > 1 ? ' × '.abs($l->quantity) : '');
    }
}
