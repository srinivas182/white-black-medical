<?php

declare(strict_types=1);

namespace App\PhoneDesk;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\BookingWish;
use App\Diary\Diary;
use App\Diary\Visit;
use App\Identity\Phone;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Messages\PrivateWords;
use App\Patients\Patient;
use App\Refusal;
use App\Staff\PeopleWorkRules;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Ramsey\Uuid\Uuid;

/** Calls of the centre: first who it is, then help, and nobody is forgotten who waits for a call back. */
final readonly class PhoneBook
{
    public const string UPDATE = 'phone-desk';

    public function __construct(private PeopleWorkRules $rules, private CallerCheck $checker, private Diary $diary, private ActivityLog $log, private Messenger $messenger, private Looks $looks, private PrivateWords $private) {}

    /** @param  ?string  $next  Null: on the line now. A day: only to call back */
    public function start(string $way, string $name, string $phone, string $about, string $words, ?string $next, string $part, string $key, Country $country, StaffMember $me): PhoneCall
    {
        $known = PhoneCall::query()->where('key', $key)->first();

        if ($known !== null) {
            return $known;
        }

        $this->quiet($words, 'words');
        $number = $this->number($phone, $country);
        $next === null || $this->checkDay($next, $country);
        $next !== null && $number === null && throw ValidationException::withMessages(['phone' => 'Ask for a number, or nobody can call back.']);
        $call = PhoneCall::create([
            'way' => $way, 'about' => $about, 'name' => $name === '' ? null : $name, 'phone' => $number, 'phone_mark' => $number === null ? null : $this->checker->phoneMark($number),
            'words' => $words === '' ? null : $words, 'next_on' => $next, 'part' => $part, 'made_by' => $me->id, 'key' => $key,
        ]);
        $this->line($call, 'began', '', $me);

        return $call;
    }

    /** What the caller says is compared with the files. The screen never says what was wrong, or if a file exists. */
    public function check(PhoneCall $call, string $name, string $born, string $kind, string $value, Country $country, StaffMember $me): bool
    {
        $now = $this->open($call, $me);
        $now->wrongs >= (int) $this->rules->calls['wrongs'] && throw new Refusal('This was tried too often. Call back on the number in the file, or ask the person to come by.');
        PhoneTry::query()->where(['made_by' => $me->id, 'what' => 'not'])->where('created_at', '>', now()->subDay())->count() >= (int) $this->rules->calls['wrongsPerDay'] && throw new Refusal('Too many checks did not fit today. Ask a colleague at reception.');
        $patient = $this->checker->who($name, $born, $kind, $value, $country);

        if ($patient === null || ($now->patient_id !== null && $now->patient_id !== $patient->id)) {
            $now->increment('wrongs');
            $this->line($now, 'not', '', $me);

            return false;
        }

        $now->update(['patient_id' => $patient->id, 'name' => $patient->name(), 'proven_at' => now(), 'proven_by' => $me->id]);
        $this->line($now, 'proven', $this->rules->calls['proofs'][$kind], $me);
        $this->log->centreOnce($me, 'call.proven', ['person' => $patient->name()], $patient->id);

        return true;
    }

    /** The check counts for half an hour, and only for whoever made it. */
    public function isProven(PhoneCall $call, StaffMember $me): bool
    {
        return $call->patient_id !== null && $call->proven_by === $me->id && $call->proven_at?->gt(now()->subMinutes((int) $this->rules->calls['provenMinutes'])) === true;
    }

    public function book(PhoneCall $call, BookingWish $wish, string $key, Centre $centre, StaffMember $me): Visit
    {
        $now = $this->proven($call, $me);
        $visit = $this->diary->book($wish, (string) $now->patient_id, $key, $centre, $me);
        $this->line($now, 'booked', $this->when($visit, $centre), $me);

        return $visit;
    }

    public function move(PhoneCall $call, Visit $visit, BookingWish $wish, Centre $centre, StaffMember $me): void
    {
        $now = $this->proven($call, $me, $visit);
        $this->diary->move($visit, $wish, 'Asked by phone', $centre, $me);
        $this->line($now, 'moved', $this->when($visit, $centre), $me);
    }

    public function cancel(PhoneCall $call, Visit $visit, Centre $centre, StaffMember $me): void
    {
        $now = $this->proven($call, $me, $visit);
        $this->diary->cancel($visit, 'Asked by phone', $centre, $me);
        $this->line($now, 'cancelled', $this->when($visit, $centre), $me);
    }

    /** Nobody was reached, or the caller wants another time. The next try always has a day. */
    public function later(PhoneCall $call, string $what, string $day, string $part, Country $country, StaffMember $me): void
    {
        $now = $this->open($call, $me);
        $this->checkDay($day, $country);
        $this->phoneOf($now) === null && throw new Refusal('There is no number to call. Finish the call instead.');
        $now->update(['next_on' => $day, 'part' => $part, 'tries' => $now->tries + ($what === 'asked' ? 0 : 1), 'proven_at' => null]);
        $this->line($now, $what, '', $me);
    }

    /** What an agent may not answer. It says that the care team is needed, never why. */
    public function care(PhoneCall $call, ?string $who, Centre $centre, StaffMember $me): void
    {
        $now = $this->open($call, $me);
        $now->about === 'cover' && throw new Refusal('This call came from a colleague who is away. Make it yourself, or give it back.');
        $this->phoneOf($now) === null && throw new Refusal('There is no number to call back. Ask for one, or put the caller through now.');
        $person = $who === null ? null : StaffMember::query()->where('status', 'active')->findOrFail($who);
        $person !== null && ! $person->may(Ability::GiveCare) && throw new Refusal('This colleague is not in the care team.');
        $now->update(['about' => 'care', 'owner_id' => $person?->id, 'next_on' => Country::of($centre->country)->today()->toDateString(), 'part' => 'any', 'proven_at' => null]);
        $this->line($now, 'care', $person->name ?? 'Whoever is free', $me);
        $person === null || $person->id === $me->id || $this->messenger->toStaff('call_waits', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('centre.calls')], $person->phone);
    }

    public function end(PhoneCall $call, string $how, string $note, StaffMember $me): void
    {
        $now = $this->open($call, $me);
        $this->quiet($note, 'note');
        $now->about === 'care' && ! $me->may(Ability::GiveCare) && throw new Refusal('Only the care team finishes this one.');
        $how === 'gone' && $now->about === 'cover' && throw new Refusal('Choose a next day, and tell the colleague or the doctor on duty that nobody was reached.');
        $how === 'gone' && $now->tries < (int) $this->rules->calls['triesBeforeGone'] && throw new Refusal("Try {$this->rules->calls['triesBeforeGone']} times first, on different days.");
        $now->update(['state' => 'done', 'ended' => $how, 'ended_at' => now(), 'proven_at' => null]);
        $this->line($now, 'ended', $note, $me);
        $now->patient_id === null || $this->log->centreOnce($me, 'call.ended', ['person' => (string) $now->patient()->withoutGlobalScope('real')->first()?->name()], $now->patient_id);
    }

    /** Somebody else makes this call. */
    public function give(PhoneCall $call, StaffMember $to, StaffMember $me): void
    {
        $now = PhoneCall::query()->lockForUpdate()->findOrFail($call->id);
        $now->state === 'open' || throw new Refusal('This call is finished already.');
        $now->about === 'care' && ! $to->may(Ability::GiveCare) && throw new Refusal("{$to->name} is not in the care team.");
        $now->update(['owner_id' => $to->id]);
        $this->line($now, 'given', $to->name, $me);
    }

    /** A private talk of a colleague who is away. Only the new owner sees this call. */
    public function cover(Patient $patient, StaffMember $of, StaffMember $to, string $day, Country $country, StaffMember $me): void
    {
        $to->may(Ability::Counsel) || throw new Refusal("{$to->name} is no counsellor here.");
        $call = PhoneCall::create(['patient_id' => $patient->id, 'way' => 'out', 'about' => 'cover', 'owner_id' => $to->id, 'next_on' => max($day, $country->today()->toDateString()), 'words' => "For {$of->name}, who is away", 'made_by' => $me->id, 'key' => (string) Str::uuid()]);
        $this->line($call, 'given', $to->name, $me);
    }

    /** From the phone service: somebody called and nobody answered. The same number twice is one line on the list. */
    public function missed(string $id, string $phone, Country $country): void
    {
        $key = Uuid::uuid5(Uuid::NAMESPACE_URL, 'missed:'.$id.':'.$this->checker->phoneMark($phone))->toString();

        if (PhoneCall::query()->where('key', $key)->exists()) {
            return;
        }

        $today = $country->today()->toDateString();
        $open = PhoneCall::query()->where(['state' => 'open', 'way' => 'missed', 'phone_mark' => $this->checker->phoneMark($phone)])->lockForUpdate()->first();

        if ($open !== null) {
            $open->update(['next_on' => $today]);
            $open->lines()->latest('id')->first()?->created_at->gt(now()->subMinute()) || $this->line($open, 'again', '', null);

            return;
        }

        $call = PhoneCall::create(['way' => 'missed', 'about' => 'other', 'phone' => $phone, 'phone_mark' => $this->checker->phoneMark($phone), 'next_on' => $today, 'key' => $key]);
        $this->line($call, 'missed', '', null);
    }

    /** May this person see this call? */
    public function sees(PhoneCall $call, StaffMember $me): bool
    {
        return $call->owner_id === $me->id || ($call->about !== 'cover' && ($me->may(Ability::AnswerCalls) || ($call->about === 'care' && $me->may(Ability::GiveCare))));
    }

    public function phoneOf(PhoneCall $call): ?string
    {
        return $call->phone ?? ($call->patient_id === null ? null : $call->patient()->withoutGlobalScope('real')->first()?->phone);
    }

    private function open(PhoneCall $call, StaffMember $me): PhoneCall
    {
        $now = PhoneCall::query()->lockForUpdate()->findOrFail($call->id);
        $this->sees($now, $me) || abort(404);

        return $now->state === 'open' ? $now : throw new Refusal('This call is finished already.');
    }

    private function proven(PhoneCall $call, StaffMember $me, ?Visit $visit = null): PhoneCall
    {
        $now = $this->open($call, $me);
        $this->isProven($now, $me) || throw new Refusal('First check who is calling. The check counts for half an hour.');
        $visit === null || $visit->patient_id === $now->patient_id || abort(404);

        return $now;
    }

    private function when(Visit $visit, Centre $centre): string
    {
        $when = $this->diary->when($visit, $centre);

        return "{$when['day']}, {$when['time']}";
    }

    private function line(PhoneCall $call, string $what, string $note, ?StaffMember $me): void
    {
        PhoneTry::create(['call_id' => $call->id, 'what' => $what, 'note' => $note === '' ? null : $note, 'made_by' => $me?->id]);
    }

    private function quiet(string $words, string $field): void
    {
        $tells = $this->private->in($words);
        $tells === null || throw ValidationException::withMessages([$field => "Leave out \"{$tells}\". Many people read this list. If it is about health, give the call to the care team."]);
    }

    private function number(string $typed, Country $country): ?string
    {
        try {
            return trim($typed) === '' ? null : (string) Phone::from($typed, $country->code);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['phone' => 'Check the number, for example '.Phone::example().'.']);
        }
    }

    private function checkDay(string $day, Country $country): void
    {
        $today = $country->today();
        ($day < $today->toDateString() || $day > $today->copy()->addDays((int) $this->rules->calls['aheadDays'])->toDateString()) && throw ValidationException::withMessages(['next' => "Choose a day within {$this->rules->calls['aheadDays']} days."]);
    }
}
