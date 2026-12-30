<?php

declare(strict_types=1);

namespace App\MoneyDay;

use App\Bills\Drawer;
use App\Bills\Payment;
use App\Bills\PayWay;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Wards\StayMoney;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What the program knows about the money of one day, beside what somebody read from the card machine and from the bank.
 *
 * @phpstan-type Sums array{cash: int, card: int, bank: int, aid: int, online: int, count: int}
 * @phpstan-type Day array{day: string, sums: Sums, drawers: list<array{person: string, state: string, off: ?int}>, reads: array{card: ?int, bank: ?int}, off: int, waits: list<'drawers'|'card'|'bank'>, print: string}
 */
final readonly class DaySums
{
    /** @return Sums */
    public function sums(string $day): array
    {
        $payments = Payment::query()->where('day', $day)->get();
        // A deposit is money of a patient too. When it pays a bill, it goes out here and in there.
        $deposits = StayMoney::query()->where('day', $day)->get();
        $of = fn (PayWay $w): int => (int) $payments->where('way', $w)->sum('amount_cents') + (int) $deposits->where('way', $w)->sum('amount_cents');

        return ['cash' => $of(PayWay::Cash), 'card' => $of(PayWay::Card), 'bank' => $of(PayWay::BankTransfer), 'aid' => $of(PayWay::MedicalAid), 'online' => $of(PayWay::Online), 'count' => $payments->count() + $deposits->count()];
    }

    /** @return Day */
    public function of(string $day, Country $country): array
    {
        $sums = $this->sums($day);
        $names = StaffMember::query()->pluck('name', 'id');
        $from = Carbon::parse($day, $country->timezone);
        $drawers = Drawer::query()->with(['payments', 'deposits', 'moves'])->where('opened_at', '>=', $from)->where('opened_at', '<', $from->copy()->addDay())->oldest('opened_at')->get();
        $reads = MoneyRead::query()->where('day', $day)->orderBy('id')->get()->toBase()->keyBy('way');
        $read = fn (string $way): ?int => $reads->get($way)?->cents;
        $rows = array_values($drawers->map(fn (Drawer $d): array => ['person' => (string) $names->get($d->staff_member_id), 'state' => $d->state, 'off' => $d->counted_cents === null ? null : $d->counted_cents - ($d->expected_cents ?? $d->expected())])->all());
        // Money of a way that nobody used needs no reading. A zero that is really there, typed by a person, is fine too.
        $used = fn (string $way): bool => $this->used($day, $way);
        $waits = array_keys(array_filter(['drawers' => $drawers->contains(fn (Drawer $d): bool => $d->state !== 'agreed'), 'card' => $used('card') && $read('card') === null, 'bank' => $used('bank') && $read('bank') === null]));
        // A difference in a drawer has its own reason and its own yes. It is shown here, and not asked twice.
        $off = ($read('card') === null ? 0 : abs($read('card') - $sums['card'])) + ($read('bank') === null ? 0 : abs($read('bank') - $sums['bank']));

        return ['day' => $day, 'sums' => $sums, 'drawers' => $rows, 'reads' => ['card' => $read('card'), 'bank' => $read('bank')], 'off' => $off, 'waits' => $waits, 'print' => hash('sha256', json_encode([$day, $sums, $rows, $read('card'), $read('bank')], JSON_THROW_ON_ERROR))];
    }

    /** Also when it adds up to nothing: money in and back. */
    private function used(string $day, string $way): bool
    {
        $as = $way === 'card' ? PayWay::Card : PayWay::BankTransfer;

        return Payment::query()->where(['day' => $day, 'way' => $as])->exists() || StayMoney::query()->where(['day' => $day, 'way' => $as])->exists();
    }

    /**
     * How the last days stand, the newest on top. A day without money needs nobody.
     *
     * @return list<array{day: string, state: 'empty'|'open'|'why'|'closed'|'new', off: ?int, count: int}>
     */
    public function days(Country $country, int $many): array
    {
        $lines = MoneyClose::query()->where('day', '>=', $country->today()->subDays($many)->toDateString())->orderBy('id')->get()->toBase()->groupBy('day');
        $rows = [];

        for ($n = 0; $n < $many; $n++) {
            $day = $country->today()->subDays($n)->toDateString();
            $rows[] = $this->state($this->of($day, $country), $lines->get($day) ?? new Collection);
        }

        return $rows;
    }

    /**
     * @param  Day  $now
     * @param  Collection<int, MoneyClose>  $lines  Of this day, oldest first
     * @return array{day: string, state: 'empty'|'open'|'why'|'closed'|'new', off: ?int, count: int}
     */
    public function state(array $now, Collection $lines): array
    {
        $closed = $lines->where('agrees', true)->last();
        $state = match (true) {
            $closed !== null => $closed->print === $now['print'] ? 'closed' : 'new',
            $now['sums']['count'] === 0 && $now['drawers'] === [] => 'empty',
            $lines->contains('print', $now['print']) => 'why', default => 'open',
        };

        return ['day' => $now['day'], 'state' => $state, 'off' => $now['waits'] === [] ? $now['off'] : null, 'count' => $now['sums']['count']];
    }
}
