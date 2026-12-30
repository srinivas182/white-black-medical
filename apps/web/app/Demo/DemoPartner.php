<?php

declare(strict_types=1);

namespace App\Demo;

use App\Centres\Centre;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Joining\JoinRequest;
use App\Packages\Invoice;
use App\Packages\InvoicePayment;
use App\Partners\Partner;
use App\Partners\PartnerCentre;
use App\Partners\PartnerFees;
use App\Partners\PartnerPaper;
use App\Partners\PartnerPerson;
use App\Partners\Partners;
use App\Partners\PartnerTalk;
use App\Partners\PartnerTerm;
use App\Security\CentreKeys;
use App\Shop\BranchAims;
use App\Start\CentreStart;
use App\Start\StartRules;
use App\Updates\Update;
use App\Updates\Updates;
use Illuminate\Support\Facades\DB;

/** A made-up partner with made-up centres and made-up fees. No number here is a proposal for a real agreement. */
final readonly class DemoPartner
{
    /** Name, days since it came, shares, steps done, months paid, and one invoice more that is not paid */
    private const array CENTRES = [['Hilltop Practice', 150, true, 99, 4, true], ['River Street Clinic', 95, true, 99, 2, false], ['Dr Khumalo', 40, false, 3, 1, true], ['Station Road Centre', 12, true, 2, 0, false]];

    private const array TALKS = [['Palm Tree Practice', 'Benoni', 'shown', 'Wants to see the queue again', 0], ['Dr Naidoo', 'Springs', 'talk', 'Works with paper now', 4], ['Corner Clinic', 'Brakpan', 'talk', '', 9], ['Mountain View', 'Nigel', 'asked', 'Has the link', 2], ['Old Mill Practice', 'Boksburg', 'no', 'Next year perhaps', null]];

    public function __construct(private Updates $updates, private CentreKeys $keys, private StartRules $steps, private PartnerFees $fees) {}

    public function fill(Phone $phone, string $name, Country $country): Partner
    {
        DB::select("select pg_advisory_xact_lock(hashtext('demo:updates'))");

        foreach ([Partners::UPDATE, BranchAims::UPDATE] as $key) {
            Update::query()->updateOrCreate(['key' => $key], ['state' => 'done', 'percent' => 100, 'first' => [], 'started_at' => now(), 'step_at' => now()]);
        }

        $this->updates->forget();
        $hq = array_map(fn (int $i): HqMember => HqMember::query()->firstOrCreate(['account_id' => Account::forPhone(Phone::from($country->test ? Phone::demo("999{$i}") : "080000999{$i}"))->id], ['name' => $i === 5 ? 'Made-up Seller' : 'Made-up Bookkeeper', 'role' => $i === 5 ? 'hq-sales' : 'hq-finance']), [5, 6]);
        $partner = Partner::create(['name' => $name, 'town' => 'Germiston', 'country' => $country->code, 'code' => strtoupper(substr(strtr(md5($name.$phone), '01', 'xy'), 0, 8)), 'made_id' => $hq[0]->id]);
        PartnerPerson::create(['partner_id' => $partner->id, 'account_id' => Account::forPhone($phone)->id, 'name' => 'Thandi Molefe', 'phone' => (string) $phone, 'role' => 'lead', 'invited_at' => now()]);
        $month = $country->today()->startOfMonth();
        $term = ['partner_id' => $partner->id, 'made_id' => $hq[0]->id, 'made_by' => $hq[0]->name, 'second_id' => $hq[1]->id, 'second_by' => $hq[1]->name, 'second_at' => now()->subMonths(6)];
        (new PartnerTerm)->forceFill([...$term, 'from_month' => $month->copy()->subMonths(6)->toDateString(), 'percent' => 10, 'once_cents' => 25_000, 'months' => 12, 'target' => 3, 'words' => 'Made up. Shows the program, helps with the set-up, and answers the first questions.', 'created_at' => now()->subMonths(6), 'yes_by' => 'Thandi Molefe', 'yes_at' => now()->subMonths(6)])->save();
        $steps = array_column($this->steps->steps, 'key');

        foreach (self::CENTRES as [$title, $ago, $shares, $done, $paid, $more]) {
            $since = now()->subDays($ago);
            $centre = (new Centre)->forceFill(['name' => "{$title} ({$name})", 'package' => $paid > 1 ? 'centre' : 'solo-gp', 'cell' => config()->string('platform.cell'), 'country' => $country->code, 'status' => 'active', 'locked_key' => $this->keys->newLockedKey(), 'first_opened_at' => $since, 'created_at' => $since]);
            $centre->save();
            PartnerCentre::create(['for_centre_id' => $centre->id, 'partner_id' => $partner->id, 'since' => $since, 'shares_at' => $shares ? $since : null]);
            CentreStart::create(['for_centre_id' => $centre->id, 'done' => array_slice($steps, 0, $done), 'moved_at' => now()->subDays(min($ago, 9)), 'ready_at' => $done >= count($steps) ? $since->copy()->addDays(6) : null]);

            for ($i = $paid + ($more ? 1 : 0); $i > 0; $i--) {
                $total = $paid > 1 ? 230_000 : 115_000;
                $day = $month->copy()->subMonths($i - 1)->toDateString();
                $invoice = Invoice::create(['number' => (int) Invoice::query()->max('number') + 1, 'for_centre_id' => $centre->id, 'month' => $day, 'day' => $day, 'due_day' => $month->copy()->subMonths($i - 1)->addDays(14)->toDateString(), 'total_cents' => $total, 'vat_cents' => intdiv($total * 3, 23),
                    'details' => ['from' => ['name' => 'Made up', 'address' => '', 'vat' => null, 'bank' => 'Test bank'], 'to' => ['name' => $title, 'address' => null, 'vat' => null], 'lines' => [['title' => 'Package (demo)', 'units' => 1, 'unit' => 'centre', 'price' => $total, 'amount' => $total]], 'vatRate' => 15]]);
                $more && $i === 1 || InvoicePayment::create(['invoice_id' => $invoice->id, 'amount_cents' => $total, 'day' => $day, 'key' => (string) str()->uuid7(), 'written_by' => 'Made up']);
            }
        }

        // One paper for what is older, so the page shows both.
        $old = array_values(array_filter($this->fees->open($partner)['ready'], fn (array $l): bool => $l['month'] < $month->copy()->subMonth()->toDateString()));
        $old === [] || (new PartnerPaper)->forceFill(['partner_id' => $partner->id, 'number' => 1, 'lines' => $old, 'total_cents' => array_sum(array_column($old, 'cents')), 'made_id' => $hq[1]->id, 'made_by' => $hq[1]->name, 'created_at' => $month->copy()->subDays(20), 'paid_on' => $month->copy()->subDays(12)->toDateString(), 'paid_id' => $hq[0]->id, 'paid_by' => $hq[0]->name])->save();

        foreach (self::TALKS as [$practice, $town, $state, $note, $in]) {
            PartnerTalk::create(['partner_id' => $partner->id, 'name' => $practice, 'town' => $town, 'state' => $state, 'note' => $note, 'next_on' => $in === null ? null : $country->today()->addDays($in)->toDateString(), 'by' => 'Thandi Molefe']);
        }

        $asks = Phone::from($country->test ? Phone::demo('9994') : '0800009994');
        JoinRequest::create(['centre_name' => "Mountain View ({$name})", 'town' => 'Nigel', 'package' => 'centre', 'contact_name' => 'Made up', 'phone' => (string) $asks, 'phone_index' => $asks->index(), 'partner_id' => $partner->id]);

        return $partner;
    }
}
