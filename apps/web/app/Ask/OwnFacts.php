<?php

declare(strict_types=1);

namespace App\Ask;

use App\Access\Ability;
use App\Bills\OpenBills;
use App\Bills\Payment;
use App\Booking\PatientDesk;
use App\Buying\OrderReport;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Identity\Account;
use App\Prices\Money;
use App\Queue\QueueBook;
use App\Shop\VendorMember;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\WardBook;

/**
 * Answers out of the own data of whoever asks: our program counts, and nothing goes to another service.
 * Each one stands behind the same right as the page where the number stands. Numbers only, and no name of a patient.
 *
 * @phpstan-import-type Fact from AskDesk
 */
final readonly class OwnFacts
{
    /** @return list<Fact> Inside the centre only. */
    public function ofCentre(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $money = fn (int $cents): string => Money::text($cents, $country->sign);
        $out = [];
        $add = function (string $question, string $answer, string $words, string $web) use (&$out): void {
            $out[] = compact('question', 'answer', 'words', 'web');
        };

        if ($me->may(Ability::SeeDiary)) {
            $waiting = app(QueueBook::class)->waiting($country);
            $long = (int) $waiting->max(fn ($p): int => $p->visit->arrived_at === null ? 0 : (int) $p->visit->arrived_at->diffInMinutes(now()));
            $add('How many people wait now?', $waiting->isEmpty() ? 'Nobody waits now.' : $this->n($waiting->count(), 'person waits', 'people wait').". The longest: {$long} minutes.", 'queue waiting room patients wait long', '/centre/queue');

            $day = Visit::query()->where('starts_at', '>=', $today)->where('starts_at', '<', $today->copy()->addDay())->get(['id', 'centre_id', 'staff_member_id', 'state', 'starts_at']);
            $good = $day->filter(fn (Visit $v): bool => ! in_array($v->state, [VisitState::Cancelled, VisitState::Missed], true));
            $come = $good->filter(fn (Visit $v): bool => $v->state === VisitState::Booked);
            $add('How many visits are there today?', $good->isEmpty() ? 'No visit is booked for today.' : "{$good->count()} today. {$come->count()} still to come, {$day->where('state', VisitState::Missed)->count()} did not come.", 'appointments bookings today diary how many missed', '/centre/diary');
            $mine = $come->where('staff_member_id', $me->id)->sortBy('starts_at')->first(fn (Visit $v): bool => $v->starts_at->isFuture());
            $good->contains('staff_member_id', $me->id) && $add('When is my next visit?', $mine === null ? 'No more visits for you today.' : "At {$mine->starts_at->copy()->setTimezone($country->timezone)->format('H:i')}.", 'next patient appointment mine my schedule', '/centre/diary');
            $next = Visit::query()->where('state', VisitState::Booked)->where('starts_at', '>=', $today->copy()->addDay())->where('starts_at', '<', $today->copy()->addDays(2))->count();
            $add('How many visits are there tomorrow?', $next === 0 ? 'Nothing is booked for tomorrow yet.' : $this->n($next, 'visit is booked', 'visits are booked').' for tomorrow.', 'appointments bookings tomorrow diary', '/centre/diary');
        }

        if ($me->may(Ability::SeeBills)) {
            $open = OpenBills::query()->selectRaw('coalesce(sum(greatest('.OpenBills::OPEN.', 0)), 0) as cents, count(*) filter (where '.OpenBills::OPEN.' > 0) as n')->first() ?? (object) ['cents' => 0, 'n' => 0];
            $add('What is unpaid?', (int) $open->n === 0 ? 'Every bill is paid.' : $this->n((int) $open->n, 'bill is open', 'bills are open').", {$money((int) $open->cents)} together.", 'open bills owe outstanding debt unpaid money patients', '/centre/bills');
            $add('How much came in today?', $money((int) Payment::query()->where('day', $today->toDateString())->sum('amount_cents')).' so far today.', 'income received paid takings cash money today revenue', '/centre/bills');
        }

        if ($me->may(Ability::SeeBeds) && app(WardBook::class)->on($centre)) {
            $beds = Bed::query()->where('active', true)->get(['id', 'centre_id', 'state']);
            $taken = BedTime::query()->whereNull('until_at')->pluck('bed_id');
            $free = $beds->filter(fn (Bed $b): bool => $b->state === 'open' && ! $taken->contains($b->id))->count();
            $add('How many beds are free?', "{$free} of {$beds->count()} beds are free. {$beds->where('state', 'cleaning')->count()} wait for cleaning.", 'bed ward full space admit cleaning', '/centre/beds');
        }

        return $out;
    }

    /** @return list<Fact> */
    public function ofVendor(VendorMember $me): array
    {
        // Who has only one kind of work sees only that, as in the menu.
        if (in_array($me->role, ['sales-agent', 'returns-officer'], true)) {
            return [];
        }

        $n = app(OrderReport::class)->vendorPage($me, false)['numbers'];
        $money = Money::text($n['month'], Country::of($me->vendor->country)->sign);

        return [
            ['question' => 'Which orders wait for us?', 'answer' => $n['answer'] + $n['send'] === 0 ? 'No order waits for you.' : "{$this->n($n['answer'], 'order waits', 'orders wait')} for your answer, and {$n['send']} for sending.", 'words' => 'new orders answer send packing deliver open', 'web' => '/vendor/orders'],
            ['question' => 'How much did we sell this month?', 'answer' => "{$money} in orders that you said yes to.", 'words' => 'sales sold turnover revenue income month money', 'web' => '/vendor/orders'],
            ['question' => 'What comes back to us?', 'answer' => $n['back'] === 0 ? 'Nothing is on its way back.' : $this->n($n['back'], 'return is open', 'returns are open').'.', 'words' => 'returns broken wrong refund back', 'web' => '/vendor/orders'],
        ];
    }

    /** @return list<Fact> */
    public function ofPatient(Account $account): array
    {
        $next = app(PatientDesk::class)->visits($account)['next'][0] ?? null;

        return [['question' => 'When is my next visit?', 'answer' => $next === null ? 'No visit is booked.' : "{$next['who']}: ".date('j F', (int) strtotime($next['day']))." at {$next['time']}, {$next['centre']}.", 'words' => 'appointment booked doctor time day next', 'web' => '/me/visits']];
    }

    private function n(int $n, string $one, string $many): string
    {
        return "{$n} ".($n === 1 ? $one : $many);
    }
}
