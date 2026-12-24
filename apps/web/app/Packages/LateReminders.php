<?php

declare(strict_types=1);

namespace App\Packages;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Messages\Messenger;
use App\Prices\Money;
use App\Tenancy\CentreContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** The warnings before add-ons close. What they lead to is read by Overdue. */
final readonly class LateReminders
{
    /** From the first warning until the add-ons close. */
    public const int DAYS = 14;

    /** A second message, this many days before. */
    private const int SOON = 3;

    public function __construct(private CentreContext $context, private Messenger $messenger) {}

    /** Called by the scheduler. No warning, no closing: a morning without the scheduler only gives more time. */
    public function remind(Centre $centre): int
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $sent = 0;

        foreach (Invoice::query()->with(['payments', 'creditNote'])->where('for_centre_id', $centre->id)->whereNull('corrects_id')->where('due_day', '<', $today->toDateString())->orderBy('number')->get() as $invoice) {
            if ($invoice->state($today->toDateString()) !== 'late') {
                continue;
            }

            $row = DB::table('hq_invoice_warnings')->where('invoice_id', $invoice->id)->first();

            if ($row === null) {
                $closes = $today->copy()->addDays(self::DAYS);
                DB::table('hq_invoice_warnings')->insert(['invoice_id' => $invoice->id, 'for_centre_id' => $centre->id, 'warned_on' => $today->toDateString(), 'closes_on' => $closes->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
                $sent += $this->tell('invoice_late', $centre, $invoice, $closes->toDateString(), $country);
            } elseif ($row->closes_on <= $today->toDateString()) {
                $row->told === 'closed' || $sent += $this->step('closed', 'addons_closed', $centre, $invoice, $row->closes_on, $country);
            } elseif ($row->told === 'late' && $row->closes_on <= $today->copy()->addDays(self::SOON)->toDateString()) {
                $sent += $this->step('soon', 'invoice_late', $centre, $invoice, $row->closes_on, $country);
            }
        }

        return $sent;
    }

    private function step(string $told, string $template, Centre $centre, Invoice $invoice, string $closes, Country $country): int
    {
        DB::table('hq_invoice_warnings')->where('invoice_id', $invoice->id)->update(['told' => $told, 'updated_at' => now()]);

        return $this->tell($template, $centre, $invoice, $closes, $country);
    }

    /** Only owners hear of money. */
    private function tell(string $template, Centre $centre, Invoice $invoice, string $closes, Country $country): int
    {
        $phones = $this->context->run($centre->id, fn (): array => StaffMember::query()->where('status', 'active')->get()->filter(fn (StaffMember $m): bool => $m->isOwner())->pluck('phone')->all());
        $values = ['centre' => $centre->name, 'number' => (string) $invoice->number, 'open' => Money::text($invoice->open(), $country->sign), 'link' => route('centre.package'), ...($template === 'invoice_late' ? ['day' => Carbon::parse($closes)->format('j F')] : [])];

        foreach ($phones as $phone) {
            $this->messenger->fromHq($template, $values, $phone, "invoice:{$invoice->id}");
        }

        return count($phones);
    }
}
