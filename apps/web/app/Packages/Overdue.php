<?php

declare(strict_types=1);

namespace App\Packages;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Country\Country;
use App\Identity\HqMember;
use App\Refusal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What happens when a centre pays late (owner, 25 December 2026): a warning first, then only the add-ons close.
 * Patient files, bills and the package never close.
 */
final readonly class Overdue
{
    public function __construct(private ActivityLog $log) {}

    public function isClosed(Centre $centre): bool
    {
        return $this->of($centre)['closed'] ?? false;
    }

    /** @return ?array{id: string, number: int, open: int, closes: string, closed: bool} The late invoice that closes first */
    public function of(Centre $centre): ?array
    {
        $rows = DB::table('hq_invoice_warnings')->where('for_centre_id', $centre->id)->orderBy('closes_on')->pluck('closes_on', 'invoice_id');

        if ($rows->isEmpty()) {
            return null;
        }

        $today = Country::of($centre->country)->today()->toDateString();
        $invoice = Invoice::query()->with(['payments', 'creditNote'])->whereIn('id', $rows->keys())->get()->filter(fn (Invoice $i): bool => $i->state($today) === 'late')->sortBy(fn (Invoice $i): string => $rows[$i->id].sprintf('%09d', $i->number))->first();

        return $invoice === null ? null : ['id' => $invoice->id, 'number' => $invoice->number, 'open' => $invoice->open(), 'closes' => (string) $rows[$invoice->id], 'closed' => $rows[$invoice->id] <= $today];
    }

    public function moreTime(Centre $centre, string $until, HqMember $by): void
    {
        if ($this->of($centre) === null) {
            throw new Refusal('Nothing is late at this centre.');
        }

        DB::table('hq_invoice_warnings')->where('for_centre_id', $centre->id)->where('closes_on', '<', $until)->update(['closes_on' => $until, 'told' => 'late', 'updated_at' => now()]);
        $this->log->hq($by, 'invoice.more_time', ['centre' => $centre->name, 'until' => Carbon::parse($until)->format('j M Y')]);
    }
}
