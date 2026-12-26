<?php

declare(strict_types=1);

namespace App\Booking;

use App\Centres\Centre;
use App\Country\Country;
use App\Diary\Visit;
use App\Identity\Account;
use App\Messages\CentreMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * How far people come when they book. Only how many, never who: the memory that counts nobody twice holds a mark, not a name,
 * and forgets it after a day.
 */
final readonly class BookingWatch
{
    /** Back this many days, because a visit of last week can still be marked as missed. */
    private const int LOOK_BACK = 14;

    /** One person counts once a day for each step, however often the page is opened. */
    public function seen(Account $account, Centre $centre, string $step): void
    {
        $day = $this->today($centre);
        Cache::add('booking-seen:'.hash_hmac('sha256', "{$account->id}|{$centre->id}|{$day}|{$step}", config()->string('app.key')), true, 86_400) && $this->count($centre, $step);
    }

    public function count(Centre $centre, string $step): void
    {
        DB::statement('insert into booking_counts (for_centre_id, day, step, n) values (?, ?, ?, 1) on conflict (for_centre_id, day, step) do update set n = booking_counts.n + 1', [$centre->id, $this->today($centre), $step]);
    }

    /** Called each hour inside a new centre: what became of the visits, and messages that did not go out. */
    public function look(Centre $centre): void
    {
        $zone = Country::of($centre->country)->timezone;
        $from = Carbon::now($zone)->startOfDay()->subDays(self::LOOK_BACK - 1);
        $day = "to_char(%s at time zone ?, 'YYYY-MM-DD') as day";
        $visits = Visit::query()->toBase()->whereNotNull('link_id')->where('starts_at', '>=', $from->copy()->utc())->where('starts_at', '<', now())
            ->selectRaw(sprintf($day, 'starts_at').", count(*) filter (where state in ('arrived', 'inside', 'done')) as came, count(*) filter (where state = 'missed') as missed", [$zone])->groupByRaw('1')->get();
        $unsent = CentreMessage::query()->toBase()->where('state', 'failed')->where('created_at', '>=', $from->copy()->utc())->selectRaw(sprintf($day, 'created_at').', count(*) as unsent', [$zone])->groupByRaw('1')->get();
        $rows = [];

        foreach ([['came', $visits], ['missed', $visits], ['unsent', $unsent]] as [$step, $found]) {
            foreach ($found as $r) {
                $rows[] = ['for_centre_id' => $centre->id, 'day' => $r->day, 'step' => $step, 'n' => (int) $r->{$step}];
            }
        }

        // Written anew each time, so a visit that is corrected is corrected here too.
        DB::table('booking_counts')->where('for_centre_id', $centre->id)->whereIn('step', ['came', 'missed', 'unsent'])->where('day', '>=', $from->toDateString())->delete();
        DB::table('booking_counts')->insert(array_values(array_filter($rows, fn (array $r): bool => $r['n'] > 0)));
    }

    /** Bookings that broke on our side, in all centres. */
    public function failures(int $days): int
    {
        return (int) DB::table('booking_counts')->where('step', 'failed')->where('day', '>', Country::of(config()->string('platform.country'))->today()->subDays($days)->toDateString())->sum('n');
    }

    private function today(Centre $centre): string
    {
        return Country::of($centre->country)->today()->toDateString();
    }
}
