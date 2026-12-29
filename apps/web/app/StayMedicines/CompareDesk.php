<?php

declare(strict_types=1);

namespace App\StayMedicines;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Patient;
use App\Refusal;
use App\Scripts\ScriptWarnings;
use App\Wards\NewsReport;
use App\Wards\Stay;
use App\Wards\WardRules;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * What somebody took at home beside what the hospital gives: at coming in, after a change of ward, and before going home.
 * The program only finds the same words. What happens with a medicine is always the decision of a doctor.
 *
 * @phpstan-type Row array{home: ?HomeMedicine, medicine: ?StayMedicine, answer: ?MedicineAnswer}
 */
final readonly class CompareDesk
{
    public function __construct(private OrderDesk $orders, private ActivityLog $log, private WardRules $rules) {}

    /** @param  array{name: string, strength: string, how: string, source: string, key: string}  $said */
    public function home(string $stay, array $said, StaffMember $me): void
    {
        $this->orders->alone($stay, function (Stay $s) use ($said, $me): void {
            if (HomeMedicine::query()->where('key', $said['key'])->exists()) {
                return;
            }

            HomeMedicine::query()->where('stay_id', $s->id)->whereNull('gone_at')->count() < $this->rules->medicine['mostHome'] || throw new Refusal("At most {$this->rules->medicine['mostHome']} medicines from home.");
            HomeMedicine::create(['stay_id' => $s->id, 'patient_id' => $s->patient_id, 'made_by' => $me->id, 'key' => $said['key'], 'details' => ['name' => $said['name'], 'strength' => $said['strength'], 'how' => $said['how']], 'source' => $said['source']]);
            $this->write($me, 'medicine.home', $s);
        });
    }

    /** Written down by mistake. It stays readable, crossed out. */
    public function gone(string $stay, string $id, string $words, StaffMember $me): void
    {
        $this->orders->alone($stay, function (Stay $s) use ($id, $words, $me): void {
            $h = HomeMedicine::query()->where('stay_id', $s->id)->findOrFail($id);
            $h->gone_at === null || throw new Refusal('A colleague has crossed this out already.');
            $h->update(['gone_at' => now(), 'gone_by' => $me->id, 'gone_words' => $words]);
            $this->write($me, 'medicine.home', $s);
        });
    }

    /** @param  array{phase: string, home: ?string, medicine: ?string, answer: string, words: ?string, doctor: ?string, key: string}  $said */
    public function answer(string $stay, array $said, Centre $centre, StaffMember $me): void
    {
        $this->orders->alone($stay, function (Stay $s) use ($said, $centre, $me): void {
            if (MedicineAnswer::query()->where('key', $said['key'])->exists()) {
                return;
            }

            $today = Country::of($centre->country)->today();
            $home = $said['home'] === null ? null : HomeMedicine::query()->where('stay_id', $s->id)->whereNull('gone_at')->findOrFail($said['home']);
            $medicine = $said['medicine'] === null ? null : OrderDesk::open($s->id, $said['medicine'], $today);
            $a = $said['answer'];
            $right = match ($a) {
                // At home it can go on although the hospital did not give it.
                'go' => $home !== null && ($medicine !== null || $said['phase'] === 'out'),
                'changed' => $home !== null && $medicine !== null,
                'new' => $home === null && $medicine !== null,
                default => $home !== null || ($said['phase'] === 'out' && $medicine !== null),
            };
            $right || throw ValidationException::withMessages(['answer' => $a === 'go' || $a === 'changed' ? 'Choose the medicine of the hospital that belongs to it.' : 'This answer does not fit here. Load the page again.']);
            $a !== 'go' && $said['words'] === null && throw ValidationException::withMessages(['words' => 'Write why, in a few words.']);
            $doctor = $me->may(Ability::OrderStayMedicines) ? $me->id : (OrderDesk::doctors()->firstWhere('id', $said['doctor'])->id ?? throw ValidationException::withMessages(['doctor' => 'Choose the doctor who decided this.']));
            MedicineAnswer::create(['stay_id' => $s->id, 'patient_id' => $s->patient_id, 'made_by' => $me->id, 'key' => $said['key'], 'phase' => $said['phase'], 'home_id' => $home?->id, 'medicine_id' => $medicine?->id, 'answer' => $a, 'words' => $said['words'], 'doctor_id' => $doctor]);
        });
    }

    /** @param  array{source: string, nothing: bool, key: string}  $said */
    public function finish(string $stay, array $said, Centre $centre, StaffMember $me): void
    {
        $this->orders->alone($stay, function (Stay $s) use ($said, $centre, $me): void {
            if (MedicineCompare::query()->where('key', $said['key'])->exists()) {
                return;
            }

            $moment = self::needs($s, NewsReport::ward($s), MedicineCompare::query()->where('stay_id', $s->id)->orderBy('created_at')->orderBy('id')->get()->toBase()) ?? throw new Refusal('Both lists are compared already.');
            $rows = $this->rows($s, $moment === 'out' ? 'out' : 'in', Country::of($centre->country)->today());
            array_any($rows, fn (array $r): bool => $r['answer'] === null) && throw new Refusal('One line has no answer yet. It stands on top.');
            $homes = count(array_filter($rows, fn (array $r): bool => $r['home'] !== null));
            // An empty list can also mean that nobody has asked.
            $homes === 0 && ! $said['nothing'] && throw ValidationException::withMessages(['nothing' => 'Ask first. Then write what the patient takes at home, or tick that it is nothing.']);
            $homes > 0 && $said['nothing'] && throw ValidationException::withMessages(['nothing' => 'Medicines from home stand here. Take this tick away.']);
            MedicineCompare::create(['stay_id' => $s->id, 'patient_id' => $s->patient_id, 'made_by' => $me->id, 'key' => $said['key'], 'moment' => $moment, 'ward_id' => NewsReport::ward($s), 'source' => $said['source'], 'lines' => count($rows), 'differences' => count(array_filter($rows, fn (array $r): bool => $r['answer']?->answer !== 'go')), 'nothing' => $said['nothing']]);
            $this->write($me, 'medicine.compared', $s);
        });
    }

    /**
     * What is left to compare now.
     *
     * @param  Collection<int, MedicineCompare>  $done  Of this stay, the oldest first
     * @return 'in'|'move'|'out'|null
     */
    public static function needs(Stay $s, ?string $ward, Collection $done): ?string
    {
        $last = $done->filter(fn (MedicineCompare $c): bool => $c->moment !== 'out')->last();
        $ready = $s->ready_at;

        return match (true) {
            $s->state !== 'in' => null, $last === null => 'in',
            $ready !== null => $done->contains(fn (MedicineCompare $c): bool => $c->moment === 'out' && $c->created_at->gte($ready)) ? null : 'out',
            $last->ward_id !== $ward => 'move', default => null,
        };
    }

    /** @return list<Row> Without an answer first */
    public function rows(Stay $s, string $phase, Carbon $today): array
    {
        return self::pairs(
            HomeMedicine::query()->where('stay_id', $s->id)->whereNull('gone_at')->orderBy('created_at')->orderBy('id')->get()->toBase(), OrderDesk::now($s->id, $today),
            MedicineAnswer::query()->where(['stay_id' => $s->id, 'phase' => $phase])->orderBy('created_at')->orderBy('id')->get()->toBase(),
        );
    }

    /**
     * An answer counts as long as both sides still stand there. Without one, the same word brings two lines together.
     *
     * @param  Collection<int, HomeMedicine>  $homes
     * @param  Collection<int, StayMedicine>  $medicines
     * @param  Collection<int, MedicineAnswer>  $answers  The oldest first
     * @return list<Row>
     */
    public static function pairs(Collection $homes, Collection $medicines, Collection $answers): array
    {
        [$homes, $medicines] = [$homes->keyBy('id'), $medicines->keyBy('id')];
        $rows = [];
        [$usedHome, $usedMedicine] = [[], []];

        // The newest answer about a line wins over the older ones.
        foreach ($answers->reverse() as $a) {
            $fits = ($a->home_id === null || ($homes->has($a->home_id) && ! isset($usedHome[$a->home_id]))) && ($a->medicine_id === null || ($medicines->has($a->medicine_id) && ! isset($usedMedicine[$a->medicine_id])));

            if (! $fits) {
                continue;
            }

            $a->home_id === null || $usedHome[$a->home_id] = true;
            $a->medicine_id === null || $usedMedicine[$a->medicine_id] = true;
            $rows[] = ['home' => $a->home_id === null ? null : $homes->get($a->home_id), 'medicine' => $a->medicine_id === null ? null : $medicines->get($a->medicine_id), 'answer' => $a];
        }

        $open = [];

        foreach ($homes->filter(fn (HomeMedicine $h): bool => ! isset($usedHome[$h->id])) as $h) {
            $mine = ScriptWarnings::words($h->details['name']);
            $same = $medicines->first(fn (StayMedicine $m): bool => ! isset($usedMedicine[$m->id]) && array_intersect($mine, ScriptWarnings::words($m->details['name'])) !== []);
            $same === null || $usedMedicine[$same->id] = true;
            $open[] = ['home' => $h, 'medicine' => $same, 'answer' => null];
        }

        foreach ($medicines->filter(fn (StayMedicine $m): bool => ! isset($usedMedicine[$m->id])) as $m) {
            $open[] = ['home' => null, 'medicine' => $m, 'answer' => null];
        }

        return [...$open, ...array_reverse($rows)];
    }

    /**
     * Released by a person, in words for the patient.
     *
     * @param  list<array{home: ?string, medicine: ?string, how: string, for: string}>  $lines
     */
    public function release(string $stay, array $lines, string $key, Centre $centre, StaffMember $me): string
    {
        return $this->orders->alone($stay, function (Stay $s) use ($lines, $key, $centre, $me): string {
            $known = MedicineList::query()->where('key', $key)->first();

            if ($known !== null) {
                return $known->kind;
            }

            ['kind' => $kind, 'lines' => $rows] = $this->ready($s, Country::of($centre->country)->today());
            $rows !== [] || throw new Refusal('There is no medicine to show yet.');
            $id = fn (?string $home, ?string $medicine): string => "{$home}/{$medicine}";
            $said = array_column(array_map(fn (array $l): array => ['id' => $id($l['home'], $l['medicine']), ...$l], $lines), null, 'id');
            // Nothing can fall out on the way: every line of the list, and no other.
            count($said) === count($rows) && array_all($rows, fn (array $r): bool => isset($said[$id($r['home'], $r['medicine'])])) || throw new Refusal('The list has changed since you opened it. Load the page again.');
            MedicineList::create(['stay_id' => $s->id, 'patient_id' => $s->patient_id, 'made_by' => $me->id, 'key' => $key, 'kind' => $kind, 'lines' => array_map(fn (array $r): array => ['state' => $r['state'], 'name' => $r['name'], 'how' => $r['state'] === 'stopped' ? '' : $said[$id($r['home'], $r['medicine'])]['how'], 'for' => $said[$id($r['home'], $r['medicine'])]['for']], $rows)]);
            $this->write($me, 'medicine.released', $s);

            return $kind;
        });
    }

    public function takeBack(string $stay, string $id, StaffMember $me): void
    {
        $this->orders->alone($stay, function (Stay $s) use ($id, $me): void {
            $list = MedicineList::query()->where('stay_id', $s->id)->findOrFail($id);
            $list->off_at === null || throw new Refusal('It is taken back already.');
            $list->update(['off_at' => now(), 'off_by' => $me->id]);
        });
    }

    /**
     * What can be released now: for home only after both lists were compared for it, and nothing has changed since.
     *
     * @return array{kind: 'now'|'home', lines: list<array{home: ?string, medicine: ?string, state: string, name: string, how: string, for: string}>}
     */
    public function ready(Stay $s, Carbon $today): array
    {
        $out = $s->ready_at === null ? null : MedicineCompare::query()->where(['stay_id' => $s->id, 'moment' => 'out'])->where('created_at', '>=', $s->ready_at)->orderByDesc('created_at')->first();
        $rows = $out === null ? [] : $this->rows($s, 'out', $today);
        $name = fn (HomeMedicine|StayMedicine $m): string => trim("{$m->details['name']} {$m->details['strength']}");

        if ($out === null || array_any($rows, fn (array $r): bool => $r['answer'] === null)) {
            return ['kind' => 'now', 'lines' => array_values(OrderDesk::now($s->id, $today)->map(fn (StayMedicine $m): array => ['home' => null, 'medicine' => $m->id, 'state' => 'now', 'name' => $name($m), 'how' => '', 'for' => $m->details['hours']['why']])->all())];
        }

        return ['kind' => 'home', 'lines' => array_values(array_filter(array_map(function (array $r) use ($name): ?array {
            $of = $r['answer']?->answer === 'stopped' ? $r['home'] ?? $r['medicine'] : $r['medicine'] ?? $r['home'];

            return $of === null || $r['answer'] === null ? null : ['home' => $r['home']?->id, 'medicine' => $r['medicine']?->id, 'state' => $r['answer']->answer, 'name' => $name($of), 'how' => $of instanceof HomeMedicine ? $of->details['how'] : '', 'for' => $r['answer']->answer === 'stopped' ? (string) $r['answer']->words : ''];
        }, $rows)))];
    }

    private function write(StaffMember $me, string $what, Stay $s): void
    {
        $this->log->centre($me, $what, ['person' => Patient::query()->withoutGlobalScope('real')->findOrFail($s->patient_id)->name()], patientId: $s->patient_id);
    }
}
