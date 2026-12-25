<?php

declare(strict_types=1);

namespace App\Queue;

use App\Centres\Centre;
use App\Country\Country;
use App\Diary\Diary;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Refusal;

/** What a patient sees of the queue, and check-in on the own phone. */
final readonly class PatientQueue
{
    private const int EARLY_MINUTES = 90;

    public function __construct(private QueueBook $book, private Diary $diary, private QueueReport $report, private CheckInCode $code) {}

    /**
     * May the patient check in now? Null: not on this day, or the centre has no queue.
     *
     * @return 'now'|'early'|'late'|'desk'|null
     */
    public function checkIn(Visit $visit, Centre $centre): ?string
    {
        $zone = Country::of($centre->country)->timezone;

        if ($visit->state !== VisitState::Booked || $visit->service->kind === 'video' || ! $this->book->isOpen() || ! $visit->starts_at->copy()->setTimezone($zone)->isSameDay(now($zone))) {
            return null;
        }

        return match (true) {
            $visit->patient->unchecked => 'desk',
            now()->gt($visit->starts_at->copy()->addMinutes(QueueBook::GRACE_MINUTES)) => 'late',
            now()->lt($visit->starts_at->copy()->subMinutes(self::EARLY_MINUTES)) => 'early',
            default => 'now',
        };
    }

    public function arrive(Visit $visit, string $code, Centre $centre): void
    {
        $answer = $this->checkIn($visit, $centre);

        if ($answer !== 'now') {
            throw new Refusal(match ($answer) {
                'desk' => 'Please go to the desk with your ID. They look at it once.',
                'late' => 'You are a little late. Please go to the desk.',
                'early' => 'You can check in from 90 minutes before your visit.',
                default => 'You cannot check in for this visit here. Please go to the desk.',
            });
        }

        if (! $this->code->fits($centre, $code)) {
            throw new Refusal('This is not the number of today. It stands on the screen in the waiting room. You can also go to the desk.');
        }

        $this->diary->step($visit, VisitState::Arrived, $centre, null);
    }

    /** @return ?array{number: int, ahead: int, minutes: int, called: bool, where: ?string} */
    public function place(Visit $visit, Centre $centre): ?array
    {
        if (! in_array($visit->state, [VisitState::Arrived, VisitState::Inside], true) || ! $this->book->isOpen()) {
            return null;
        }

        $country = Country::of($centre->country);
        $waiting = $this->book->waiting($country);
        $inside = $this->book->inside($country);
        $place = $waiting->concat($inside)->firstWhere('visit_id', $visit->id);

        if ($place === null) {
            return null;
        }

        $called = $visit->state === VisitState::Inside;

        return ['number' => $place->number, ...($called ? ['ahead' => 0, 'minutes' => 0] : QueueBook::estimate($place, $waiting, $inside)), 'called' => $called, 'where' => $called ? $this->report->where($place) : null];
    }
}
