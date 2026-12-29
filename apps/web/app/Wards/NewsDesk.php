<?php

declare(strict_types=1);

namespace App\Wards;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Patients\Patient;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/**
 * News for the family. Without a yes that stands in writing nothing goes out, not even that somebody is here.
 * The message itself says nothing about a person. What it is about stands behind a link and a code.
 */
final readonly class NewsDesk
{
    public const string UPDATE = 'family-news';

    public function __construct(private WardBook $book, private WardRules $rules, private Updates $updates, private ActivityLog $log, private Messenger $messenger, private Looks $looks) {}

    public function on(Centre $centre): bool
    {
        return $this->book->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    /**
     * @param  array{name: string, phone: string, who: string}  $about
     * @param  list<string>  $topics
     * @param  'app'|'paper'|'hospital'  $way
     */
    public function add(Stay|StayPlan $for, array $about, array $topics, string $way, ?string $words, ?StaffMember $me): Relative
    {
        return $this->book->alone(function () use ($for, $about, $topics, $way, $words, $me): Relative {
            in_array($for->refresh()->state, ['asked', 'in', 'planned'], true) || throw new Refusal('This stay is over.');
            $known = $this->of($for);
            count($known) < $this->rules->mostRelatives || throw new Refusal("At most {$this->rules->mostRelatives} people. Ask them to tell the others.");
            array_filter($known, fn (Relative $r): bool => $r->phone === $about['phone']) === [] || throw new Refusal('This phone number stands on the list already.');
            $person = Relative::create(['patient_id' => $for->patient_id, 'plan_id' => $for instanceof StayPlan ? $for->id : null, 'stay_id' => $for instanceof Stay ? $for->id : null, ...$about, ...self::keys(), 'made_by' => $me?->id]);
            $this->link($person);
            $this->write($person, true, $topics, $way, $words, $me);

            return $person;
        });
    }

    /**
     * Another yes, or the same person again after a no.
     *
     * @param  list<string>  $topics
     * @param  'app'|'paper'|'hospital'  $way
     */
    public function yes(string $id, array $topics, string $way, ?string $words, ?StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $topics, $way, $words, $me): void {
            $person = Relative::query()->findOrFail($id);
            $last = self::last($person->id);
            // Whoever comes back gets a new link and a new code. The old ones stay dead.
            $last?->yes === true || $this->renew($person);
            $this->write($person, true, $topics, $way, $words, $me);
        });
    }

    /** Counts at once: the page of this person closes in the same moment. */
    public function no(string $id, ?StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            $person = Relative::query()->findOrFail($id);
            self::last($person->id)?->yes === true || throw new Refusal('This person gets no news already.');
            DB::table('family_links')->where('relative_id', $person->id)->delete();
            $this->write($person, false, [], $me === null ? 'app' : 'paper', null, $me);
        });
    }

    public function freshCode(string $id, ?StaffMember $me): void
    {
        $this->book->alone(function () use ($id, $me): void {
            $person = Relative::query()->findOrFail($id);
            self::last($person->id)?->yes === true || throw new Refusal('This person gets no news. Say yes first.');
            $this->renew($person);
            $me === null || $this->log->centre($me, 'family.code', ['person' => $this->patient($person)->name()], patientId: $person->patient_id);
        });
    }

    /** @param  list<string>  $people */
    public function tell(string $stay, array $people, string $kind, ?string $words, Centre $centre, StaffMember $me): int
    {
        return $this->book->alone(function () use ($stay, $people, $kind, $words, $centre, $me): int {
            $of = Stay::query()->findOrFail($stay);
            // Also for somebody who has died: that is a talk, never a message.
            in_array($of->state, ['asked', 'in'], true) || throw new Refusal('This stay is over. Please call the family.');
            $topic = $this->rules->news[$kind]['topic'];
            $to = Relative::query()->where('stay_id', $of->id)->whereKey($people)->orderBy('created_at')->orderBy('id')->get();
            $to->count() === count($people) && $people !== [] || throw new Refusal('Choose who gets it.');

            foreach ($to as $person) {
                $last = self::last($person->id);
                $last?->yes === true && in_array($topic, $last->topics, true) || throw new Refusal("There is no yes that {$person->name} may be told this. Look at the list again.");
                $person->stopped_at === null || throw new Refusal("The page of {$person->name} is closed after wrong codes. Make a new code first.");
                $message = $this->messenger->toStaff('family_news', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('family.enter', $person->token)], $person->phone);
                FamilyNews::create(['relative_id' => $person->id, 'stay_id' => $of->id, 'kind' => $kind, 'words' => $words, 'message_id' => $message->id, 'made_by' => $me->id]);
            }

            $this->log->centre($me, 'family.told', ['person' => $this->patient($to->firstOrFail())->name(), 'many' => (string) $to->count(), 'what' => mb_strtolower($this->rules->news[$kind]['title'])], patientId: $of->patient_id);

            return $to->count();
        });
    }

    /** @param  list<array{days: list<int>, from: string, until: string}>  $hours */
    public function times(?string $ward, array $hours, ?int $people, string $words, StaffMember $me): void
    {
        $of = $ward === null ? null : Ward::query()->where('active', true)->findOrFail($ward);
        VisitTimes::create(['ward_id' => $of?->id, 'hours' => $hours, 'people' => $people, 'words' => $words, 'made_by' => $me->id]);
        $this->log->centre($me, 'family.times', ['what' => $of->name ?? 'all wards']);
    }

    public function addBreak(?string $ward, string $from, string $until, string $words, Centre $centre, StaffMember $me): void
    {
        $from <= $until || throw new Refusal('The last day is before the first day.');
        $until >= Country::of($centre->country)->today()->toDateString() || throw new Refusal('These days are over.');
        $of = $ward === null ? null : Ward::query()->where('active', true)->findOrFail($ward);
        VisitBreak::create(['ward_id' => $of?->id, 'from_day' => $from, 'until_day' => $until, 'words' => $words, 'made_by' => $me->id]);
        $this->log->centre($me, 'family.break', ['what' => $of->name ?? 'all wards', 'day' => $from]);
    }

    public function breakOff(string $id, StaffMember $me): void
    {
        VisitBreak::query()->whereNull('off_at')->findOrFail($id)->update(['off_at' => now()]);
        $this->log->centre($me, 'family.break_off');
    }

    /** @return list<Relative> */
    public function of(Stay|StayPlan $for): array
    {
        return array_values(Relative::query()->where($for instanceof Stay ? 'stay_id' : 'plan_id', $for->id)->orderBy('created_at')->orderBy('id')->get()->all());
    }

    public static function last(string $person): ?FamilyYes
    {
        return FamilyYes::query()->where('relative_id', $person)->orderByDesc('id')->first();
    }

    public static function codePrint(string $code): string
    {
        return hash_hmac('sha256', 'family-code:'.preg_replace('/\D/', '', $code), config()->string('app.key'));
    }

    public static function linkPrint(string $token): string
    {
        return hash_hmac('sha256', 'family-link:'.$token, config()->string('app.key'));
    }

    /** @param  list<string>  $topics */
    private function write(Relative $person, bool $yes, array $topics, string $way, ?string $words, ?StaffMember $me): void
    {
        FamilyYes::create(['relative_id' => $person->id, 'yes' => $yes, 'topics' => array_values(array_intersect(array_keys($this->rules->topics), $topics)), 'way' => $way, 'words' => $words, 'made_by' => $me?->id]);
        $me === null || $this->log->centre($me, $yes ? 'family.yes' : 'family.no', ['person' => $this->patient($person)->name()], patientId: $person->patient_id);
    }

    private function renew(Relative $person): void
    {
        DB::table('family_links')->where('relative_id', $person->id)->delete();
        $person->update([...self::keys(), 'tries' => 0, 'stopped_at' => null]);
        $this->link($person);
    }

    private function link(Relative $person): void
    {
        DB::table('family_links')->insert(['fingerprint' => self::linkPrint($person->token), 'for_centre_id' => $person->getAttribute('centre_id'), 'relative_id' => $person->id]);
    }

    /** @return array{code: string, token: string} */
    private static function keys(): array
    {
        return ['code' => str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT), 'token' => bin2hex(random_bytes(20))];
    }

    private function patient(Relative $person): Patient
    {
        return Patient::query()->withoutGlobalScope('real')->findOrFail($person->patient_id);
    }
}
