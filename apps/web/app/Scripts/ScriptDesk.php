<?php

declare(strict_types=1);

namespace App\Scripts;

use App\Activity\ActivityLog;
use App\Bills\BillSettings;
use App\Booking\BookingSettings;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Connections\Catalogue;
use App\Connections\Connections;
use App\Connections\SendFailed;
use App\Country\Country;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Patients\Patient;
use App\Refusal;
use App\Safety\WorkPaper;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Writes, signs and stops prescriptions. The log says that there is one, never which medicine.
 *
 * @phpstan-import-type Warning from ScriptWarnings
 */
final readonly class ScriptDesk
{
    public function __construct(private ScriptRules $rules, private ScriptWarnings $warnings, private ScriptCode $codes, private CareBook $care, private Connections $connections, private Catalogue $catalogue, private ActivityLog $log, private Messenger $messenger, private Looks $looks) {}

    /** @param  array{qualification: string, registration: string, practice: string, credential: string}  $details */
    public function register(array $details, StaffMember $me): void
    {
        Prescriber::query()->updateOrCreate(['staff_member_id' => $me->id], ['details' => $details]);
        $this->log->centre($me, 'script.registered', []);
    }

    /**
     * @param  array{items: list<array{name: string, strength: string, form: string, quantity: int, how: string, schedule: string, repeats: int, every?: ?int}>, allergies: string, takes: string, address: string, way: string, pin: string, reasons: array<string, string>, key: string}  $data
     * @return Prescription|list<Warning> Warnings that still need a word of the doctor
     */
    public function sign(Patient $patient, array $data, Centre $centre, StaffMember $me, ?Carbon $day = null): Prescription|array
    {
        // Tapped twice on a slow line: the first one counts.
        $first = Prescription::query()->where('key', $data['key'])->first();

        if ($first !== null) {
            return $first;
        }

        Country::of($centre->country)->hasRulesFor('scripts') || throw new Refusal('Nobody has written the rules for prescriptions in '.Country::of($centre->country)->title.' yet. Write it on paper.');
        $patient->unchecked && throw new Refusal('First check who this is.');
        $prescriber = (Prescriber::of($me->id) ?? throw new Refusal('First fill in your registration number.'))->details;
        $country = Country::of($centre->country);
        // Another day only for a demo centre.
        $today = $day ?? $country->today();
        $this->mustBeRegistered($me, $today);
        $address = BillSettings::current()->address ?? throw new Refusal('The address of the centre is missing. The owner fills it in under Settings.');

        $warnings = $this->warnings->look($data['items'], $data['allergies'], $data['takes']);
        $open = array_filter($warnings, fn (array $w): bool => $w['stops'] && mb_strlen(trim($data['reasons'][$w['id']] ?? '')) < 3);

        if ($open !== []) {
            return $warnings;
        }

        $code = $this->codes->fresh();
        $items = array_map(function (array $i) use ($today): array {
            $form = $this->rules->form($i['form']);

            return ['name' => $i['name'], 'strength' => $i['strength'], 'form' => $form['title'], 'quantity' => $i['quantity'], 'unit' => $form['unit'], 'words' => $i['schedule'] === '6' ? ScriptRules::inWords($i['quantity']) : null, 'how' => $i['how'], 'schedule' => $i['schedule'], 'times' => 1 + $i['repeats'], 'until' => $today->copy()->addDays($i['repeats'] === 0 ? $this->rules->number('presentDays') : $this->rules->days($i['schedule']))->toDateString(), ...($i['repeats'] > 0 && isset($i['every']) ? ['every' => $i['every']] : [])];
        }, $data['items']);
        $born = Carbon::parse($patient->birth_date);
        // Exactly this text is signed, and exactly this text is kept. The code in it makes each one different.
        $document = json_encode([
            'code' => $code, 'day' => $today->toDateString(), 'presentUntil' => $today->copy()->addDays($this->rules->number('presentDays'))->toDateString(),
            'prescriber' => ['name' => $me->name, 'qualification' => $prescriber['qualification'], 'registration' => $prescriber['registration'], 'practice' => $prescriber['practice'], 'centre' => $this->looks->of($centre)->name(), 'address' => $address, 'phone' => BookingSettings::current()->phone],
            'patient' => ['name' => $patient->name(), 'id' => (string) $patient->id_number, 'birthDate' => $patient->birth_date, 'age' => $born->diffInYears($today) < 2 ? (int) $born->diffInMonths($today).' months' : (int) $born->diffInYears($today).' years', 'sex' => $patient->sex, 'address' => $data['address']],
            'items' => $items, 'allergies' => $data['allergies'],
            'reasons' => array_values(array_map(fn (array $w): array => ['words' => $w['words'], 'because' => trim($data['reasons'][$w['id']])], array_filter($warnings, fn (array $w): bool => $w['stops']))),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        [$signed, $seal] = $data['way'] === 'paper' ? ['paper', null] : $this->seal($document, $prescriber['credential'], $data['pin']);

        try {
            $script = DB::transaction(function () use ($patient, $data, $centre, $country, $me, $document, $signed, $seal, $code, $items, $today): Prescription {
                DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["scripts:{$centre->id}"]);
                $script = Prescription::create([
                    'number' => (int) Prescription::query()->max('number') + 1, 'patient_id' => $patient->id, 'visit_id' => $this->care->visitNow($patient, $country)?->id, 'staff_member_id' => $me->id,
                    'document' => $document, 'signed' => $signed, 'seal' => $seal, 'code' => $code, 'key' => $data['key'],
                    'day' => $today->toDateString(), 'present_until' => $today->copy()->addDays($this->rules->number('presentDays'))->toDateString(), 'ends_on' => collect($items)->max('until'),
                ]);
                $this->codes->keep($script);

                return $script;
            });
        } catch (UniqueConstraintViolationException) {
            return Prescription::query()->where('key', $data['key'])->firstOrFail();
        }

        $this->log->centre($me, 'script.signed', ['person' => $patient->name(), 'number' => (string) $script->number], patientId: $patient->id);
        $signed === 'paper' || $day !== null || $this->tell($patient, 'script_ready', ['centre' => $this->looks->of($centre)->name(), 'link' => route('me.scripts')]);

        return $script;
    }

    public function stop(Prescription $script, string $because, Centre $centre, StaffMember $me): void
    {
        DB::transaction(function () use ($script, $because, $centre, $me): void {
            $now = Prescription::query()->with('given')->lockForUpdate()->findOrFail($script->id);

            match ($now->state(Country::of($centre->country)->today()->toDateString())) {
                'stopped' => throw new Refusal('Somebody has stopped it already.'),
                'given' => throw new Refusal('Everything has been collected. There is nothing left to stop.'),
                'ended' => throw new Refusal('It is too old. No pharmacy can use it any more.'),
                default => $now->update(['stopped_at' => now(), 'stopped_by' => $me->id, 'stopped_because' => $because]),
            };
            $this->log->centre($me, 'script.stopped', ['person' => $now->patient->name(), 'number' => (string) $now->number], patientId: $now->patient_id);
        });
    }

    public function answer(ScriptQuestion $question, string $words, StaffMember $me): void
    {
        $changed = DB::transaction(function () use ($question, $words, $me): bool {
            $now = ScriptQuestion::query()->lockForUpdate()->findOrFail($question->id);

            return $now->answered_at === null && $now->update(['answer' => $words, 'answered_by' => $me->id, 'answered_at' => now()]);
        });
        $changed || throw new Refusal('Somebody else has answered already.');
        $this->log->centre($me, 'script.answered', ['number' => (string) $question->prescription->number], patientId: $question->prescription->patient_id);
    }

    /** @return ?array{title: string, practice: bool} */
    public function signer(): ?array
    {
        $service = $this->connections->proven('sign');

        return $service === null ? null : ['title' => $this->catalogue->offer('sign', $service->service)['title'], 'practice' => $service->service === 'test'];
    }

    /** The day until which the registration is written down under Safety. */
    public function registrationEnds(StaffMember $me): ?string
    {
        return WorkPaper::query()->where(['staff_member_id' => $me->id, 'kind' => 'hpcsa', 'gone' => false])->max('ends_on');
    }

    /** @param  array<string, string>  $values */
    public function tell(Patient $patient, string $text, array $values): void
    {
        try {
            $this->messenger->toPatient($text, $values, $patient);
        } catch (Refusal) {
            // No phone number, or no messages wanted. The paper and the app still work.
        }
    }

    public function mustBeRegistered(StaffMember $me, Carbon $today): void
    {
        $ends = $this->registrationEnds($me);
        $ends !== null && $ends < $today->toDateString() && throw new Refusal('Your registration ended on '.Carbon::parse($ends)->format('j F Y').'. Renew it, and write the new date under Safety.');
    }

    /** @return array{string, array{signature: string, certificate: string, accreditation: string, at: string}} */
    public function seal(string $document, string $account, string $pin): array
    {
        $service = $this->connections->proven('sign') ?? throw new Refusal('There is no signature service here. Choose print and sign by hand.');
        $account === '' && throw new Refusal('Fill in your account at the signature service first, under your registration.');

        try {
            $seal = $this->catalogue->signatures($service->service)->sign($service->keys, $account, $pin, $document);
        } catch (SendFailed $failed) {
            throw new Refusal($failed->getMessage().' Nothing is signed.');
        }

        // We believe no answer that we have not checked.
        Seal::look($document, $seal)['fits'] || throw new Refusal('The signature that came back does not fit. Nothing is signed. Print and sign by hand, and tell your owner.');

        return [$service->service === 'test' ? 'practice' : 'service', [...$seal, 'at' => now()->toIso8601String()]];
    }
}
