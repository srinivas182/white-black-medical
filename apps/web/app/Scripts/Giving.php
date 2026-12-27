<?php

declare(strict_types=1);

namespace App\Scripts;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Refusal;
use App\Repeats\Parcel;
use App\Repeats\Supply;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Medicine leaves for one line of a prescription. The same rules for a pharmacy outside and for the centre itself. */
final readonly class Giving
{
    /**
     * Waits until nobody else gives something for it, and says what may be given at most now.
     *
     * @param  ?Parcel  $parcel  Made ready before: the day of that counts, and it does not stand in its own way
     * @return array{script: Prescription, item: array<string, mixed>, most: int, due: ?string}
     */
    public function look(string $scriptId, int $line, Centre $centre, ?Parcel $parcel = null): array
    {
        // Two pharmacies at the same moment: the second one waits here and then reads what is left.
        $script = Prescription::query()->with(['patient', 'person', 'given'])->lockForUpdate()->findOrFail($scriptId);
        $today = $parcel->day ?? Country::of($centre->country)->today()->toDateString();
        $item = $script->read()['items'][$line] ?? abort(404);
        $left = ScriptReport::left($item, $script->given->where('item', $line));
        $held = Parcel::held($script->id, $line, $parcel?->id);

        match (true) {
            $script->stopped_at !== null => throw new Refusal('The doctor has stopped this prescription. Give nothing.'),
            $script->given->isEmpty() && $today > $script->present_until => throw new Refusal('It is older than 30 days and was never used. The law does not allow it any more.'),
            $today > $item['until'] => throw new Refusal('This medicine may not be given any more. The patient needs a new prescription.'),
            $left === 0 => throw new Refusal('All of this medicine has been given already.'),
            $left <= $held => throw new Refusal('The rest of it lies ready for the patient already, or is on the way.'),
            default => null,
        };

        return ['script' => $script, 'item' => $item, 'most' => min($left - $held, $item['quantity']), 'due' => Supply::due($item, $script->given->where('item', $line), Country::of($centre->country))];
    }

    /** @param  array{pharmacy: string, pharmacist: string, registration: string, note: string}  $who */
    public function give(string $scriptId, int $line, int $amount, array $who, string $key, Centre $centre, ?StaffMember $by = null, ?Parcel $parcel = null): Prescription
    {
        ['script' => $script, 'item' => $item, 'most' => $most, 'due' => $due] = $this->look($scriptId, $line, $centre, $parcel);
        $amount > $most && throw new Refusal("That is more than the doctor allows at one time: {$most} {$item['unit']}.");
        $by === null && $parcel === null && self::early($due, Country::of($centre->country)->today()->toDateString(), $who['note']);
        Dispensing::create(['prescription_id' => $script->id, 'item' => $line, 'key' => $key, 'details' => ['amount' => (string) $amount, ...$who]]);
        $words = ['number' => (string) $script->number];
        $by === null ? app(ActivityLog::class)->centre(null, 'script.given', $words, actor: "Pharmacy: {$who['pharmacy']}", patientId: $script->patient_id) : app(ActivityLog::class)->centre($by, 'script.given_here', [...$words, 'person' => $script->patient->name()], patientId: $script->patient_id);
        // The patient hears of it. A stolen code does not stay a secret. For a parcel once, not for each medicine.
        $by === null && $parcel === null && app(ScriptDesk::class)->tell($script->patient, 'script_given', ['centre' => app(Looks::class)->of($centre)->name(), 'number' => (string) $script->number]);

        return $script;
    }

    /** Before the day that the doctor wrote only with a reason. */
    public static function early(?string $due, string $today, string $why): void
    {
        $due !== null && $today < $due && mb_strlen($why) < 3 && throw ValidationException::withMessages(['note' => 'The doctor wrote that the next one is due on '.Carbon::parse($due)->format('j F Y').'. Write why you give it earlier.']);
    }
}
