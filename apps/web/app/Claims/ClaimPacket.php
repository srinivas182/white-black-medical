<?php

declare(strict_types=1);

namespace App\Claims;

use App\Bills\BillLine;
use App\Bills\BillSettings;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\StayClaims\StayCode;

/** Everything that has to stand on a claim, as it is at the moment when it is finished. Never a note, and never more than this. */
final readonly class ClaimPacket
{
    public function __construct(private ClaimNumbers $numbers) {}

    /** @return array<string, mixed> */
    public function make(Claim $claim, Centre $centre): array
    {
        $bill = $claim->bill;
        $d = $bill->details;
        // Things on the price list of a stay have a code of their own.
        $services = [...ClaimService::query()->pluck('code', 'service_id')->all(), ...StayCode::query()->pluck('code', 'item_id')->all()];
        $doctor = (string) ($d['doctor'] ?? '');
        // Nobody stands on the bill of a stay. The case manager has named who answers for the codes.
        $doctor = $doctor !== '' || $claim->person_id === null ? $doctor : (string) StaffMember::query()->find($claim->person_id)?->name;
        $numbers = $this->numbers->of($claim->person_id === null ? [] : [$claim->person_id]);
        $extra = $claim->extra ?? ['auth' => '', 'authUntil' => null, 'referral' => ''];

        return [
            'bill' => $bill->number, 'day' => $claim->day,
            'centre' => ['name' => $centre->name, 'address' => BillSettings::current()->address, 'practice' => $numbers['centre'], 'vat' => $d['vatNumber'] ?? null, 'bank' => $d['bank'] ?? null],
            'person' => ['name' => $doctor, ...($numbers['people'][(string) $claim->person_id] ?? ['practice' => '', 'registration' => ''])],
            'aid' => $d['medicalAid'], 'member' => (string) ClaimPerson::query()->where('patient_id', ClaimCheck::patients(collect([$claim]))[$claim->patient_id]->id)->first()?->member,
            'patient' => ['name' => (string) $d['patient'], 'file' => $d['file']],
            'codes' => array_column($claim->codes ?? [], 'code'),
            'lines' => array_values($bill->lines->map(fn (BillLine $l): array => ['name' => $l->name, 'code' => (string) ($services[$l->service_id] ?? ''), 'quantity' => $l->quantity, 'cents' => $l->amount_cents, 'vat' => $l->vat_cents])->all()),
            'total' => $bill->total_cents, 'vat' => $bill->vat_cents, 'auth' => $extra['auth'], 'referral' => $extra['referral'],
        ];
    }
}
