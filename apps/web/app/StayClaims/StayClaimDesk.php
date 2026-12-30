<?php

declare(strict_types=1);

namespace App\StayClaims;

use App\Activity\ActivityLog;
use App\Bills\Bill;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Claims\Claim;
use App\Claims\ClaimDesk;
use App\Claims\ClaimLine;
use App\Claims\ClaimRules;
use App\Country\Country;
use App\Refusal;
use App\StayFinal\FinalDesk;
use App\Updates\Updates;
use App\Wards\Stay;
use App\Wards\StayItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The claim of a whole stay goes the same way as every other claim. Here is only what a stay needs more:
 * the doctor who answers for the codes, the number of the yes, and a code for each thing on the price list.
 */
final readonly class StayClaimDesk
{
    public const string UPDATE = 'stay-claims';

    public function __construct(private StayClaimBook $book, private ClaimDesk $claims, private ClaimRules $rules, private Updates $updates, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->claims->on($centre) && $this->updates->has(FinalDesk::UPDATE, $centre) && $this->updates->has(self::UPDATE, $centre);
    }

    /** The bill of a stay was closed. The days to send it run from the last day of the stay, not from the day of the bill. */
    public function begins(Bill $bill, Stay $stay, Centre $centre): void
    {
        $claim = ! $this->on($centre) ? null : Claim::query()->where(['bill_id' => $bill->id, 'state' => 'open'])->first();

        if ($claim === null) {
            return;
        }

        $country = Country::of($centre->country);
        $day = StayClaimBook::left($stay, $country) ?? $bill->day;
        $given = $this->book->given($stay, $country);
        $claim->update(['day' => $day, 'until' => $this->rules->until($day), 'extra' => ['auth' => (string) $given['number'], 'authUntil' => null, 'referral' => '']]);
    }

    /** Whoever answers for the codes. Another doctor has to confirm them again. */
    public function doctor(string $claimId, string $staff, StaffMember $me): void
    {
        DB::transaction(function () use ($claimId, $staff, $me): void {
            $claim = $this->claim($claimId);
            $doctor = StaffMember::query()->find($staff);
            $doctor !== null && StayClaimBook::answers($doctor) || throw ValidationException::withMessages(['doctor' => 'Choose a doctor of the wards, or somebody who operates.']);

            if ($claim->person_id === $doctor->id) {
                return;
            }

            $claim->update(['person_id' => $doctor->id, 'codes' => null, 'confirmed_by' => null, 'confirmed_at' => null, 'question' => null, 'looked' => []]);
            $this->line($claim, "{$doctor->name} answers for the codes of this stay", $me);
            $this->log->centre($me, 'stayclaim.doctor', ['number' => (string) $claim->bill->number, 'person' => $doctor->name], patientId: $claim->patient_id);
        });
    }

    /** The number of the yes, as it stands on the stay. */
    public function number(string $claimId, Centre $centre, StaffMember $me): void
    {
        DB::transaction(function () use ($claimId, $centre, $me): void {
            $claim = $this->claim($claimId);
            $number = $this->book->given($this->book->stay($this->book->final($claim) ?? throw new Refusal('This is not the claim of a stay.')), Country::of($centre->country))['number'];
            $number !== null && $number !== '' || throw new Refusal('No number of a yes stands on this stay.');
            $claim->update(['extra' => [...($claim->extra ?? ['auth' => '', 'authUntil' => null, 'referral' => '']), 'auth' => $number, 'authUntil' => null], 'looked' => []]);
            $this->line($claim, 'The number of the yes was taken over from the stay', $me);
        });
    }

    public function code(string $item, string $code, StaffMember $me): void
    {
        $of = StayItem::query()->findOrFail($item);
        StayCode::query()->updateOrCreate(['item_id' => $of->id], ['code' => strtoupper($code), 'made_by' => $me->id]);
        $this->log->centre($me, 'stayclaim.code', ['what' => $of->name]);
    }

    private function claim(string $id): Claim
    {
        $claim = Claim::query()->with('bill')->lockForUpdate()->findOrFail($id);
        $this->book->final($claim) === null && throw new Refusal('This is not the claim of a stay.');
        $claim->state === 'open' || throw new Refusal('This claim is finished or sent. Open it again to change it.');

        return $claim;
    }

    private function line(Claim $claim, string $words, StaffMember $me): void
    {
        ClaimLine::create(['claim_id' => $claim->id, 'words' => $words, 'actor' => $me->name]);
    }
}
