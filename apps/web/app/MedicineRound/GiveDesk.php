<?php

declare(strict_types=1);

namespace App\MedicineRound;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\HospitalDay\DayDesk;
use App\HospitalDay\MealDesk;
use App\Patients\Patient;
use App\Refusal;
use App\Scans\ScanDesk;
use App\Scans\WardScan;
use App\Shelf\ShelfItem;
use App\StayMedicines\CheckDesk;
use App\StayMedicines\MedicineOrder;
use App\StayMedicines\MedicinePages;
use App\StayMedicines\MedicineTalk;
use App\StayMedicines\OrderDesk;
use App\StayMedicines\RiskDesk;
use App\StayMedicines\StayMedicine;
use App\Updates\Updates;
use App\Wards\AllergyWords;
use App\Wards\Stay;
use App\WardStock\CupboardDesk;
use App\WardStock\StockUse;
use Illuminate\Database\Eloquent\Collection as Models;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Giving a medicine. A person decides and writes it down. The program compares with what a doctor signed, and stops.
 * Some things in the way can be answered by a person, with words that stay: an allergy, nothing by mouth, too early, no scan.
 *
 * @phpstan-type Said array{medicine: string, due: ?string, kind: string, why: ?string, words: ?string, amount: ?string, at: ?string, reasons: array<string, string>, band: ?string, box: ?string, cupboard: ?string, stock: ?string, pieces: ?int, key: string}
 */
final readonly class GiveDesk
{
    public const string UPDATE = 'medicine-round';

    /** How far the round looks ahead and back. What is older without an answer stands on the page of the patient. */
    public const int HOURS = 12;

    public const int BACK = 24;

    /** A scan counts for this visit at the bed, not for the next one. */
    private const int SCAN_MINUTES = 30;

    public function __construct(private OrderDesk $orders, private ScanDesk $scans, private CupboardDesk $cupboards, private DayDesk $days, private Updates $updates, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->orders->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    /**
     * What a person has to write about before this can be given. Said on the page, and asked again here.
     *
     * @param  Collection<int, StayMedicine>  $of
     * @return array<string, list<string>> By medicine: allergy, mouth
     */
    public function inTheWay(Stay $s, Collection $of, Centre $centre): array
    {
        $country = Country::of($centre->country);
        $allergies = array_column(AllergyWords::of(new Models([$s]), $country)[$s->id] ?? [], 'words');
        $food = $this->days->on($centre) ? MealDesk::rules([$s->id])->get($s->id) : null;
        $out = [];

        foreach ($of as $m) {
            $out[$m->id] = array_values(array_filter([RiskDesk::same($m, $allergies) !== [] ? 'allergy' : null, $food !== null && ! $food->eats && in_array($m->details['way'], ['mouth', 'tongue'], true) ? 'mouth' : null]));
        }

        return $out;
    }

    /**
     * Stops that no words can open here. The doctor or the pharmacist has to do something first.
     *
     * @param  Collection<int, StayMedicine>  $of
     * @return array<string, string> By medicine: asked or unsigned
     */
    public static function closed(Collection $of): array
    {
        $talks = MedicineTalk::query()->whereIn('medicine_id', $of->pluck('id'))->orderBy('created_at')->orderBy('id')->get()->toBase()->groupBy('medicine_id');
        $orders = MedicineOrder::query()->whereIn('id', $of->pluck('order_id'))->get()->keyBy('id');
        $out = [];

        foreach ($of as $m) {
            if (in_array(CheckDesk::state($talks->get($m->id) ?? new Collection), ['ask', 'dose', 'stop'], true)) {
                $out[$m->id] = 'asked';
            } elseif (! MedicinePages::signed($orders->get($m->order_id))['fits']) {
                $out[$m->id] = 'unsigned';
            }
        }

        return $out;
    }

    /**
     * "Only when needed": the most in 24 hours and the hours between, as the doctor signed them. A changed line counts together with the one before.
     *
     * @return array{given: int, most: ?int, last: ?Carbon, next: ?Carbon} Next: null when it is possible now
     */
    public static function need(StayMedicine $m): array
    {
        $chain = [$m->id];

        for ($id = $m->replaces_id; $id !== null && count($chain) < 50; $id = StayMedicine::query()->whereKey($id)->value('replaces_id')) {
            $chain[] = $id;
        }

        $done = MedicineGive::query()->whereIn('medicine_id', $chain)->where('kind', 'given')->whereNull('undone_at')->where('done_at', '>', now()->subHours(48))->orderByDesc('done_at')->get();
        $day = $done->filter(fn (MedicineGive $g): bool => $g->done_at?->gt(now()->subDay()) === true)->values();
        [$most, $gap] = [$m->details['hours']['most'], $m->details['hours']['gap']];
        $last = $done->first()?->done_at;
        // When the oldest of the last "most" ones is a day ago, there is room for one more.
        $room = $most !== null && $day->count() >= $most ? $day[$most - 1]->done_at?->copy()->addDay() : null;
        $rest = $gap !== null && $last !== null && $last->copy()->addHours($gap)->isFuture() ? $last->copy()->addHours($gap) : null;
        $next = $room === null || ($rest !== null && $rest->gt($room)) ? $rest : $room;

        return ['given' => $day->count(), 'most' => $most, 'last' => $last, 'next' => $next];
    }

    /** @param  Said  $said */
    public function write(string $stay, array $said, Centre $centre, StaffMember $me): MedicineGive
    {
        return $this->orders->alone($stay, function (Stay $s) use ($said, $centre, $me): MedicineGive {
            $known = MedicineGive::query()->where('key', $said['key'])->first();

            if ($known !== null) {
                return $known;
            }

            $country = Country::of($centre->country);
            $m = StayMedicine::query()->where('stay_id', $s->id)->findOrFail($said['medicine']);
            $due = $this->due($m, $said['due'], $country);
            $answered = $due !== null && MedicineGive::query()->where(['medicine_id' => $m->id, 'due_at' => $due])->where('kind', '<>', 'later')->whereNull('undone_at')->exists();
            $answered && throw new Refusal('A colleague has written this one down already. Load the page again.');
            $given = $said['kind'] === 'given';
            // Written down for the past: the line may have been stopped since.
            $at = $this->at($said['at'], $country);
            $m->stopped_at !== null && ($at === null || $m->stopped_at->lte($at)) && throw new Refusal('A doctor has stopped or changed this medicine. Load the page again.');
            MedicineGive::ready()->where('medicine_id', $m->id)->exists() && throw new Refusal('This one is prepared already, and waits for the second person. Finish that first, or take it back.');

            if (! $given) {
                return $this->make($s, $m, $due, $said, $me, ['done_at' => $at ?? now(), 'done_by' => $me->id, 'why' => $said['kind'] === 'not' ? $said['why'] : null, 'reasons' => $at === null ? null : ['after' => $this->must('after', $said)]]);
            }

            match (self::closed(new Collection([$m]))[$m->id] ?? null) {
                'asked' => throw new Refusal('The pharmacist waits for an answer about this medicine. A doctor has to answer first.'),
                'unsigned' => throw new Refusal('The signature does not fit this line. Do not give it. Call the doctor.'), default => null,
            };

            if ($due === null) {
                $need = self::need($m);
                $need['next'] !== null && $at === null && throw new Refusal("Not yet. As the doctor signed it, the next one is possible at {$need['next']->copy()->setTimezone($country->timezone)->format('H:i')}. Is it needed earlier? Call the doctor.");
            }

            $scan = $this->scanned($said, $s, $m, $centre, $me);
            $needs = [...($this->inTheWay($s, new Collection([$m]), $centre)[$m->id] ?? []), ...($at === null ? [] : ['after']), ...($at === null && $this->early($due) ? ['early'] : []), ...($this->scans->on($centre) && ! ($scan['band'] && $scan['box']) ? ['scan'] : [])];
            $reasons = [];

            foreach ($needs as $n) {
                $reasons[$n] = $this->must($n, $said);
            }

            $two = MedicineRoundRule::signed()?->wantsTwo($m) ?? false;
            // The second person looks before it is given, not afterwards. What is typed in later has no second look any more: it says so.
            $wait = $two && $at === null;
            $give = $this->make($s, $m, $due, $said, $me, ['amount' => $said['amount'], 'reasons' => $reasons === [] ? null : $reasons, ...$scan, 'two' => $two, ...($wait ? [] : ['done_at' => $at ?? now(), 'done_by' => $me->id])]);
            $this->takeOut($give, $said, $centre, $me);

            return $give;
        });
    }

    /** "I have looked at patient, medicine, amount and time." Never the same person. */
    public function second(string $stay, string $id, StaffMember $me): void
    {
        $this->orders->alone($stay, function (Stay $s) use ($id, $me): void {
            $g = MedicineGive::ready()->where('stay_id', $s->id)->find($id) ?? throw new Refusal('This one does not wait any more. Load the page again.');
            $g->second_by === null || throw new Refusal('A second person has looked at it already.');
            $g->made_by !== $me->id || throw new Refusal('You prepared it. Somebody else has to look.');
            $g->update(['second_by' => $me->id, 'second_at' => now()]);
            $this->say('give.second', $s, $me);
        });
    }

    /** The patient has it now. Without the second person only with words, and that is counted. */
    public function finish(string $stay, string $id, ?string $alone, StaffMember $me): void
    {
        $this->orders->alone($stay, function (Stay $s) use ($id, $alone, $me): void {
            $g = MedicineGive::ready()->where('stay_id', $s->id)->find($id) ?? throw new Refusal('This one does not wait any more. Load the page again.');
            $m = StayMedicine::query()->findOrFail($g->medicine_id);
            $m->stopped_at === null || throw new Refusal('A doctor has stopped or changed this medicine since. Do not give it. Take it back.');
            (self::closed(new Collection([$m]))[$m->id] ?? null) === null || throw new Refusal('Something was asked about this medicine since. Do not give it. A doctor has to answer first.');
            // The second person only looks. Whoever prepared it gives it, or somebody who looked at it too.
            in_array($me->id, [$g->made_by, $g->second_by], true) || throw new Refusal('Whoever prepared it gives it. Or look at it as the second person first.');
            $words = trim((string) $alone);
            $g->second_by !== null || mb_strlen($words) >= 3 || throw ValidationException::withMessages(['alone' => 'Write why nobody could look, 3 to 300 letters.']);
            $g->update(['done_at' => now(), 'done_by' => $me->id, ...($g->second_by === null ? ['reasons' => [...($g->reasons ?? []), 'alone' => $words]] : [])]);
            $this->say($g->second_by === null ? 'give.alone' : 'give.given', $s, $me);
        });
    }

    /** Written by mistake, or prepared and not given. What was taken for it lies in the cupboard again. */
    public function undo(string $stay, string $id, string $words, StaffMember $me): void
    {
        DB::transaction(function () use ($stay, $id, $words, $me): void {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["medicine:{$stay}"]);
            $g = MedicineGive::query()->where('stay_id', $stay)->findOrFail($id);
            $g->undone_at === null || throw new Refusal('A colleague has taken this back already.');
            $g->update(['undone_at' => now(), 'undone_by' => $me->id, 'undone_words' => $words]);
            $use = $g->use_id === null ? null : StockUse::query()->whereNull('undone_at')->find($g->use_id);
            $use === null || $this->cupboards->undo($stay, $use->id, $words, (string) str()->uuid(), $me);
            $this->say('give.undone', Stay::query()->findOrFail($stay), $me);
        });
    }

    /** @param  array{source: string, early: ?int, late: ?int, missed: ?int, schedules: list<string>, words: list<string>, key: string}  $said */
    public function rule(array $said, StaffMember $me): void
    {
        $said['late'] !== null && $said['missed'] !== null && $said['missed'] <= $said['late'] && throw ValidationException::withMessages(['missed' => 'This has to be more than "late".']);

        if (! MedicineRoundRule::query()->where('key', $said['key'])->exists()) {
            MedicineRoundRule::create([...$said, 'made_by' => $me->id]);
            $this->log->centre($me, 'give.rule', ['what' => $said['source']]);
        }
    }

    public function sign(string $id, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $me): void {
            DB::select("select pg_advisory_xact_lock(hashtext('medicine-round-rule'))");
            $rule = MedicineRoundRule::query()->whereNull('off_at')->findOrFail($id);
            $rule->signed_at === null || throw new Refusal('This rule is signed already.');
            $rule->made_by !== $me->id || throw new Refusal('Another person has to read and sign what you wrote.');
            MedicineRoundRule::query()->whereNotNull('signed_at')->whereNull('off_at')->update(['off_by' => $me->id, 'off_at' => now()]);
            $rule->update(['signed_by' => $me->id, 'signed_at' => now()]);
            $this->log->centre($me, 'give.rule_signed', ['what' => $rule->source]);
        });
    }

    public function ruleOff(string $id, StaffMember $me): void
    {
        $rule = MedicineRoundRule::query()->whereNull('off_at')->findOrFail($id);
        $rule->update(['off_by' => $me->id, 'off_at' => now()]);
        $this->log->centre($me, 'give.rule_off', ['what' => $rule->source]);
    }

    private function due(StayMedicine $m, ?string $said, Country $country): ?Carbon
    {
        if ($m->details['hours']['kind'] === 'need') {
            return null;
        }

        $at = $said === null ? null : Carbon::createFromFormat('Y-m-d\TH:i', $said, $country->timezone)?->startOfMinute()->utc();
        $fits = $at === null ? null : array_find(Slots::of($m, $at, $at->copy(), $country), fn (Carbon $d): bool => $d->eq($at));

        return $fits !== null && $fits->lte(now()->addHours(self::HOURS)) ? $fits : throw new Refusal('This time is not on the signed line, or it is too far away. Load the page again.');
    }

    /** Typed in later. Today or since yesterday, never in the future. */
    private function at(?string $said, Country $country): ?Carbon
    {
        if ($said === null) {
            return null;
        }

        $at = Carbon::createFromFormat('Y-m-d\TH:i', $said, $country->timezone)?->startOfMinute()->utc();
        $at === null || $at->isFuture() || $at->lt(now()->subHours(self::BACK)) ? throw ValidationException::withMessages(['at' => 'Write a time of the last 24 hours, not in the future.']) : null;

        return $at;
    }

    private function early(?Carbon $due): bool
    {
        return $due !== null && $due->gt(now()->addMinutes(MedicineRoundRule::signed()->early ?? 0));
    }

    /** @param  Said  $said */
    private function must(string $what, array $said): string
    {
        $words = trim($said['reasons'][$what] ?? '');

        return mb_strlen($words) >= 3 ? $words : throw ValidationException::withMessages(["reasons.{$what}" => match ($what) {
            'allergy' => 'The same word stands in the allergies. Write which doctor you asked, and what was said.', 'mouth' => 'This patient may have nothing by mouth. Write who allowed it.', 'early' => 'It is not time yet. Write why it is given earlier.',
            'after' => 'Write why it is written down later.', default => 'Band and box were not both scanned. Write why.',
        }]);
    }

    /**
     * The page says which scans belong to it. We look if they are true: this person, this patient, a short time ago, and a box that fits this very line.
     *
     * @param  Said  $said
     * @return array{band: bool, box: bool, item_id: ?string, batch: string}
     */
    private function scanned(array $said, Stay $s, StayMedicine $m, Centre $centre, StaffMember $me): array
    {
        $none = ['band' => false, 'box' => false, 'item_id' => null, 'batch' => ''];

        if (! $this->scans->on($centre)) {
            return $none;
        }

        $find = fn (?string $key, array $results): ?WardScan => $key === null ? null : WardScan::query()->where(['key' => $key, 'made_by' => $me->id, 'stay_id' => $s->id])->whereIn('result', $results)->where('created_at', '>', now()->subMinutes(self::SCAN_MINUTES))->first();
        $box = $find($said['box'], ['fits', 'allergy']);
        $item = $box?->item_id === null ? null : ShelfItem::query()->find($box->item_id);
        $fits = $item !== null && in_array($m->id, array_column($this->scans->compare($item, $s->id, $centre)[1], 'id'), true);

        return ['band' => $find($said['band'], ['patient']) !== null, 'box' => $fits, 'item_id' => $fits ? $item->id : null, 'batch' => $fits ? (string) $box->batch : ''];
    }

    /**
     * @param  Said  $said
     * @param  array<string, mixed>  $more
     */
    private function make(Stay $s, StayMedicine $m, ?Carbon $due, array $said, StaffMember $me, array $more): MedicineGive
    {
        $g = MedicineGive::create(['key' => $said['key'], 'made_by' => $me->id, 'stay_id' => $s->id, 'patient_id' => $s->patient_id, 'medicine_id' => $m->id, 'due_at' => $due, 'kind' => $said['kind'], 'words' => $said['words'], ...$more]);
        $this->say(match ($said['kind']) {
            'given' => $g->done_at === null ? 'give.ready' : 'give.given', 'refused' => 'give.refused', 'not' => 'give.not', default => 'give.later'
        }, $s, $me);

        return $g;
    }

    /** @param  Said  $said */
    private function takeOut(MedicineGive $g, array $said, Centre $centre, StaffMember $me): void
    {
        if ($said['stock'] === null || $said['cupboard'] === null || ! $this->cupboards->on($centre)) {
            return;
        }

        $me->may(Ability::UseCupboards) || throw new Refusal('You may not take from this cupboard.');
        $key = (string) str()->uuid();
        $this->cupboards->take($g->stay_id, $said['cupboard'], [$said['stock'] => $said['pieces'] ?? 1], $key, $centre, $me);
        $use = StockUse::query()->where('key', $key)->firstOrFail();
        // Another box than the one that was scanned: then one of the two is wrong.
        $g->item_id === null || $g->item_id === $use->item_id || throw new Refusal('You scanned another box than the one you take from the cupboard. Look at both.');
        $g->update(['use_id' => $use->id]);
    }

    private function say(string $what, Stay $s, StaffMember $me): void
    {
        $this->log->centre($me, $what, ['person' => Patient::query()->withoutGlobalScope('real')->findOrFail($s->patient_id)->name()], patientId: $s->patient_id);
    }
}
