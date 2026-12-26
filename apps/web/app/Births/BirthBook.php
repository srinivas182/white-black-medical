<?php

declare(strict_types=1);

namespace App\Births;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\Visit;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Patients\DoublesFound;
use App\Patients\Patient;
use App\Patients\PatientBook;
use App\Patients\PatientDetails;
use App\Programmes\CarePlan;
use App\Programmes\ProgrammeBook;
use App\Refusal;
use App\Specialists\PeopleCareRules;
use App\Specialists\SpecialistBook;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Writes down a birth and what somebody looked at afterwards. Mother and baby have own files that know each other.
 *
 * @phpstan-type BabySaid array{name: string, sex: string, weight: ?int, length: ?int, head: ?int, apgar: list<?int>, died: bool, words: string}
 */
final readonly class BirthBook
{
    public const string UPDATE = 'births';

    public function __construct(private PeopleCareRules $rules, private SpecialistBook $book, private PatientBook $patients, private ProgrammeBook $programmes, private Messenger $messenger, private Looks $looks) {}

    /**
     * @param  array{time: string, place: string, way: string, weeks: int, loss: ?int, words: string}  $about
     * @param  non-empty-list<BabySaid>  $babies
     */
    public function birth(Patient $mother, string $day, array $about, array $babies, string $key, Country $country, StaffMember $me): Birth
    {
        return DB::transaction(function () use ($mother, $day, $about, $babies, $key, $country, $me): Birth {
            $first = Birth::query()->where('key', $key)->first();

            if ($first !== null) {
                return $first;
            }

            $today = $country->today();
            ($day > $today->toDateString() || $day < $today->copy()->subDays((int) $this->rules->births['showDays'])->toDateString()) && throw ValidationException::withMessages(['day' => 'Choose a day of the last '.$this->rules->births['showDays'].' days.']);
            $mother->sex === 'male' && throw new Refusal('The file says that this person is a man. Look at the file first.');
            $mother->unchecked && throw new Refusal('First check who this is.');
            // Two people at the same time write one birth.
            Patient::query()->whereKey($mother->id)->lockForUpdate()->firstOrFail();
            Birth::query()->where('patient_id', $mother->id)->where('born_on', '>', Carbon::parse($day)->subDays(150)->toDateString())->where('born_on', '<', Carbon::parse($day)->addDays(150)->toDateString())->exists()
                && throw new Refusal('A birth close to this day is written down already. Open that one.');
            $birth = Birth::create(['patient_id' => $mother->id, 'born_on' => $day, 'about' => $about, 'made_by' => $me->id, 'key' => $key]);
            $files = [];

            foreach ($babies as $i => $b) {
                $name = $b['name'] !== '' ? $b['name'] : (count($babies) > 1 ? 'Baby '.['one', 'two', 'three', 'four'][$i] : 'Baby');
                // A baby that lives is a patient. One that has died gets no file, so no reminder ever goes out.
                $file = $b['died'] ? null : $this->file($mother, $name, $day, $b['sex'], $files, $me);
                $file === null || $files[] = $file->id;
                BirthBaby::create(['birth_id' => $birth->id, 'patient_id' => $file?->id, 'position' => $i + 1, 'about' => [...$b, 'name' => $name, 'died' => $b['died'] ? $day : null]]);
            }

            $this->book->wrote('birth', $mother, 'The birth is written down', $me);

            return $birth;
        });
    }

    /** @param  array{items: array<string, string>, signs: list<string>, words: string}  $body */
    public function check(Birth $birth, ?string $baby, string $moment, string $day, array $body, string $key, Country $country, StaffMember $me): bool
    {
        return DB::transaction(function () use ($birth, $baby, $moment, $day, $body, $key, $country, $me): bool {
            $now = $this->locked($birth);

            if (BirthCheck::query()->where('key', $key)->exists()) {
                return $now->alert !== null;
            }

            $one = $baby === null ? null : $this->living($now, $baby);
            $rules = $this->rules->births[$one === null ? 'mother' : 'baby'];
            ($day > $country->today()->toDateString() || $day < $now->born_on) && throw ValidationException::withMessages(['day' => 'Choose a day between the birth and today.']);
            // Each thing gets an answer. What nobody looked at says so.
            array_diff_key($rules['items'], $body['items']) === [] || throw ValidationException::withMessages(['items' => 'Say something to each line. Not looked at is an answer too.']);
            in_array('not', $body['items'], true) && $body['words'] === '' && throw ValidationException::withMessages(['words' => 'Write what is not fine.']);
            BirthCheck::create(['birth_id' => $now->id, 'baby_id' => $one?->id, 'moment' => $moment, 'day' => $day, 'body' => $body, 'made_by' => $me->id, 'key' => $key]);
            $name = $one === null ? $now->patient->first_name : $one->about['name'];

            if ($body['signs'] !== []) {
                $signs = $this->rules->signs($one !== null);
                // Signs of the other one that nobody has answered stay on the page.
                $quiet = $now->alert === null || ! $now->alert['now'];
                $before = $now->alert !== null && $now->alert['who'] !== ($one->id ?? 'mother') ? $now->alert : null;
                $words = array_map(fn (string $s): string => $signs[$s], $body['signs']);
                $now->update(['alert' => [
                    'who' => $one->id ?? 'mother', 'name' => $before === null ? $name : "{$before['name']} and {$name}", 'signs' => [...($before['signs'] ?? []), ...$words],
                    'now' => ($before['now'] ?? false) || array_intersect($body['signs'], array_keys($rules['now'])) !== [], 'day' => $day,
                ]]);
                $quiet && ($now->alert['now'] ?? false) && $this->callHelp($now, $me);
            }

            $this->book->wrote('birth', $now->patient, "Looked at {$name}: ".$this->moment($moment).($body['signs'] === [] ? '' : '. A sign of danger'), $me);

            return $body['signs'] !== [];
        });
    }

    /** A sign that cannot wait. Every midwife and doctor here hears that something is on the list, not about whom. */
    private function callHelp(Birth $birth, StaffMember $me): void
    {
        $centre = Centre::query()->whereKey($birth->getAttribute('centre_id'))->firstOrFail();

        foreach (StaffMember::query()->where('status', 'active')->whereKeyNot($me->id)->get()->filter(fn (StaffMember $m): bool => array_intersect($m->roles, ['midwife', 'doctor-and-solo-gp']) !== []) as $person) {
            $this->messenger->toStaff('care_now', ['centre' => $this->looks->of($centre)->messageName(), 'link' => route('centre.births')], $person->phone);
        }
    }

    public function takeBack(Birth $birth, string $id, string $why, StaffMember $me): void
    {
        DB::transaction(function () use ($birth, $id, $why, $me): void {
            $now = $this->locked($birth);
            $old = BirthCheck::query()->where('birth_id', $now->id)->whereNull('undoes_id')->findOrFail($id);
            BirthCheck::query()->where('undoes_id', $old->id)->exists() && throw new Refusal('This was taken back already.');
            BirthCheck::create(['birth_id' => $now->id, 'baby_id' => $old->baby_id, 'moment' => $old->moment, 'day' => $old->day, 'body' => ['items' => [], 'signs' => [], 'words' => $why], 'undoes_id' => $old->id, 'made_by' => $me->id, 'key' => (string) str()->uuid()]);
            $this->book->wrote('birth', $now->patient, "A look of {$old->day} taken back. {$why}", $me);
        });
    }

    /** Somebody has done something about the signs. */
    public function answered(Birth $birth, string $words, StaffMember $me): void
    {
        DB::transaction(function () use ($birth, $words, $me): void {
            $now = $this->locked($birth);
            $now->alert === null && throw new Refusal('Somebody has answered it already.');
            $now->update(['alert' => null]);
            $this->book->wrote('birth', $now->patient, "About the signs of danger: {$words}", $me);
        });
    }

    /** A baby has died after the birth. No check comes up any more, and no message goes out for this file. */
    public function died(Birth $birth, string $baby, string $day, Country $country, StaffMember $me): void
    {
        DB::transaction(function () use ($birth, $baby, $day, $country, $me): void {
            $now = $this->locked($birth);
            $one = $this->living($now, $baby);
            ($day > $country->today()->toDateString() || $day < $now->born_on) && throw ValidationException::withMessages(['day' => 'Choose a day between the birth and today.']);
            $one->update(['about' => [...$one->about, 'died' => $day]]);
            $one->patient_id === null || $this->silence($one->patient_id, $country, $me);
            $now->alert !== null && $now->alert['who'] === $one->id && $now->update(['alert' => null]);
            $this->book->wrote('birth', $now->patient, "{$one->about['name']} has died", $me);
        });
    }

    /** Nothing goes out any more, and nobody finds the baby on a list of vaccines. A person cancels the visits: the page says so. */
    private function silence(string $patient, Country $country, StaffMember $me): void
    {
        Patient::query()->whereKey($patient)->update(['messages' => 'stop']);
        Visit::query()->where(['patient_id' => $patient, 'state' => 'booked'])->whereNull('reminded_at')->update(['reminded_at' => now()]);
        $plan = CarePlan::query()->with('patient')->where(['patient_id' => $patient, 'state' => 'on'])->first();
        $plan === null || $this->programmes->stop($plan, 'died', '', $country, $me);
    }

    private function moment(string $key): string
    {
        return array_column($this->rules->births['moments'], 'title', 'key')[$key];
    }

    private function living(Birth $birth, string $baby): BirthBaby
    {
        $one = BirthBaby::query()->where('birth_id', $birth->id)->lockForUpdate()->findOrFail($baby);

        return $one->about['died'] === null ? $one : throw new Refusal('This baby has died.');
    }

    private function locked(Birth $birth): Birth
    {
        return Birth::query()->with('patient')->lockForUpdate()->findOrFail($birth->id);
    }

    /** @param  list<string>  $siblings  Of the same birth: almost the same name on the same day */
    private function file(Patient $mother, string $name, string $day, string $sex, array $siblings, StaffMember $me): Patient
    {
        try {
            // The desk adds the medical aid: a baby has an own number there.
            return $this->patients->register(new PatientDetails($name, $mother->last_name, $day, $sex, 'none', null, $mother->phone, 'cash', null, $mother->messages === 'yes' ? 'yes' : 'no'), $siblings, null, $me);
        } catch (DoublesFound $found) {
            throw new Refusal("There is a file already that looks like this baby: file {$found->doubles[0]['number']}. Look at it first, or write the full name of the baby.");
        }
    }
}
