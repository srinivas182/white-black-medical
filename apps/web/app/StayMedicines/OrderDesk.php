<?php

declare(strict_types=1);

namespace App\StayMedicines;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Bills\BillSettings;
use App\Booking\BookingSettings;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Patients\Patient;
use App\Refusal;
use App\Scripts\Prescriber;
use App\Scripts\ScriptDesk;
use App\Scripts\ScriptRules;
use App\Scripts\ScriptWarnings;
use App\Updates\Updates;
use App\Wards\AllergyWords;
use App\Wards\RoundDesk;
use App\Wards\Stay;
use App\Wards\WardRules;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A doctor writes, changes and stops the medicines of a stay. The program proposes nothing and counts no dose.
 *
 * @phpstan-import-type Details from MedicineOrder
 * @phpstan-import-type Warning from ScriptWarnings
 *
 * @phpstan-type Line array{details: Details, from: string, until: ?string}
 */
final readonly class OrderDesk
{
    public const string UPDATE = 'stay-medicines';

    public function __construct(private RoundDesk $rounds, private Updates $updates, private ActivityLog $log, private WardRules $rules, private ScriptRules $words, private ScriptWarnings $warnings, private ScriptDesk $scripts, private Looks $looks) {}

    public function on(Centre $centre): bool
    {
        return $this->rounds->on($centre) && $this->updates->has(self::UPDATE, $centre);
    }

    /**
     * @param  array{lines: list<Line>, replaces: ?string, allergies: string, way: string, pin: string, reasons: array<string, string>, key: string}  $said
     * @return MedicineOrder|list<Warning> Warnings that still need a word of the doctor
     */
    public function sign(string $stayId, array $said, Centre $centre, StaffMember $me): MedicineOrder|array
    {
        // Tapped twice on a slow line: the first one counts.
        $first = MedicineOrder::query()->where(['stay_id' => $stayId, 'key' => $said['key']])->first();

        if ($first !== null) {
            return $first;
        }

        $country = Country::of($centre->country);
        $country->hasRulesFor('scripts') || throw new Refusal("Nobody has written the rules for prescriptions in {$country->title} yet. Write it on paper.");
        $stay = Stay::query()->findOrFail($stayId);
        $stay->state === 'in' || throw new Refusal('This stay is over, or there is no bed yet.');
        $patient = Patient::query()->withoutGlobalScope('real')->findOrFail($stay->patient_id);
        $patient->unchecked && throw new Refusal('First check who this is.');
        $prescriber = (Prescriber::of($me->id) ?? throw new Refusal('First fill in your registration number.'))->details;
        $today = $country->today();
        $this->scripts->mustBeRegistered($me, $today);
        $address = BillSettings::current()->address ?? throw new Refusal('The address of the hospital is missing. The owner fills it in under Settings.');
        $this->hours($said['lines'], $today);

        $others = self::now($stay->id, $today)->reject(fn (StayMedicine $m): bool => $m->id === $said['replaces']);
        // Also what somebody wrote elsewhere, when the doctor took it out of the form.
        $allergies = implode(', ', [$said['allergies'], ...array_column(AllergyWords::of(Collection::make([$stay]), $country)[$stay->id] ?? [], 'words')]);
        $warnings = $this->warnings->look(array_map(fn (array $l): array => ['name' => $l['details']['name'], 'strength' => $l['details']['strength']], $said['lines']), $allergies, $others->map(fn (StayMedicine $m): string => $m->details['name'])->implode(', '));
        $open = array_filter($warnings, fn (array $w): bool => $w['stops'] && mb_strlen(trim($said['reasons'][$w['id']] ?? '')) < 3);

        if ($open !== []) {
            return $warnings;
        }

        $born = Carbon::parse($patient->birth_date);
        // Exactly this text is signed, and exactly this text is kept. The number in it makes each one different.
        $document = json_encode([
            'number' => $said['key'], 'day' => now()->setTimezone($country->timezone)->format('Y-m-d H:i'), 'for' => "Stay {$stay->number}", 'replaces' => $said['replaces'],
            'prescriber' => ['name' => $me->name, 'qualification' => $prescriber['qualification'], 'registration' => $prescriber['registration'], 'practice' => $prescriber['practice'], 'centre' => $this->looks->of($centre)->name(), 'address' => $address, 'phone' => BookingSettings::current()->phone],
            'patient' => ['name' => $patient->name(), 'id' => (string) $patient->id_number, 'file' => $patient->file_number, 'birthDate' => $patient->birth_date, 'age' => $born->diffInYears($today) < 2 ? (int) $born->diffInMonths($today).' months' : (int) $born->diffInYears($today).' years', 'sex' => $patient->sex],
            'lines' => array_map(fn (array $l): array => [...$l['details'], 'from' => $l['from'], 'until' => $l['until']], $said['lines']), 'allergies' => $said['allergies'],
            'reasons' => array_values(array_map(fn (array $w): array => ['words' => $w['words'], 'because' => trim($said['reasons'][$w['id']])], array_filter($warnings, fn (array $w): bool => $w['stops']))),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        [$signed, $seal] = $said['way'] === 'paper' ? ['paper', null] : $this->scripts->seal($document, $prescriber['credential'], $said['pin']);

        return $this->alone($stay->id, function (Stay $s) use ($said, $document, $signed, $seal, $patient, $today, $me, $others): MedicineOrder {
            $known = MedicineOrder::query()->where('key', $said['key'])->first();

            if ($known !== null) {
                return $known;
            }

            $old = $said['replaces'] === null ? null : self::open($s->id, $said['replaces'], $today);
            // The warnings were about another list.
            self::now($s->id, $today)->pluck('id')->diff([$old?->id])->values()->all() === $others->pluck('id')->values()->all() || throw new Refusal('A colleague has changed the medicines just now. Nothing is signed. Look at the list, then sign again.');
            self::now($s->id, $today)->count() + count($said['lines']) - ($old === null ? 0 : 1) <= $this->rules->medicine['mostNow'] || throw new Refusal("At most {$this->rules->medicine['mostNow']} medicines at one time.");
            $about = ['stay_id' => $s->id, 'patient_id' => $s->patient_id, 'made_by' => $me->id];
            $order = MedicineOrder::create([...$about, 'key' => $said['key'], 'document' => $document, 'signed' => $signed, 'seal' => $seal]);

            foreach ($said['lines'] as $l) {
                StayMedicine::create([...$about, 'key' => (string) str()->uuid7(), 'order_id' => $order->id, 'replaces_id' => $old?->id, 'details' => $l['details'], 'from_day' => $l['from'], 'until_day' => $l['until']]);
            }

            $old === null || $this->end($old, 'Changed. The new line counts', $me);
            $this->log->centre($me, $old === null ? 'medicine.signed' : 'medicine.changed', ['person' => $patient->name(), 'many' => (string) count($said['lines'])], patientId: $patient->id);

            return $order;
        });
    }

    public function stop(string $stay, string $id, string $words, Centre $centre, StaffMember $me): void
    {
        $this->alone($stay, function (Stay $s) use ($id, $words, $centre, $me): void {
            $this->end(self::open($s->id, $id, Country::of($centre->country)->today()), $words, $me);
            $patient = Patient::query()->withoutGlobalScope('real')->findOrFail($s->patient_id);
            $this->log->centre($me, 'medicine.stopped', ['person' => $patient->name()], patientId: $patient->id);
        });
    }

    /** @return Collection<int, StayMedicine> What counts today, the oldest first */
    public static function now(string $stay, Carbon $today): Collection
    {
        return StayMedicine::query()->where('stay_id', $stay)->whereNull('stopped_at')->where(fn ($q) => $q->whereNull('until_day')->orWhere('until_day', '>=', $today->toDateString()))->orderBy('created_at')->orderBy('id')->get()->toBase();
    }

    public static function open(string $stay, string $id, Carbon $today): StayMedicine
    {
        StayMedicine::query()->where('stay_id', $stay)->findOrFail($id);

        return self::now($stay, $today)->firstWhere('id', $id) ?? throw new Refusal('This medicine is stopped or changed already. Load the page again.');
    }

    /** @return Collection<int, StaffMember> */
    public static function doctors(): Collection
    {
        return StaffMember::query()->where('status', 'active')->orderBy('name')->orderBy('id')->get()->toBase()->filter(fn (StaffMember $m): bool => $m->may(Ability::OrderStayMedicines))->values();
    }

    /**
     * One after the other for one patient, and only while the patient lies here.
     *
     * @template T
     *
     * @param  Closure(Stay): T  $work
     * @return T
     */
    public function alone(string $stay, Closure $work): mixed
    {
        return DB::transaction(function () use ($stay, $work): mixed {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["medicine:{$stay}"]);
            $s = Stay::query()->findOrFail($stay);

            return $s->state === 'in' ? $work($s) : throw new Refusal('This stay is over, or there is no bed yet.');
        });
    }

    private function end(StayMedicine $m, string $words, StaffMember $me): void
    {
        $m->update(['stopped_at' => now(), 'stopped_by' => $me->id, 'stopped_words' => $words]);
        // Whatever the pharmacist asked about this line is answered with it.
        MedicineTalk::query()->where('medicine_id', $m->id)->where('kind', '<>', 'fine')->whereNull('end_at')->get()->each(fn (MedicineTalk $t) => $t->update(['end_as' => 'done', 'end_words' => $words, 'end_by' => $me->id, 'end_at' => now()]));
    }

    /** @param  list<Line>  $lines */
    private function hours(array $lines, Carbon $today): void
    {
        foreach ($lines as $n => $l) {
            $h = $l['details']['hours'];
            $wrong = fn (string $field, string $words): ValidationException => ValidationException::withMessages(["lines.{$n}.{$field}" => $words]);
            $h['kind'] === 'times' && $h['at'] === [] && throw $wrong('at', 'Write at least one time.');
            $h['kind'] === 'once' && count($h['at']) !== 1 && throw $wrong('at', 'Write one time.');
            $h['kind'] === 'need' && $h['why'] === '' && throw $wrong('why', 'Write when it is needed, for example: for pain.');
            $h['kind'] === 'need' && $h['most'] === null && throw $wrong('most', 'Write how often at most in 24 hours.');
            $l['from'] < $today->toDateString() && throw $wrong('from', 'Choose today or a later day.');
            $l['from'] > $today->copy()->addDays(30)->toDateString() && throw $wrong('from', 'At most 30 days ahead.');
            $l['until'] !== null && $l['until'] < $l['from'] && throw $wrong('until', 'This is before the first day.');
            $l['details']['schedule'] === '6' && $l['details']['spelled'] === '' && throw $wrong('spelled', 'For Schedule 6 the law wants the amount in words too.');
            array_key_exists($l['details']['form'], array_flip($this->words->keys('forms'))) || throw $wrong('form', 'Choose what it is.');
        }
    }
}
