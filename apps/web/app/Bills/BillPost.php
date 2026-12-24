<?php

declare(strict_types=1);

namespace App\Bills;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Online\PayLinks;
use App\Patients\Patient;
use App\Prices\Money;
use App\Refusal;
use App\Tenancy\CentreContext;
use Illuminate\Support\Facades\RateLimiter;

/** Sends the amount of a bill to the patient. Never what was done. */
final readonly class BillPost
{
    public function __construct(private Messenger $messenger, private ActivityLog $log, private PayLinks $links, private Looks $looks, private CentreContext $context) {}

    public function send(Bill $bill, Country $country, StaffMember $by): void
    {
        if ($bill->corrects_id !== null || $bill->creditNote !== null) {
            throw new Refusal('This bill is cancelled, so it is not sent.');
        }

        $limit = "bill-sent:{$bill->id}";

        if (RateLimiter::tooManyAttempts($limit, 1)) {
            throw new Refusal('This bill was sent a moment ago. Wait five minutes before you send it again.');
        }

        $patient = Patient::query()->findOrFail($bill->patient_id);
        $online = $this->links->possible($bill);
        $this->messenger->toPatient($online ? 'bill_pay' : 'bill', [
            'centre' => $this->looks->of(Centre::query()->findOrFail($this->context->requireCentreId()))->messageName(), 'number' => (string) $bill->number,
            'total' => Money::text($bill->total_cents, $country->sign), 'open' => Money::text(max(0, $bill->open()), $country->sign),
            ...($online ? ['link' => $this->links->make($bill)] : []),
        ], $patient);
        RateLimiter::hit($limit, 300);
        $this->log->centre($by, 'bill.sent', ['number' => (string) $bill->number, 'person' => $patient->name()], patientId: $patient->id);
    }
}
