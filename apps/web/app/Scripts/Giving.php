<?php

declare(strict_types=1);

namespace App\Scripts;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Refusal;

/** Medicine leaves for one line of a prescription. The same rules for a pharmacy outside and for the centre itself. */
final readonly class Giving
{
    /**
     * Waits until nobody else gives something for it, and says what may be given at most now.
     *
     * @return array{script: Prescription, item: array<string, mixed>, most: int}
     */
    public function look(string $scriptId, int $line, Centre $centre): array
    {
        // Two pharmacies at the same moment: the second one waits here and then reads what is left.
        $script = Prescription::query()->with(['patient', 'person', 'given'])->lockForUpdate()->findOrFail($scriptId);
        $today = Country::of($centre->country)->today()->toDateString();
        $item = $script->read()['items'][$line] ?? abort(404);
        $left = ScriptReport::left($item, $script->given->where('item', $line));

        match (true) {
            $script->stopped_at !== null => throw new Refusal('The doctor has stopped this prescription. Give nothing.'),
            $script->given->isEmpty() && $today > $script->present_until => throw new Refusal('It is older than 30 days and was never used. The law does not allow it any more.'),
            $today > $item['until'] => throw new Refusal('This medicine may not be given any more. The patient needs a new prescription.'),
            $left === 0 => throw new Refusal('All of this medicine has been given already.'),
            default => null,
        };

        return ['script' => $script, 'item' => $item, 'most' => min($left, $item['quantity'])];
    }

    /** @param  array{pharmacy: string, pharmacist: string, registration: string, note: string}  $who */
    public function give(string $scriptId, int $line, int $amount, array $who, string $key, Centre $centre, ?StaffMember $by = null): Prescription
    {
        ['script' => $script, 'item' => $item, 'most' => $most] = $this->look($scriptId, $line, $centre);
        $amount > $most && throw new Refusal("That is more than the doctor allows at one time: {$most} {$item['unit']}.");
        Dispensing::create(['prescription_id' => $script->id, 'item' => $line, 'key' => $key, 'details' => ['amount' => (string) $amount, ...$who]]);
        $words = ['number' => (string) $script->number];
        $by === null ? app(ActivityLog::class)->centre(null, 'script.given', $words, actor: "Pharmacy: {$who['pharmacy']}", patientId: $script->patient_id) : app(ActivityLog::class)->centre($by, 'script.given_here', [...$words, 'person' => $script->patient->name()], patientId: $script->patient_id);
        // The patient hears of it. A stolen code does not stay a secret.
        $by === null && app(ScriptDesk::class)->tell($script->patient, 'script_given', ['centre' => app(Looks::class)->of($centre)->name(), 'number' => (string) $script->number]);

        return $script;
    }
}
